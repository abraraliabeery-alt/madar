@props(['entity', 'model' => null, 'facilityId' => null])
@php
    $facilityId ??= $model?->facility_id ?? auth()->user()?->mainFacility()?->id;
    $fields = \App\Support\CustomFields::fields($entity, $facilityId);
    $saved = $model?->exists ? \App\Support\CustomFields::values($model) : collect();
    $cls = 'w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent';
@endphp
@if($fields->isNotEmpty())
<div class="bg-white rounded-lg shadow-sm p-6 mb-6" data-custom-fields="{{ $entity }}">
    <h3 class="text-lg font-semibold text-gray-800 mb-4"><i class="fas fa-sliders ml-1"></i>{{ __('حقول إضافية') }}</h3>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        @foreach($fields as $f)
            @php
                $name = 'cf[' . $f->id . ']';
                $val = old('cf.' . $f->id, \App\Support\CustomFields::formValue($saved->get($f->id)));
                $req = $f->required ? 'required' : '';
            @endphp
            <div class="{{ $f->type === 'textarea' ? 'md:col-span-2' : '' }}">
                <label for="cf_{{ $f->id }}" class="block text-sm font-medium text-gray-700 mb-2">{{ $f->getTranslatedName() }}@if($f->required) <span class="text-red-500">*</span>@endif</label>
                @switch($f->type)
                    @case('textarea')
                        <textarea id="cf_{{ $f->id }}" name="{{ $name }}" rows="3" maxlength="5000" class="{{ $cls }}" {{ $req }}>{{ $val }}</textarea>
                        @break
                    @case('number')
                        <input type="number" step="any" id="cf_{{ $f->id }}" name="{{ $name }}" value="{{ $val }}" @if($f->min_value !== null) min="{{ (float) $f->min_value }}" @endif @if($f->max_value !== null) max="{{ (float) $f->max_value }}" @endif class="{{ $cls }}" {{ $req }}>
                        @break
                    @case('date')
                        <input type="date" id="cf_{{ $f->id }}" name="{{ $name }}" value="{{ $val }}" class="{{ $cls }}" {{ $req }}>
                        @break
                    @case('boolean')
                        <select id="cf_{{ $f->id }}" name="{{ $name }}" class="{{ $cls }}" {{ $req }}>
                            <option value=""></option>
                            <option value="1" @selected((string) $val === '1')>{{ __('نعم') }}</option>
                            <option value="0" @selected((string) $val === '0')>{{ __('لا') }}</option>
                        </select>
                        @break
                    @case('select')
                        <select id="cf_{{ $f->id }}" name="{{ $name }}" class="{{ $cls }}" {{ $req }}>
                            <option value=""></option>
                            @foreach($f->options as $o)
                                <option value="{{ $o->id }}" @selected((string) $val === (string) $o->id)>{{ $o->label }}</option>
                            @endforeach
                        </select>
                        @break
                    @default
                        <input type="text" id="cf_{{ $f->id }}" name="{{ $name }}" value="{{ $val }}" maxlength="255" class="{{ $cls }}" {{ $req }}>
                @endswitch
                @error('cf.' . $f->id)<p class="text-red-600 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
</div>
@endif
