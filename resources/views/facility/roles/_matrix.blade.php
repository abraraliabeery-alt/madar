{{-- Permission checkboxes grouped by area. Needs: $checked (array of names), $prefix (unique id prefix), $label (closure) --}}
<div class="flex flex-wrap items-center gap-3 mb-3">
    <input type="search" class="perm-search text-sm" style="max-width:18rem" placeholder="{{ __('ابحث عن صلاحية') }}" aria-label="{{ __('ابحث عن صلاحية') }}">
    <details class="text-xs tone-muted">
        <summary class="cursor-pointer">{{ __('كيف تتداخل الصلاحيات؟') }}</summary>
        <ul class="list-disc pr-5 mt-2 space-y-1">
            <li>{{ __('صلاحية التعديل أو الإدارة تشمل العرض تلقائيا، وإلغاء العرض يلغي التعديل.') }}</li>
            <li>{{ __('عرض مشاريع التنفيذ لا يكشف قيم العقود والهوامش والتكاليف؛ هذه تحتاج «عرض جدول الكميات والمستخلصات».') }}</li>
            <li>{{ __('رواتب الموظفين وتكلفتهم الشهرية تظهر فقط لمن لديه «عرض مسير الرواتب» أو تعديل الموارد البشرية.') }}</li>
            <li>{{ __('مندوب مبيعات التطوير العقاري يرى الوحدات والأسعار وعقود البيع؛ التكاليف والقروض وحساب الضمان والأرباح تحتاج «عرض المحاسبة والقيود».') }}</li>
            <li>{{ __('سداد المورد صلاحية مدفوعات، لا صلاحية مشتريات.') }}</li>
            <li>{{ __('إذا كان للموظف أكثر من دور فإنه يجمع صلاحياتها كلها.') }}</li>
        </ul>
    </details>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
    @foreach(\App\Support\FacilityAccess::GROUPS as $group => $perms)
        <fieldset class="perm-group rounded-xl border p-4" style="border-color:var(--brand-border)">
            <legend class="text-xs font-bold px-1 tone-text">{{ __($group) }}</legend>
            <div class="space-y-2" data-no-unify>
                @foreach($perms as $p)
                    <label class="perm-item flex items-start gap-2 text-sm cursor-pointer" for="{{ $prefix }}-{{ $p }}">
                        <input type="checkbox" class="perm-cb mt-1" id="{{ $prefix }}-{{ $p }}" name="permissions[]" value="{{ $p }}" @checked(in_array($p, $checked, true)) style="accent-color:var(--brand-brown)">
                        <span>{{ $label($p) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach
</div>
