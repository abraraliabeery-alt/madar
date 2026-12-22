<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Platform admin: the catalogue of business activities companies can switch on. */
class AdminActivityController extends Controller
{
    private function rules(?int $ignoreId = null): array
    {
        return [
            'code' => $ignoreId ? 'nullable' : ['required', 'regex:/^[a-z][a-z0-9_]{1,39}$/', Rule::unique('business_activities', 'code')],
            'icon' => ['nullable', 'regex:/^fa-[a-z0-9-]+$/', 'max:60'],
            'sort' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
            'translations' => 'required|array',
            'translations.*' => 'array',
            'translations.*.name' => 'nullable|string|max:255',
            'translations.*.description' => 'nullable|string|max:1000',
        ];
    }

    public function index()
    {
        $activities = BusinessActivity::with('translations')->withCount('facilities')->orderBy('sort')->orderBy('id')->get();

        return view('admin.activities.index', ['activities' => $activities, 'locales' => config('locales.available', [])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $this->assertHasName($data['translations']);

        DB::transaction(function () use ($data, $request) {
            $activity = BusinessActivity::create([
                'code' => $data['code'], 'icon' => $data['icon'] ?? null,
                'sort' => $data['sort'] ?? 0, 'is_active' => $request->boolean('is_active', true),
            ]);
            $this->saveTranslations($activity, $data['translations']);
        });

        return redirect()->route('admin.activities.index')->with('success', __('تمت إضافة النشاط'));
    }

    public function update(Request $request, BusinessActivity $activity)
    {
        $data = $request->validate($this->rules($activity->id));
        $this->assertHasName($data['translations']);

        DB::transaction(function () use ($activity, $data, $request) {
            // the code is what the rest of the system refers to, so it never changes
            $activity->update(['icon' => $data['icon'] ?? null, 'sort' => $data['sort'] ?? 0, 'is_active' => $request->boolean('is_active')]);
            $this->saveTranslations($activity, $data['translations']);
        });

        return redirect()->route('admin.activities.index')->with('success', __('تم حفظ النشاط'));
    }

    private function assertHasName(array $translations): void
    {
        if (!collect($translations)->contains(fn ($t) => filled($t['name'] ?? null))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['translations' => __('أدخل اسم النشاط بلغة واحدة على الأقل')]);
        }
    }

    private function saveTranslations(BusinessActivity $activity, array $translations): void
    {
        $allowed = array_keys(config('locales.available', []));
        foreach ($translations as $locale => $t) {
            if (!in_array($locale, $allowed, true)) {
                continue;
            }
            if (blank($t['name'] ?? null)) {
                $activity->translations()->where('locale', $locale)->delete();
                continue;
            }
            $activity->translations()->updateOrCreate(['locale' => $locale], ['name' => $t['name'], 'description' => $t['description'] ?? null]);
        }
    }
}
