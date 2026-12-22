{{-- اسم المهمة ووصفها لكل لغة — تحفظ في task_translations مثل باقي الجداول --}}
@php
    $existingTranslations = isset($task) && $task->exists
        ? $task->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name, 'description' => $t->description])->values()->all()
        : [];
@endphp
<div class="mb-4">
    @include('components.translations-repeater', [
        'locales' => config('locales.available', []),
        'namePrefix' => 'translations',
        'fields' => [
            ['type' => 'input', 'key' => 'name', 'label' => __('اسم المهمة'), 'placeholder' => __('مثال: صب خرسانة الدور الأول')],
            ['type' => 'textarea', 'key' => 'description', 'label' => __('الوصف'), 'rows' => 2],
        ],
        'items' => $existingTranslations,
        'addLabel' => __('إضافة ترجمة'),
        'removeLabel' => __('حذف'),
        'minItems' => 1,
        'maxItems' => count(config('locales.available', [])) ?: null,
    ])
</div>
