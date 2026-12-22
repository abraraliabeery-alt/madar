{{-- Fields of a factory or supplier product, shown when the chosen category is under "مواد البناء".
     Used by the create and edit forms; the script hides the property-only parts (address, map, rent) for these. --}}
@php
    $mp = $product ?? null;
    $mpSalePrice = $mp ? optional($mp->offers()->where('offer_type', 'sale')->latest('id')->first())->price : null;
@endphp
<div id="material-fields" class="mb-8 bg-white rounded-xl border border-amber-200 p-4 sm:p-5 shadow-sm hidden">
    <h5 class="text-base sm:text-lg font-semibold text-gray-800 mb-1 pb-2 border-b border-gray-200">بيانات المنتج والتوريد</h5>
    <p class="text-sm text-gray-500 mb-4">هذا المنتج من مواد البناء، فلا يحتاج عنوان أو خريطة. حدد السعر ووحدته ومدة التوريد.</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div>
            <label for="material_price" class="block text-sm font-medium text-gray-700 mb-2">السعر (ر.س)</label>
            <input type="number" step="0.01" min="0" id="material_price" data-material-input name="sale_offer[price]"
                   value="{{ old('sale_offer.price', $mpSalePrice) }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500" disabled>
            @error('sale_offer.price')<p class="text-red-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="price_unit" class="block text-sm font-medium text-gray-700 mb-2">وحدة السعر <span class="text-red-500">*</span></label>
            <select id="price_unit" name="price_unit" data-material-input class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500" disabled>
                @foreach(\App\Services\MaterialCatalog::unitOptions() as $value => $label)
                    <option value="{{ $value }}" @selected(old('price_unit', $mp?->price_unit ?? 'sqm') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('price_unit')<p class="text-red-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="flex items-end pb-2">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="price_on_request" value="0" data-material-input disabled>
                <input type="checkbox" id="price_on_request" name="price_on_request" value="1" data-material-input disabled
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded" @checked(old('price_on_request', $mp?->price_on_request))>
                السعر عند الطلب (لا يظهر رقم للعملاء)
            </label>
        </div>
        <div>
            <label for="min_order_qty" class="block text-sm font-medium text-gray-700 mb-2">أقل كمية للطلب</label>
            <input type="number" step="0.01" min="0" id="min_order_qty" name="min_order_qty" data-material-input disabled
                   value="{{ old('min_order_qty', $mp?->min_order_qty) }}" placeholder="مثال: 50"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('min_order_qty')<p class="text-red-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="lead_time_days" class="block text-sm font-medium text-gray-700 mb-2">مدة التوريد (بالأيام)</label>
            <input type="number" min="0" id="lead_time_days" name="lead_time_days" data-material-input disabled
                   value="{{ old('lead_time_days', $mp?->lead_time_days) }}" placeholder="مثال: 7"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('lead_time_days')<p class="text-red-600 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="availability" class="block text-sm font-medium text-gray-700 mb-2">التوفر</label>
            <select id="availability" name="availability" data-material-input disabled class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                @foreach(\App\Services\MaterialCatalog::availabilityOptions() as $value => $label)
                    <option value="{{ $value }}" @selected(old('availability', $mp?->availability ?? 'in_stock') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const materialIds = @json(\App\Services\MaterialCatalog::categoryIds());
    const categorySelect = document.getElementById('category_id');
    const box = document.getElementById('material-fields');
    if (!categorySelect || !box) return;
    const form = box.closest('form') || document;
    // Property-only parts: the address/map section, the sale/rent choice and their offer boxes
    const propertyOnly = ['location-info', 'offer-type-flags', 'sale-offer-fields', 'rent-offer-fields']
        .map(id => document.getElementById(id)).filter(Boolean);
    const stepperTitle = document.getElementById('stepper-title');
    const originalTitle = stepperTitle ? stepperTitle.textContent : '';

    const apply = () => {
        const isMaterial = materialIds.includes(parseInt(categorySelect.value, 10));
        box.classList.toggle('hidden', !isMaterial);
        box.querySelectorAll('[data-material-input]').forEach(el => { el.disabled = !isMaterial; });
        propertyOnly.forEach(section => {
            if (section.id === 'location-info') {
                // a step of the create form's stepper: skip it rather than hide it (the stepper shows one step at a time)
                section.dataset.skip = isMaterial ? '1' : '';
                const stepBtn = document.querySelector('.step-btn[data-target="location-info"]');
                if (stepBtn) stepBtn.style.display = isMaterial ? 'none' : '';
                if (isMaterial) section.classList.add('hidden');
                else if (!stepBtn) section.classList.remove('hidden');
            } else if (isMaterial) {
                section.classList.add('hidden');
            } else if (!section.id.endsWith('offer-fields')) {
                section.classList.remove('hidden');
            }
            section.querySelectorAll('input, select, textarea').forEach(el => {
                if (isMaterial) {
                    if (el.required) { el.dataset.wasRequired = '1'; el.required = false; }
                    if (el.name && el.name.startsWith('sale_offer')) { el.disabled = true; }
                } else {
                    if (el.dataset.wasRequired) { el.required = true; }
                    if (el.name && el.name.startsWith('sale_offer')) { el.disabled = false; }
                }
            });
        });
        if (!isMaterial) {
            // give the property boxes back to their own toggles
            ['available_for_sale', 'available_for_rent'].forEach(id => document.getElementById(id)?.dispatchEvent(new Event('change')));
        }
        // The city stays (where the factory delivers from), but is not required
        const city = form.querySelector('[name="city_id"]');
        if (city) {
            if (isMaterial && city.required) { city.dataset.wasRequired = '1'; city.required = false; }
            if (!isMaterial && city.dataset.wasRequired) { city.required = true; }
        }
        if (stepperTitle) stepperTitle.textContent = isMaterial ? 'إضافة منتج' : originalTitle;
        relabel(isMaterial);
    };

    // The form speaks of "عقار": for a material it says "منتج" (labels, buttons, placeholders)
    const page = form === document ? document.body : (form.closest('.max-w-7xl') || form);
    const originals = new Map();
    const swap = t => t.replace(/العقارات/g, 'المنتجات').replace(/العقار/g, 'المنتج').replace(/عقارات/g, 'منتجات').replace(/عقار/g, 'منتج');
    const relabel = (isMaterial) => {
        const walker = document.createTreeWalker(page, NodeFilter.SHOW_TEXT);
        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
            if (!node.nodeValue.includes('عقار') && !originals.has(node)) continue;
            if (node.parentElement?.closest('script, style, option, textarea')) continue;
            if (!originals.has(node)) originals.set(node, node.nodeValue);
            node.nodeValue = isMaterial ? swap(originals.get(node)) : originals.get(node);
        }
        page.querySelectorAll('[placeholder]').forEach(el => {
            if (el.dataset.phOriginal === undefined) {
                if (!/عقار|شقة/.test(el.placeholder)) return;
                el.dataset.phOriginal = el.placeholder;
            }
            el.placeholder = isMaterial ? (/شقة/.test(el.dataset.phOriginal) ? 'مثال: رخام كرارا أبيض 2 سم' : swap(el.dataset.phOriginal)) : el.dataset.phOriginal;
        });
    };
    categorySelect.addEventListener('change', apply);
    // the create form fills its category list after load
    new MutationObserver(apply).observe(categorySelect, { childList: true });
    apply();
});
</script>
@endpush
