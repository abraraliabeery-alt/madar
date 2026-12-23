{{-- نوع الحساب: الخياران ظاهران معا --}}
@props(['selected' => null, 'required' => false])

@once
<style>
    .account-type { position: relative; border: 2px solid #d1d5db; transition: border-color .15s, background-color .15s; }
    .account-type::after { content: ''; position: absolute; top: .6rem; inset-inline-start: .6rem; width: 1.1rem; height: 1.1rem; border-radius: 50%; border: 2px solid #9ca3af; }
    input:checked + .account-type { border-color: var(--brand-brown); background-color: rgba(var(--brand-brown-rgb), .1); }
    input:checked + .account-type::after { border: 5px solid var(--brand-brown); }
    input:focus-visible + .account-type { outline: 3px solid rgba(var(--brand-brown-rgb), .45); outline-offset: 2px; }
</style>
@endonce

<fieldset class="mb-6">
    <legend class="block text-sm font-medium text-gray-700 mb-2">{{ __('نوع الحساب') }}</legend>
    <div class="grid grid-cols-2 gap-3">
        @foreach(['facility' => ['fa-building', __('منشأة'), __('أدير شركة أو مؤسسة')], 'client' => ['fa-user', __('فرد'), __('أبحث عن عقار أو خدمة')]] as $value => [$icon, $label, $hint])
            <label class="cursor-pointer">
                <input type="radio" name="login_intent" value="{{ $value }}" @required($required) class="peer sr-only" @checked($selected === $value)>
                <span class="account-type block h-full rounded-lg p-4 text-center">
                    <i class="fas {{ $icon }} text-xl text-primary-600"></i>
                    <span class="block mt-2 font-bold text-gray-900">{{ $label }}</span>
                    <span class="block mt-1 text-xs text-gray-600">{{ $hint }}</span>
                </span>
            </label>
        @endforeach
    </div>
    @error('login_intent')<p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
</fieldset>
