<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="md:col-span-2">
        @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('facility.maintenance.request_title'), 'requiredFirst' => true], ['key' => 'description', 'label' => __('facility.maintenance.description'), 'type' => 'textarea', 'rows' => 3]], 'items' => \App\Support\Translations::items(($maintenance ?? null), ['title','description'])])
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.product') }}</label>
        <select name="product_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            <option value="">{{ __('facility.maintenance.select_product') }}</option>
            @foreach($products as $id => $name)
                <option value="{{ $id }}" {{ old('product_id', $maintenance->product_id ?? request('product_id')) == $id ? 'selected' : '' }}>{{ $name }}</option>
            @endforeach
        </select>
        @error('product_id') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    @if(!empty($warranties))
    <div class="md:col-span-2 hidden rounded-lg border p-3 text-sm" data-warranty-box
         data-warranties='@json($warranties)'
         data-l-buyer="{{ __('المشتري') }}" data-l-contract="{{ __('عقد البيع') }}" data-l-handed="{{ __('تاريخ التسليم') }}"
         data-l-structure="{{ __('ضمان الهيكل حتى') }}" data-l-finishes="{{ __('ضمان التشطيبات والتركيبات حتى') }}"
         data-l-covered="{{ __('ساري') }}" data-l-expired="{{ __('منته') }}"
         data-l-title="{{ __('وحدة مسلمة لمشتر من مشاريع التطوير') }}">
        <div data-warranty-info></div>
        <label class="block text-sm font-medium text-gray-700 mt-2 mb-1">{{ __('الطلب يدخل تحت') }}</label>
        <select name="warranty_scope" class="w-full md:w-1/2 px-3 py-2 border border-gray-300 rounded-lg">
            <option value="">{{ __('تلقائي حسب الضمان الساري') }}</option>
            @foreach(\App\Models\MaintenanceRequest::warrantyScopeLabels() as $scope => $scopeLabel)
                <option value="{{ $scope }}" @selected(old('warranty_scope', $maintenance->warranty_scope ?? '') === $scope)>{{ $scopeLabel }}</option>
            @endforeach
        </select>
    </div>
    @endif

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.tenant') }}</label>
        <select name="tenant_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            <option value="">{{ __('facility.maintenance.select_tenant') }}</option>
            @foreach($tenants as $id => $name)
                <option value="{{ $id }}" {{ old('tenant_id', $maintenance->tenant_id ?? '') == $id ? 'selected' : '' }}>{{ $name }}</option>
            @endforeach
        </select>
        @error('tenant_id') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.type') }} <span class="text-red-500">*</span></label>
        <select name="type" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            @foreach(\App\Models\MaintenanceRequest::TYPES as $type)
                <option value="{{ $type }}" {{ old('type', $maintenance->type ?? 'maintenance') === $type ? 'selected' : '' }}>{{ __('facility.maintenance.types.' . $type) }}</option>
            @endforeach
        </select>
        @error('type') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.priority') }} <span class="text-red-500">*</span></label>
        <select name="priority" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            @foreach(\App\Models\MaintenanceRequest::PRIORITIES as $priority)
                <option value="{{ $priority }}" {{ old('priority', $maintenance->priority ?? 'medium') === $priority ? 'selected' : '' }}>{{ __('facility.maintenance.priorities.' . $priority) }}</option>
            @endforeach
        </select>
        @error('priority') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.assigned_to') }}</label>
        <select name="assigned_to" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            <option value="">{{ __('facility.maintenance.unassigned') }}</option>
            @foreach($users as $id => $name)
                <option value="{{ $id }}" {{ old('assigned_to', $maintenance->assigned_to ?? '') == $id ? 'selected' : '' }}>{{ $name }}</option>
            @endforeach
        </select>
        @error('assigned_to') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.scheduled_at') }}</label>
        <input type="date" name="scheduled_at" value="{{ old('scheduled_at', isset($maintenance->scheduled_at) ? $maintenance->scheduled_at->format('Y-m-d') : '') }}"
               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
        @error('scheduled_at') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.cost') }}</label>
        <input type="number" step="0.01" min="0" name="cost" value="{{ old('cost', $maintenance->cost ?? '') }}"
               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
        @error('cost') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    @if(isset($maintenance))
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('facility.maintenance.status') }}</label>
            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                @foreach(\App\Models\MaintenanceRequest::STATUSES as $status)
                    <option value="{{ $status }}" {{ old('status', $maintenance->status) === $status ? 'selected' : '' }}>{{ __('facility.maintenance.statuses.' . $status) }}</option>
                @endforeach
            </select>
            @error('status') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
        </div>
    @endif

    
</div>

@if(!empty($warranties))
@push('scripts')
<script>
(function () {
    const box = document.querySelector('[data-warranty-box]');
    const select = document.querySelector('select[name="product_id"]');
    if (!box || !select) return;
    const data = JSON.parse(box.dataset.warranties), l = box.dataset;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const badge = ok => '<span class="' + (ok ? 'text-green-700' : 'text-red-700') + ' font-semibold">' + (ok ? l.lCovered : l.lExpired) + '</span>';
    const show = () => {
        const w = data[select.value];
        box.classList.toggle('hidden', !w);
        box.querySelector('select').disabled = !w;
        if (!w) return;
        box.querySelector('[data-warranty-info]').innerHTML = '<div class="font-semibold mb-1">' + esc(l.lTitle) + '</div>'
            + '<div>' + esc(l.lBuyer) + ': ' + esc(w.buyer) + (w.phone ? ' · ' + esc(w.phone) : '') + ' — ' + esc(l.lContract) + ' ' + esc(w.contract) + ' — ' + esc(l.lHanded) + ' ' + esc(w.handed_over) + '</div>'
            + '<div>' + esc(l.lStructure) + ' ' + esc(w.structure_until) + ' ' + badge(w.structure_covered) + ' · ' + esc(l.lFinishes) + ' ' + esc(w.finishes_until) + ' ' + badge(w.finishes_covered) + '</div>';
    };
    select.addEventListener('change', show);
    show();
})();
</script>
@endpush
@endif
