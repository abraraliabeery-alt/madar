@props(['fields'])
@php $cls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500'; @endphp
@foreach($fields as $f)
    @php $name = 'cff[' . $f->id . ']'; $cur = request('cff.' . $f->id); @endphp
    <div data-custom-filter="{{ $f->id }}">
        <label class="block text-xs text-gray-500 mb-1">{{ $f->getTranslatedName() }}</label>
        @switch($f->type)
            @case('number')
                <div class="flex gap-2">
                    <input type="number" step="any" name="{{ $name }}[min]" value="{{ $cur['min'] ?? '' }}" placeholder="{{ __('من') }}" class="{{ $cls }}">
                    <input type="number" step="any" name="{{ $name }}[max]" value="{{ $cur['max'] ?? '' }}" placeholder="{{ __('إلى') }}" class="{{ $cls }}">
                </div>
                @break
            @case('date')
                <div class="flex gap-2">
                    <input type="date" name="{{ $name }}[from]" value="{{ $cur['from'] ?? '' }}" class="{{ $cls }}">
                    <input type="date" name="{{ $name }}[to]" value="{{ $cur['to'] ?? '' }}" class="{{ $cls }}">
                </div>
                @break
            @case('boolean')
                <select name="{{ $name }}" class="{{ $cls }}">
                    <option value="">{{ __('الكل') }}</option>
                    <option value="1" @selected((string) $cur === '1')>{{ __('نعم') }}</option>
                    <option value="0" @selected((string) $cur === '0')>{{ __('لا') }}</option>
                </select>
                @break
            @case('select')
                <select name="{{ $name }}" class="{{ $cls }}">
                    <option value="">{{ __('الكل') }}</option>
                    @foreach($f->options as $o)
                        <option value="{{ $o->id }}" @selected((string) $cur === (string) $o->id)>{{ $o->label }}</option>
                    @endforeach
                </select>
                @break
            @default
                <input type="text" name="{{ $name }}" value="{{ is_array($cur) ? '' : $cur }}" class="{{ $cls }}">
        @endswitch
    </div>
@endforeach
