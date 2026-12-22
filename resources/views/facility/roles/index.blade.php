@extends('facility.layouts.app')

@section('title', __('الأدوار والصلاحيات'))

@php
    use App\Support\FacilityAccess;
    $label = fn ($p) => $labels[$p] ?? (FacilityAccess::CATALOG[$p][0] ?? $p);
    $templates = collect(FacilityAccess::TEMPLATES)->map(fn ($v, $k) => FacilityAccess::templatePermissions($k));
    $openId = (int) request('open');
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <a href="{{ route('facility.users.index') }}" class="text-xs tone-muted"><i class="fas fa-arrow-right ml-1"></i>{{ __('فريق العمل') }}</a>
            <h1 class="text-2xl font-bold">{{ __('الأدوار والصلاحيات') }}</h1>
            <p class="text-sm">{{ __('سم أدوار شركتك وحدد ما يمكن لكل دور رؤيته وتعديله. يرى الموظف في اللوحة الأقسام المسموحة لدوره فقط.') }}</p>
        </div>
        <a href="#newRoleBox" onclick="document.getElementById('newRoleBox').open = true" class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('دور جديد') }}</a>
    </div>

    {{-- Existing roles --}}
    @forelse($roles as $role)
        @php $mine = $role->permissions->pluck('name')->all(); $count = $members[$role->id] ?? 0; @endphp
        <details class="bg-white rounded-lg shadow-sm mb-3" @if($openId === $role->id || ($errors->any() && old('_role') == $role->id)) open @endif>
            <summary class="p-5 cursor-pointer flex items-center justify-between flex-wrap gap-3">
                <span class="font-semibold"><i class="fas fa-user-shield ml-1 tone-text"></i>{{ $role->tr('display_name') ?: \App\Helpers\LanguageHelper::label($role->name) }}</span>
                <span class="flex items-center gap-2 text-xs" data-no-unify>
                    <span class="px-2 py-0.5 rounded-full tone-soft">{{ $count }} {{ __('موظف') }}</span>
                    @php $permCount = count(array_intersect($mine, array_keys(FacilityAccess::CATALOG))); @endphp
                    @if($permCount === 0)
                        <span class="px-2 py-0.5 rounded-full tone-alert" title="{{ __('من يحمل هذا الدور وحده لن يفتح أي صفحة') }}"><i class="fas fa-triangle-exclamation ml-1"></i>{{ __('بلا صلاحيات') }}</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full tone-outline">{{ $permCount }} {{ __('صلاحية') }}</span>
                    @endif
                </span>
            </summary>
            <div class="px-5 pb-5">
                <form method="POST" action="{{ route('facility.roles.update', $role) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="_role" value="{{ $role->id }}">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end mb-4">
                        <div class="md:col-span-2">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'display_name', 'label' => __('اسم الدور'), 'requiredFirst' => true, 'placeholder' => __('مثال: مهندس موقع، مسؤول مشتريات، شريك')], ['key' => 'description', 'label' => __('وصف الدور'), 'type' => 'textarea', 'rows' => 2]], 'items' => $role->translations->count() ? $role->translations->map(fn ($t) => ['locale' => $t->locale, 'display_name' => $t->display_name, 'description' => $t->description])->values()->all() : [['locale' => app()->getLocale(), 'display_name' => $role->name]]])</div>
                        <div><button class="btn btn-primary w-full"><i class="fas fa-floppy-disk me-1"></i>{{ __('حفظ') }}</button></div>
                    </div>
                    @include('facility.roles._matrix', ['checked' => $mine, 'prefix' => 'r' . $role->id])
                </form>
                @include('facility.roles._controls', ['role' => $role, 'roleLimits' => $limits[$role->id] ?? collect()])
                <form method="POST" action="{{ route('facility.roles.destroy', $role) }}" class="mt-3" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف الدور؟')) }})">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-secondary btn-sm" @disabled($count > 0) title="{{ $count > 0 ? __('انقل موظفيه لدور آخر أولا') : '' }}"><i class="fas fa-trash me-1"></i>{{ __('حذف الدور') }}</button>
                </form>
            </div>
        </details>
    @empty
        <div class="rounded-2xl tone-soft p-5 text-sm"><i class="fas fa-circle-info ml-1"></i>{{ __('لا توجد أدوار بعد. أنشئ أول دور من النموذج أدناه، ثم أضف موظفيك إليه من صفحة فريق العمل.') }}</div>
    @endforelse

    {{-- New role --}}
    {{-- the list comes first; the long new-role form stays folded until asked for --}}
    <details class="bg-white rounded-lg shadow-sm mt-6" id="newRoleBox" @if(($errors->any() && !old('_role')) || $roles->isEmpty()) open @endif>
    <summary class="p-5 cursor-pointer text-sm font-semibold"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('دور جديد') }}</summary>
    <form method="POST" action="{{ route('facility.roles.store') }}" class="px-5 pb-5" id="newRole">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end mb-4">
            <div class="md:col-span-2">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'display_name', 'label' => __('اسم الدور'), 'requiredFirst' => true, 'placeholder' => __('مثال: مهندس موقع، مسؤول مشتريات، شريك')], ['key' => 'description', 'label' => __('وصف الدور'), 'type' => 'textarea', 'rows' => 2]], 'items' => []])</div>
            <div><button class="btn btn-primary w-full"><i class="fas fa-check me-1"></i>{{ __('إنشاء الدور') }}</button></div>
        </div>
        <p class="text-xs tone-muted mb-2">{{ __('ابدأ من قالب جاهز (اختياري) ثم عدل الصلاحيات:') }}</p>
        <div class="flex flex-wrap gap-2 mb-4" data-no-unify>
            @foreach($templates as $name => $perms)
                <button type="button" class="role-template px-3 py-1.5 rounded-full text-xs font-semibold tone-outline" data-perms='@json($perms)'>{{ __($name) }}</button>
            @endforeach
            <button type="button" class="role-template px-3 py-1.5 rounded-full text-xs font-semibold tone-outline" data-perms='[]'>{{ __('بدون صلاحيات') }}</button>
        </div>
        @include('facility.roles._matrix', ['checked' => old('permissions', []), 'prefix' => 'new'])
    </form>
    </details>
</div>

<script>
(function () {
    // Ticking "manage/edit" also ticks the matching "view" (you can't edit what you can't see)
    document.addEventListener('change', function (e) {
        var cb = e.target;
        if (!cb.matches('.perm-cb')) return;
        var box = cb.closest('form');
        var name = cb.value;
        if (cb.checked && /\.(edit|manage)$/.test(name)) {
            var view = box.querySelector('.perm-cb[value="' + name.replace(/\.(edit|manage)$/, '.view') + '"]');
            if (view) view.checked = true;
        }
        if (!cb.checked && /\.view$/.test(name)) {
            ['edit', 'manage'].forEach(function (s) {
                var w = box.querySelector('.perm-cb[value="' + name.replace(/\.view$/, '.' + s) + '"]');
                if (w) w.checked = false;
            });
        }
    });
    // Filter a role's permission list as you type (matches the permission or its section)
    document.addEventListener('input', function (e) {
        if (!e.target.matches('.perm-search')) return;
        var q = e.target.value.trim().toLowerCase();
        var box = e.target.closest('form');
        box.querySelectorAll('.perm-group').forEach(function (g) {
            var groupHit = q && (g.querySelector('legend').textContent.toLowerCase().indexOf(q) !== -1);
            var any = false;
            g.querySelectorAll('.perm-item').forEach(function (l) {
                var hit = !q || groupHit || l.textContent.toLowerCase().indexOf(q) !== -1;
                l.style.display = hit ? '' : 'none';
                any = any || hit;
            });
            g.style.display = any ? '' : 'none';
        });
    });
    document.querySelectorAll('.role-template').forEach(function (b) {
        b.addEventListener('click', function () {
            var perms = JSON.parse(b.dataset.perms || '[]');
            var form = document.getElementById('newRole');
            form.querySelectorAll('.perm-cb').forEach(function (cb) { cb.checked = perms.indexOf(cb.value) !== -1; });
            document.querySelectorAll('.role-template').forEach(function (x) { x.classList.toggle('tone-solid', x === b); x.classList.toggle('tone-outline', x !== b); });
            var name = form.querySelector('input[name="translations[0][display_name]"]');
            if (name && !name.value && perms.length) name.value = b.textContent.trim();
        });
    });
})();
</script>
@endsection
