<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class AccountingResourceController extends Controller
{
    protected const MODEL = '';
    protected const ROUTES = '';
    protected const TITLE = '';
    protected const NAME = '';
    /** Text fields kept per language (first = the name) in the model's translations, through the translations component. */
    protected const TRANSLATED = [];

    abstract protected function fields(): array;
    abstract protected function rules(?Model $record): array;

    protected function query()
    {
        $facility = request()->user()->mainFacility();
        abort_unless($facility, 404);
        return (static::MODEL)::where('facility_id', $facility->id);
    }

    protected function page(array $data)
    {
        return view('facility.accounting.resource', $data + [
            'title' => static::TITLE,
            'prefix' => 'facility.accounting.'.static::ROUTES,
            'nameField' => static::NAME,
            'fields' => $this->fields(),
            'translated' => static::TRANSLATED,
        ]);
    }

    public function index(Request $request)
    {
        $query = $this->query();
        if ($request->filled('search')) {
            $query->where(static::NAME, 'like', '%'.$request->string('search').'%');
        }
        return $this->page(['mode' => 'index', 'records' => $query->latest('id')->paginate(20)->withQueryString()]);
    }

    public function create()
    {
        return $this->page(['mode' => 'create', 'record' => new (static::MODEL)()]);
    }

    public function show(string $id)
    {
        $record = $this->query()->findOrFail($id);
        return $this->page(['mode' => 'show', 'record' => $record, 'actions' => $this->actions($record), 'canEdit' => $this->editable($record), 'canDelete' => $this->removable($record)]);
    }

    public function edit(string $id)
    {
        $record = $this->query()->findOrFail($id);
        abort_unless($this->editable($record), 422, __('يتعذر تعديل السجل في حالته الحالية'));
        return $this->page(['mode' => 'edit', 'record' => $record]);
    }

    protected function editable(Model $record): bool { return true; }
    protected function removable(Model $record): bool { return $this->editable($record); }
    protected function actions(Model $record): array { return []; }
    protected function prepare(array $data, ?Model $record): array { return $data; }

    public function store(Request $request)
    {
        $facility = $request->user()->mainFacility();
        abort_unless($facility, 404);
        $data = $this->prepare($this->validated($request, null), null);
        $record = DB::transaction(function () use ($data, $facility, $request) {
            $record = (static::MODEL)::create($data + ['facility_id' => $facility->id, 'created_by' => $request->user()->id]);
            $this->syncTranslations($record, $request);

            return $record;
        });
        return redirect()->route('facility.accounting.'.static::ROUTES.'.show', $record);
    }

    public function update(Request $request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $record = $this->query()->lockForUpdate()->findOrFail($id);
            abort_unless($this->editable($record), 422, __('يتعذر تعديل السجل في حالته الحالية'));
            $record->update($this->prepare($this->validated($request, $record), $record));
            $this->syncTranslations($record, $request);
            return redirect()->route('facility.accounting.'.static::ROUTES.'.show', $record);
        });
    }

    /** Validated input; translated fields come from the Arabic card (or the first one filled) of the translations component. */
    protected function validated(Request $request, ?Model $record): array
    {
        $rules = $this->rules($record);
        if (!static::TRANSLATED) {
            return $request->validate($rules);
        }
        foreach (static::TRANSLATED as $field) {
            $rules[$field] = 'nullable|string|max:' . ($field === static::TRANSLATED[0] ? 255 : 5000);
        }
        $data = $request->validate($rules + \App\Support\Translations::rules(static::TRANSLATED));
        $rows = collect($data['translations'] ?? []);
        $main = $rows->firstWhere('locale', 'ar') ?? $rows->first(fn ($r) => filled($r[static::TRANSLATED[0]] ?? null));
        foreach (static::TRANSLATED as $field) {
            $data[$field] = $main[$field] ?? ($data[$field] ?? null);
        }
        unset($data['translations']);
        if (blank($data[static::TRANSLATED[0]] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['translations' => __('أدخل الاسم في ترجمة واحدة على الأقل')]);
        }

        return $data;
    }

    protected function syncTranslations(Model $record, Request $request): void
    {
        if (static::TRANSLATED && method_exists($record, 'translations')) {
            \App\Support\Translations::syncFromRequest($record, $request, static::TRANSLATED, static::TRANSLATED[0]);
        }
    }

    public function destroy(string $id)
    {
        return DB::transaction(function () use ($id) {
            $record = $this->query()->lockForUpdate()->findOrFail($id);
            abort_unless($this->removable($record), 422, __('يتعذر حذف سجل مستخدم أو معتمد'));
            $record->delete();
            return redirect()->route('facility.accounting.'.static::ROUTES.'.index');
        });
    }

    protected function transition(string $id, string $action)
    {
        return DB::transaction(function () use ($id, $action) {
            $record = $this->query()->lockForUpdate()->findOrFail($id);
            abort_unless(isset($this->actions($record)[$action]), 422, __('تعذر تنفيذ الإجراء في الحالة الحالية'));
            if ($action === 'approve') {
                $record->approve(request()->user()->id);
            } else {
                $record->{$action}();
            }
            return redirect()->route('facility.accounting.'.static::ROUTES.'.show', $record);
        });
    }
}
