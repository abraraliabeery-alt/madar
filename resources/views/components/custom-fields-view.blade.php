@props(['model'])
@php
    $key = \App\Support\CustomFields::keyFor($model);
    $fields = \App\Support\CustomFields::fields($key, $model->facility_id);
    $saved = \App\Support\CustomFields::values($model);
@endphp
@if($fields->isNotEmpty())
<div class="bg-white rounded-lg shadow-sm p-6 mb-6" data-custom-fields-view="{{ $key }}">
    <h3 class="text-lg font-semibold text-gray-800 mb-4"><i class="fas fa-sliders ml-1"></i>{{ __('حقول إضافية') }}</h3>
    <dl class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($fields as $f)
            <div>
                <dt class="text-sm text-gray-500">{{ $f->getTranslatedName() }}</dt>
                <dd class="font-semibold text-gray-800">{{ ($saved->get($f->id)?->display()) ?: '—' }}</dd>
            </div>
        @endforeach
    </dl>
</div>
@endif
