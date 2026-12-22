{{-- Large-company controls of one role: project visibility and approval limits --}}
<form method="POST" action="{{ route('facility.roles.controls', $role) }}" class="mt-4 pt-4 border-t" style="border-color:var(--brand-border)">
    @csrf @method('PUT')
    <h3 class="text-sm font-semibold mb-3"><i class="fas fa-sliders ml-1 tone-text"></i>{{ __('ضوابط الدور') }}</h3>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
        <div>
            <label>{{ __('المشاريع التي يراها') }}</label>
            <select name="project_scope" class="w-full">
                <option value="all" @selected(($role->project_scope ?? 'all') === 'all')>{{ __('كل مشاريع الشركة') }}</option>
                <option value="assigned" @selected($role->project_scope === 'assigned')>{{ __('المشاريع المسند لها فقط') }}</option>
            </select>
            <p class="text-xs tone-muted mt-1">{{ __('تسند الموظف لمشروع من صفحة المشروع ← أعضاء المشروع في النظام.') }}</p>
        </div>
    </div>

    <p class="text-xs font-semibold mb-1">{{ __('حدود الاعتماد (ر.س)') }}</p>
    <p class="text-xs tone-muted mb-2">{{ __('أعلى مبلغ يعتمده الدور بنفسه. فوقه يتحول الإجراء لطلب موافقة يصعد لصاحب الحد الأعلى ثم للمالك. اتركه فاضي = بدون حد، و 0 = كل شيء يحتاج موافقة.') }}</p>
    <div class="grid grid-cols-1 md:grid-cols-5 gap-3 mb-4">
        @foreach(\App\Support\ApprovalChain::TYPES as $type => $def)
            <div>
                <label class="text-xs">{{ __($def[0]) }}</label>
                <input type="number" step="0.01" min="0" name="limits[{{ $type }}]" value="{{ isset($roleLimits[$type]) ? (float) $roleLimits[$type] : '' }}" placeholder="{{ __('بدون حد') }}" class="w-full" dir="ltr">
            </div>
        @endforeach
    </div>
    <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-floppy-disk me-1"></i>{{ __('حفظ الضوابط') }}</button>
</form>
