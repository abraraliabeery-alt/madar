{{--
    The custom fields of a project, tree node or product, in one place for every form that shows them
    (project-tree node form, project form, product edit form; the last two load it through
    facility.attributes.by-category?format=html when the category changes).

    $fields  Attribute models (with options)
    $values  attribute id => value as the form holds it (option id for list fields, 1/0 for yes/no)
    $emptyText / $emptyLink  optional message when there are no fields
--}}
@php
    $values = $values ?? [];
    $inputType = fn ($type) => $type === 'number' ? 'number' : ($type === 'date' ? 'date' : 'text');
@endphp
@if($fields->isEmpty())
    <p class="text-sm tone-muted mb-0">{{ $emptyText ?? __('لا توجد حقول لهذا المستوى بعد.') }}
        @if(!empty($emptyLink) && \App\Support\FacilityAccess::canOpen('facility.attributes.index'))
            <a href="{{ $emptyLink }}">{{ __('أضف حقولا لهذا المستوى') }}</a>
        @endif
    </p>
@else
    <div class="row g-3">
        @foreach($fields as $f)
            @php
                $val = (string) ($values[$f->id] ?? '');
                $name = 'attributes[' . $f->id . '][value]';
                if ($f->type === 'select' && $val !== '' && !$f->options->contains('id', (int) $val)) {
                    // A value kept as text (older forms posted the label): show it selected under its option
                    $val = (string) ($f->options->first(fn ($o) => in_array($val, $o->allLabels(), true))?->id ?? $val);
                }
            @endphp
            <div class="col-12 col-md-6">
                <label class="form-label" for="attr_{{ $f->id }}">{{ $f->getTranslatedName() ?: ('#' . $f->id) }} @if($f->required)<span class="text-danger">*</span>@endif</label>
                @switch($f->type)
                    @case('textarea')
                        <textarea class="form-control w-full" rows="2" id="attr_{{ $f->id }}" name="{{ $name }}" @required($f->required)>{{ $val }}</textarea>
                        @break
                    @case('boolean')
                        <select class="form-select w-full" id="attr_{{ $f->id }}" name="{{ $name }}" @required($f->required)>
                            <option value=""></option>
                            <option value="1" @selected($val === '1')>{{ __('نعم') }}</option>
                            <option value="0" @selected($val === '0')>{{ __('لا') }}</option>
                        </select>
                        @break
                    @case('select')
                        <select class="form-select w-full" id="attr_{{ $f->id }}" name="{{ $name }}" @required($f->required)>
                            <option value=""></option>
                            @foreach($f->options as $o)
                                <option value="{{ $o->id }}" @selected($val === (string) $o->id)>{{ $o->label }}</option>
                            @endforeach
                        </select>
                        @break
                    @default
                        <input class="form-control w-full" id="attr_{{ $f->id }}" name="{{ $name }}" value="{{ $val }}" @required($f->required)
                            type="{{ $inputType($f->type) }}" @if($f->type === 'number') step="any" @if($f->min_value !== null) min="{{ (float) $f->min_value }}" @endif @if($f->max_value !== null) max="{{ (float) $f->max_value }}" @endif @endif>
                @endswitch
                <input type="hidden" name="attributes[{{ $f->id }}][attribute_id]" value="{{ $f->id }}">
                @error('attributes.' . $f->id . '.value') <div class="text-danger small">{{ $message }}</div> @enderror
            </div>
        @endforeach
    </div>
@endif
