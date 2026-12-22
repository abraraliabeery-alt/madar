{{-- عناوين الأقسام (بكل لغة) وترتيب الأقسام — تظهر في المعاينة المباشرة قبل الحفظ --}}
@php
    $siteTextItems = $facility->siteTexts()->get()
        ->map(fn ($t) => collect(\App\Models\FacilitySiteTextTranslation::FIELDS)->mapWithKeys(fn ($f) => [$f => $t->{$f}])->put('locale', $t->locale)->all())
        ->values()->all();
    $sectionNames = [
        'works' => [__('أعمالنا'), 'fa-helmet-safety'],
        'services' => [__('خدماتنا'), 'fa-screwdriver-wrench'],
        'process' => [__('كيف نعمل'), 'fa-list-ol'],
        'cta' => [__('مستعد للبدء؟'), 'fa-bullhorn'],
        'contact' => [__('تواصل معنا'), 'fa-address-book'],
    ];
    $currentOrder = array_values(array_unique(array_merge(
        (array) data_get($facility->customization_settings ?? [], 'section_order', []),
        array_keys($sectionNames)
    )));
@endphp

<div data-cz-tab="home" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
    <h2 class="text-xl font-semibold text-gray-900 mb-1"><i class="fas fa-arrow-down-up-across-line ml-2 tone-text"></i>{{ __('ترتيب الأقسام') }}</h2>
    <p class="text-sm tone-muted mb-4">{{ __('حرك القسم لفوق أو تحت، والمعاينة تتغير مباشرة.') }}</p>
    <ul id="czOrder" class="space-y-2" data-no-unify>
        @foreach($currentOrder as $key)
            @continue(!isset($sectionNames[$key]))
            <li class="flex items-center gap-3 p-3 rounded-xl border" style="border-color:var(--brand-border)" data-key="{{ $key }}">
                <input type="hidden" name="section_order[]" value="{{ $key }}">
                <span class="w-9 h-9 rounded-lg inline-flex items-center justify-center tone-soft"><i class="fas {{ $sectionNames[$key][1] }}"></i></span>
                <span class="font-semibold flex-1">{{ $sectionNames[$key][0] }}</span>
                <button type="button" class="cz-move w-9 h-9 rounded-lg tone-outline" data-dir="-1" title="{{ __('لفوق') }}" aria-label="{{ __('لفوق') }}"><i class="fas fa-arrow-up"></i></button>
                <button type="button" class="cz-move w-9 h-9 rounded-lg tone-outline" data-dir="1" title="{{ __('لتحت') }}" aria-label="{{ __('لتحت') }}"><i class="fas fa-arrow-down"></i></button>
            </li>
        @endforeach
    </ul>
</div>

<div data-cz-tab="home" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
    <h2 class="text-xl font-semibold text-gray-900 mb-1"><i class="fas fa-heading ml-2 tone-text"></i>{{ __('نصوص الموقع') }}</h2>
    <p class="text-sm tone-muted mb-4">{{ __('اكتب العناوين بأسلوب شركتك. ما تتركه فارغا يظهر بالنص الافتراضي.') }}</p>
    @include('components.translations-repeater', [
        'locales' => config('locales.available', []),
        'namePrefix' => 'site_texts',
        'fields' => [
            ['type' => 'input', 'key' => 'hero_title', 'label' => __('العنوان الرئيسي'), 'placeholder' => $facility->name],
            ['type' => 'textarea', 'key' => 'hero_subtitle', 'label' => __('الوصف تحت العنوان'), 'rows' => 2, 'placeholder' => $facility->description],
            ['type' => 'input', 'key' => 'works_title', 'label' => __('عنوان قسم أعمالنا'), 'placeholder' => __('مشاريع نفذناها ونعمل عليها')],
            ['type' => 'textarea', 'key' => 'works_subtitle', 'label' => __('وصف قسم أعمالنا'), 'rows' => 2],
            ['type' => 'input', 'key' => 'services_title', 'label' => __('عنوان قسم الخدمات'), 'placeholder' => __('كل ما يحتاجه مشروعك تحت سقف واحد')],
            ['type' => 'input', 'key' => 'process_title', 'label' => __('عنوان قسم كيف نعمل'), 'placeholder' => __('من أول تواصل حتى التسليم')],
            ['type' => 'input', 'key' => 'cta_title', 'label' => __('عنوان شريط الدعوة'), 'placeholder' => __('facilities.show.ready_to_start')],
            ['type' => 'textarea', 'key' => 'cta_subtitle', 'label' => __('وصف شريط الدعوة'), 'rows' => 2, 'placeholder' => __('facilities.show.contact_us_today')],
            ['type' => 'input', 'key' => 'contact_title', 'label' => __('عنوان قسم التواصل'), 'placeholder' => __('facilities.show.get_in_touch')],
            ['type' => 'textarea', 'key' => 'contact_subtitle', 'label' => __('وصف قسم التواصل'), 'rows' => 2, 'placeholder' => __('facilities.show.contact_description')],
        ],
        'items' => $siteTextItems,
        'addLabel' => __('إضافة لغة'),
        'removeLabel' => __('حذف'),
        'minItems' => 1,
        'maxItems' => count(config('locales.available', [])) ?: null,
    ])
</div>

<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.cz-move');
    if (!btn) return;
    var li = btn.closest('li'), list = li.parentElement;
    if (btn.dataset.dir === '-1' && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
    if (btn.dataset.dir === '1' && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
    // tell the page something changed (live preview + unsaved note)
    li.querySelector('input').dispatchEvent(new Event('change', { bubbles: true }));
});
</script>
