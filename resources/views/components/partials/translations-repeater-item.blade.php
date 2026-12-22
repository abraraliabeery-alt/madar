@php
    $index = $index ?? 0;
    $item = $item ?? [];
    $fields = $fields ?? [];
    $namePrefix = $namePrefix ?? 'translations';
    $normalizedLocales = $normalizedLocales ?? [];
    $removeLabel = $removeLabel ?? __('حذف الترجمة');
    $errorBag = $errorBag ?? 'default';
    $template = $template ?? false;
    $fieldInputClass = !empty($inputClass) ? $inputClass : 'form-control';
    // The first card in Arabic is the main one: shown bare, like the project form
    $primary = !$template && (int) $index === 0 && (data_get($item, 'locale') ?? old($namePrefix.'.'.$index.'.locale') ?? 'ar') === 'ar';
@endphp

<div class="card shadow-sm{{ $primary ? ' tr-primary' : '' }}" data-tr-item data-index="{{ $index }}">
    <div class="card-body">
        <div class="d-flex align-items-start justify-content-between gap-2">
            <div class="flex-grow-1">
                @if($template)
                    <div class="">
                        <label class="form-label" for="{{ $namePrefix }}[{{ $index }}][locale]">{{ __('اللغة') }}</label>
                        <select
                            class="form-select"
                            name="{{ $namePrefix }}[{{ $index }}][locale]"
                            id="{{ $namePrefix }}[{{ $index }}][locale]"
                        >
                            <option value="">{{ __('اختر اللغة') }}</option>
                            @foreach($normalizedLocales as $loc)
                                <option value="{{ $loc['code'] }}">{{ $loc['label'] }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback d-none" data-tr-invalid-for="locale"></div>
                    </div>
                @else
                    @php
                        $localeName = $namePrefix.'['.$index.'][locale]';
                        $localeErrorName = $namePrefix.'.'.$index.'.locale';
                        $localeHasError = $errors->getBag($errorBag)->has($localeErrorName);
                        $localeCurrent = data_get($item, 'locale') ?? old($localeName) ?? ((int) $index === 0 ? 'ar' : '');
                    @endphp
                    <div class="">
                        <label class="form-label" for="{{ $localeName }}">{{ __('اللغة') }}</label>
                        <select
                            class="form-select{{ $localeHasError ? ' is-invalid' : '' }}"
                            name="{{ $localeName }}"
                            id="{{ $localeName }}"
                        >
                            <option value="">{{ __('اختر اللغة') }}</option>
                            @foreach($normalizedLocales as $loc)
                                <option value="{{ $loc['code'] }}" {{ (string) $localeCurrent === (string) $loc['code'] ? 'selected' : '' }}>
                                    {{ $loc['label'] }}
                                </option>
                            @endforeach
                        </select>
                        @error($localeErrorName, $errorBag)
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                @endif
            </div>
            <div class="pt-4">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-tr-remove>
                    {{ $removeLabel }}
                </button>
            </div>
        </div>

        <div class="row g-3 mt-1">
            @foreach($fields as $f)
                @php
                    $key = $f['key'] ?? null;
                    // حقول النص الطويل تطلع textarea تلقائيا إلا لو النوع محدد صراحة
                    $type = $f['type'] ?? (in_array($key, ['description', 'notes', 'details', 'bio', 'text', 'summary'], true) ? 'textarea' : 'input');
                    $autoText = !isset($f['type']) && $type === 'textarea';
                    $label = $f['label'] ?? null;
                    $requiredFirst = (bool) ($f['requiredFirst'] ?? false);
                    $requiredAll = (bool) ($f['required'] ?? false);
                    $rows = $f['rows'] ?? ($autoText ? 1 : 4);
                    $placeholder = $f['placeholder'] ?? null;

                    $fieldName = $key ? ($namePrefix.'['.$index.']['.$key.']') : null;
                    $errorName = $key ? ($namePrefix.'.'.$index.'.'.$key) : null;
                    $value = $key ? data_get($item, $key) : null;
                    $required = (!$template && ($requiredAll || ((int) $index === 0 && $requiredFirst)));
                @endphp

                @if($key)
                    <div class="col-12">
                        @if($template)
                            <label class="form-label" for="{{ $namePrefix }}[{{ $index }}][{{ $key }}]">{{ $label }}</label>
                            @if($type === 'textarea')
                                <textarea
                                    class="{{ $fieldInputClass }}"
                                    name="{{ $namePrefix }}[{{ $index }}][{{ $key }}]"
                                    id="{{ $namePrefix }}[{{ $index }}][{{ $key }}]"
                                    data-tr-required-first="{{ $requiredFirst ? '1' : '' }}"
                                    data-tr-required="{{ $requiredAll ? '1' : '' }}"
                                    rows="{{ $rows }}"
                                    data-autogrow="1"
                                    placeholder="{{ $placeholder }}"
                                ></textarea>
                            @else
                                <input
                                    class="{{ $fieldInputClass }}"
                                    name="{{ $namePrefix }}[{{ $index }}][{{ $key }}]"
                                    id="{{ $namePrefix }}[{{ $index }}][{{ $key }}]"
                                    data-tr-required-first="{{ $requiredFirst ? '1' : '' }}"
                                    data-tr-required="{{ $requiredAll ? '1' : '' }}"
                                    placeholder="{{ $placeholder }}"
                                >
                            @endif
                            <div class="invalid-feedback d-none" data-tr-invalid-for="{{ $key }}"></div>
                        @else
                            @php
                                $hasError = $errorName ? $errors->getBag($errorBag)->has($errorName) : false;
                                // A group-level error (e.g. "name missing in every language") marks the first main field
                                if (!$hasError && $errors->getBag($errorBag)->has($namePrefix) && $loop->first && (int) $index === 0) {
                                    $hasError = true;
                                }
                                $currentValue = $value ?? ($fieldName ? old($fieldName) : null);
                            @endphp
                            @if($label)
                                <label for="{{ $fieldName }}" class="form-label">
                                    {{ $label }}
                                    @if($required)
                                        <span class="text-danger">*</span>
                                    @endif
                                </label>
                            @endif
                            @if($type === 'textarea')
                                <textarea
                                    class="{{ $fieldInputClass }}{{ $hasError ? ' is-invalid' : '' }}"
                                    name="{{ $fieldName }}"
                                    id="{{ $fieldName }}"
                                    rows="{{ $rows }}"
                                    data-autogrow="1"
                                    placeholder="{{ $placeholder }}"
                                    @if($required) required @endif
                                >{{ $currentValue }}</textarea>
                            @else
                                <input
                                    class="{{ $fieldInputClass }}{{ $hasError ? ' is-invalid' : '' }}"
                                    name="{{ $fieldName }}"
                                    id="{{ $fieldName }}"
                                    value="{{ $currentValue }}"
                                    placeholder="{{ $placeholder }}"
                                    @if($required) required @endif
                                >
                            @endif
                            @if($errorName)
                                @error($errorName, $errorBag)
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            @endif
                        @endif
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</div>
