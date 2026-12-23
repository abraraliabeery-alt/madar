@props(['name' => 'password', 'label', 'autocomplete' => 'current-password', 'hint' => null, 'minlength' => null])

<div class="mb-6">
    <div class="flex items-center justify-between mb-2">
        <label for="{{ $name }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
        {{ $slot }}
    </div>
    <div class="relative">
        <input id="{{ $name }}" type="password" name="{{ $name }}" required autocomplete="{{ $autocomplete }}" @if($minlength) minlength="{{ $minlength }}" @endif
               class="w-full ps-4 pe-12 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent transition-colors @error($name) border-red-500 @enderror">
        <button type="button" data-toggle-password="{{ $name }}" aria-label="{{ __('إظهار كلمة المرور') }}" aria-pressed="false" class="absolute inset-y-0 end-0 px-4 text-gray-500 hover:text-gray-700">
            <i class="fas fa-eye"></i>
        </button>
    </div>
    @if($hint)<p class="mt-1 text-sm text-gray-500">{{ $hint }}</p>@endif
    @error($name)<p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
</div>

@once
<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-toggle-password]');
        if (!button) return;
        var input = document.getElementById(button.dataset.togglePassword);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', show ? 'true' : 'false');
        button.firstElementChild.className = 'fas ' + (show ? 'fa-eye-slash' : 'fa-eye');
    });
</script>
@endonce
