<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Support\AuditTrail;
use App\Support\DataImport\DataImporter;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportException;
use App\Support\DataImport\SheetReader;
use App\Support\FacilityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Data migration wizard: template → upload → map columns → validation report → commit → (rollback). */
class DataImportController extends Controller
{
    /** Until this feature's migrations run, its pages show a notice instead of failing. */
    public function __construct()
    {
        $this->middleware(\App\Http\Middleware\Support\RequireTables::class . ':import_batches,import_batch_records');
    }

    private const TTL = 3600;

    private function facility()
    {
        $user = Auth::user();
        $facility = $user->facilities()->firstOrFail();
        abort_unless(FacilityAccess::isOwnerLevel($user, $facility) || FacilityAccess::can($user, 'settings.edit'), 403);

        return $facility;
    }

    private function cacheKey(int $facilityId, string $token): string
    {
        return DataImporter::cacheKey($facilityId, (int) Auth::id(), $token);
    }

    private function upload(int $facilityId, string $token): array
    {
        $u = Cache::get($this->cacheKey($facilityId, $token));
        abort_unless(is_array($u), 404);

        return $u;
    }

    public function index()
    {
        $facility = $this->facility();
        $batches = DB::table('import_batches as b')->leftJoin('users as u', 'u.id', '=', 'b.user_id')
            ->where('b.facility_id', $facility->id)->orderByDesc('b.id')->limit(50)
            ->get(['b.*', 'u.name as user_name']);

        return view('facility.data-import.index', ['entities' => DataImporter::entities(), 'batches' => $batches]);
    }

    public function template(string $entity)
    {
        $this->facility();
        try {
            $e = DataImporter::entity($entity);
        } catch (ImportException) {
            abort(404);
        }

        return response(DataImporter::template($e), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="template-' . $e->key() . '.xlsx"',
        ]);
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate([
            'entity' => 'required|string|in:' . implode(',', array_keys(DataImporter::entities())),
            'file' => 'required|file|max:20480|mimes:xlsx,xls,csv,txt,ods',
        ]);
        $file = $request->file('file');
        try {
            [$headers, $rows] = SheetReader::read($file->getRealPath(), $file->getClientOriginalName());
        } catch (ImportException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('تعذرت قراءة الملف. احفظه بصيغة xlsx أو csv وأعد المحاولة.'));
        }
        $entity = DataImporter::entity($data['entity']);
        $token = Str::random(24);
        Cache::put($this->cacheKey($facility->id, $token), [
            'entity' => $entity->key(), 'file' => mb_substr($file->getClientOriginalName(), 0, 200),
            'headers' => $headers, 'rows' => $rows, 'mapping' => DataImporter::guessMapping($entity, $headers),
        ], self::TTL);

        return redirect()->route('facility.data-import.map', $token);
    }

    /** Mapping + options + validation report (the validation runs on every visit, nothing is saved). */
    public function map(Request $request, string $token)
    {
        $facility = $this->facility();
        $u = $this->upload($facility->id, $token);
        $entity = DataImporter::entity($u['entity']);
        $ctx = new ImportContext($facility, Auth::user(), $u['options'] ?? []);
        [$rows, $castErrors] = DataImporter::prepare($entity, $u['rows'], $u['mapping']);
        $errors = DataImporter::check($entity, $rows, $castErrors, $ctx);

        return view('facility.data-import.map', [
            'token' => $token, 'upload' => $u, 'entity' => $entity, 'options' => $entity->options($ctx), 'values' => $ctx->options,
            'rows' => $rows, 'problems' => $errors, 'checked' => !empty($u['checked']),
        ]);
    }

    public function check(Request $request, string $token)
    {
        $facility = $this->facility();
        $u = $this->upload($facility->id, $token);
        $entity = DataImporter::entity($u['entity']);
        $fields = array_keys($entity->fields());
        $mapping = [];
        foreach ((array) $request->input('map', []) as $i => $key) {
            if (is_numeric($i) && isset($u['headers'][(int) $i]) && in_array($key, $fields, true) && !in_array($key, $mapping, true)) {
                $mapping[(int) $i] = $key;
            }
        }
        $options = [];
        foreach ($entity->options(new ImportContext($facility, Auth::user())) as $name => $o) {
            $v = $request->input('options.' . $name);
            $options[$name] = match ($o['type']) {
                'bool' => (bool) $v,
                'date' => $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null,
                'select' => $v !== null && array_key_exists($v, $o['options']) ? $v : null,
                default => null,
            };
        }
        $u['mapping'] = $mapping;
        $u['options'] = $options;
        $u['checked'] = true;
        Cache::put($this->cacheKey($facility->id, $token), $u, self::TTL);

        return redirect()->route('facility.data-import.map', $token);
    }

    public function commit(string $token)
    {
        $facility = $this->facility();
        $u = $this->upload($facility->id, $token);
        $entity = DataImporter::entity($u['entity']);
        $ctx = new ImportContext($facility, Auth::user(), $u['options'] ?? []);
        [$rows, $castErrors] = DataImporter::prepare($entity, $u['rows'], $u['mapping']);
        if (DataImporter::check($entity, $rows, $castErrors, $ctx)) {
            return redirect()->route('facility.data-import.map', $token)->with('error', __('صحح الأخطاء أولا؛ لم يحفظ شيء.'));
        }
        try {
            $batchId = DataImporter::commit($entity, $rows, $ctx, $u['file']);
        } catch (ImportException|\DomainException $e) {
            return redirect()->route('facility.data-import.map', $token)->with('error', $e->getMessage());
        }
        Cache::forget($this->cacheKey($facility->id, $token));
        AuditTrail::event($facility->id, 'import_batch', $batchId, 'created', null, ['entity' => $entity->key(), 'rows' => count($rows), 'file' => $u['file']]);

        return redirect()->route('facility.data-import.index')->with('success', __('تم استيراد :n سطر إلى «:e» (الدفعة #:id).', ['n' => count($rows), 'e' => $entity->label(), 'id' => $batchId]));
    }

    public function rollback(int $batch)
    {
        $facility = $this->facility();
        try {
            DataImporter::rollback($batch, new ImportContext($facility, Auth::user()));
        } catch (ImportException|\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        AuditTrail::event($facility->id, 'import_batch', $batch, 'rolled_back');

        return back()->with('success', __('تم التراجع عن الدفعة #:id وحذف كل ما أنشأته.', ['id' => $batch]));
    }
}
