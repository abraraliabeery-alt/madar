@php
$items = old('items', $quote->exists ? $quote->items->toArray() : [[]]);
$terms = old('terms', $quote->terms->toArray());
$discounts = old('discounts', $quote->discounts->toArray());
$maxItem = count($items) > 0 ? max(array_keys($items)) : -1;
$maxTerm = count($terms) > 0 ? max(array_keys($terms)) : -1;
$maxDiscount = count($discounts) > 0 ? max(array_keys($discounts)) : -1;
@endphp

<div class="container mx-auto px-4 my-10">
    <div class="w-full max-w-6xl mx-auto">
        <h1 class="text-2xl font-bold text-gray-800 mb-6">
            {{ $quote->exists ? __('تعديل عرض السعر') : __('إنشاء عرض سعر') }}
        </h1>

        <form id="quoteForm" action="{{ $quote->exists ? route('facility.quotes.update', $quote) : route('facility.quotes.store') }}" method="POST">
            @csrf
            @if($quote->exists) @method('PUT') @endif

            {{-- Client & Header --}}
            <div class="bg-white rounded-md border border-gray-200 p-5 mb-6">
                <h5 class="text-lg font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-200">{{ __('بيانات العرض') }}</h5>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('رقم العرض') }}</label>
                        <input type="text" value="{{ $quoteNumber }}" disabled class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-100">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('عنوان العرض') }} <span class="text-red-500">*</span></label>
                        @include('components.translations-repeater', [
                            'locales' => config('locales.available', []),
                            'namePrefix' => 'translations',
                            'fields' => [['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true]],
                            'items' => $quote->exists ? $quote->translations->map(fn ($t) => ['locale' => $t->locale, 'title' => $t->title])->values()->all() : [],
                        ])
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('العميل') }}</label>
                        <select name="client_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-teal-500">
                            <option value="">—</option>
                            @foreach($clients as $c)<option value="{{ $c->id }}" @selected((int) old('client_id', $quote->client_id) === $c->id)>{{ $c->name }}</option>@endforeach
                        </select>
                        @if($clients->isEmpty())<p class="text-xs text-gray-400 mt-1">{{ __('سجل العميل أولا من') }} <a class="text-indigo-600 hover:underline" href="{{ route('facility.clients.create') }}">{{ __('سجل العملاء') }}</a></p>@endif
                    </div>
                    <div class="md:col-span-2 text-sm text-gray-500">
                        @if($quote->facilityClient)
                            {{ __('الجوال') }}: <bdi dir="ltr">{{ $quote->facilityClient->phone ?: '—' }}</bdi> · {{ __('البريد') }}: <bdi dir="ltr">{{ $quote->facilityClient->email ?: '—' }}</bdi>
                        @endif
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('الحالة') }}</label>
                        <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-teal-500">
                            @foreach($statuses as $status)
                                <option value="{{ $status->value }}" {{ old('status', $quote->status?->value ?? 'draft') === $status->value ? 'selected' : '' }}>{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="tax_rate" class="block text-sm font-medium text-gray-700 mb-1">{{ __('نسبة الضريبة %') }}</label>
                        <input type="number" id="tax_rate" name="tax_rate" step="0.01" min="0" max="100" value="{{ old('tax_rate', ($quote->tax_rate ?? 0.15) * 100) }}" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('ملاحظات') }}</label>
                        <textarea name="notes" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-teal-500">{{ old('notes', $quote->notes) }}</textarea>
                    </div>
                </div>
            </div>

            {{-- Items --}}
            <div class="bg-white rounded-md border border-gray-200 p-5 mb-6">
                <div class="flex justify-between items-center mb-4 pb-2 border-b border-gray-200">
                    <h5 class="text-lg font-semibold text-gray-800">{{ __('بنود السعر') }}</h5>
                    <button type="button" onclick="addItem()" class="inline-flex items-center gap-1 bg-gray-100 hover:bg-gray-200 text-gray-800 text-sm font-medium py-2 px-3 rounded-md">{{ __('+ إضافة بند') }}</button>
                </div>
                <div id="itemsList" class="space-y-4">
                    @foreach($items as $i => $item)
                        <div class="quote-item relative grid grid-cols-1 md:grid-cols-12 gap-4 p-4 bg-gray-50 rounded-md" data-index="{{ $i }}">
                            <button type="button" onclick="removeItem(this)" title="{{ __('حذف البند') }}" class="absolute top-2 end-2 w-6 h-6 bg-rose-100 hover:bg-rose-200 text-rose-700 text-xs rounded-md">×</button>
                            <div class="md:col-span-3">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الاسم') }}</label>
                                <input type="text" name="items[{{ $i }}][name]" value="{{ $item['name'] ?? '' }}" required class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الكمية') }}</label>
                                <input type="number" step="0.01" name="items[{{ $i }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" required class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm item-qty">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الوحدة') }}</label>
                                <input type="text" name="items[{{ $i }}][unit]" value="{{ $item['unit'] ?? '' }}" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm item-unit">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('سعر الوحدة') }}</label>
                                <input type="number" step="0.01" name="items[{{ $i }}][unit_price]" value="{{ $item['unit_price'] ?? 0 }}" required class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm item-price">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الإجمالي') }}</label>
                                <input type="text" readonly class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm bg-gray-100 item-total" value="0.00">
                            </div>
                            <div class="md:col-span-1 flex items-end gap-2">
                                <button type="button" onclick="suggestPrice({{ $i }})" title="{{ __('اقتراح سعر بالذكاء الاصطناعي') }}" class="ai-btn w-full py-2 bg-teal-600 hover:bg-teal-700 text-white text-xs rounded-md"><i class="fas fa-magic"></i></button>
                            </div>
                            <div class="md:col-span-12">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الوصف والمواصفات') }}</label>
                                <textarea name="items[{{ $i }}][description]" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">{{ $item['description'] ?? '' }}</textarea>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Terms --}}
            <div class="bg-white rounded-md border border-gray-200 p-5 mb-6">
                <div class="flex justify-between items-center mb-4 pb-2 border-b border-gray-200">
                    <h5 class="text-lg font-semibold text-gray-800">{{ __('الشروط والأحكام') }}</h5>
                    <button type="button" onclick="addTerm()" class="inline-flex items-center gap-1 bg-gray-100 hover:bg-gray-200 text-gray-800 text-sm font-medium py-2 px-3 rounded-md">{{ __('+ إضافة شرط') }}</button>
                </div>
                <div id="termsList" class="space-y-4">
                    @foreach($terms as $i => $term)
                        <div class="quote-term grid grid-cols-1 md:grid-cols-12 gap-4 p-4 bg-gray-50 rounded-md" data-index="{{ $i }}">
                            <div class="md:col-span-3">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('العنوان') }}</label>
                                <input type="text" name="terms[{{ $i }}][title]" value="{{ $term['title'] ?? '' }}" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                            </div>
                            <div class="md:col-span-8">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الشرط') }}</label>
                                <textarea name="terms[{{ $i }}][content]" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">{{ $term['content'] ?? '' }}</textarea>
                            </div>
                            <div class="md:col-span-1 flex items-end">
                                <button type="button" onclick="removeTerm(this)" class="w-full py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 text-xs rounded-md">×</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Discounts --}}
            <div class="bg-white rounded-md border border-gray-200 p-5 mb-6">
                <div class="flex justify-between items-center mb-4 pb-2 border-b border-gray-200">
                    <h5 class="text-lg font-semibold text-gray-800">{{ __('جدول الدفعات') }}</h5>
                    <button type="button" onclick="addDiscount()" class="inline-flex items-center gap-1 bg-gray-100 hover:bg-gray-200 text-gray-800 text-sm font-medium py-2 px-3 rounded-md">{{ __('+ إضافة دفعة') }}</button>
                </div>
                <div id="discountsList" class="space-y-4">
                    @foreach($discounts as $i => $discount)
                        <div class="quote-discount grid grid-cols-1 md:grid-cols-12 gap-4 p-4 bg-gray-50 rounded-md" data-index="{{ $i }}">
                            <div class="md:col-span-3">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('اسم الدفعة') }}</label>
                                <input type="text" name="discounts[{{ $i }}][name]" value="{{ $discount['name'] ?? '' }}" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('الطريقة') }}</label>
                                <select name="discounts[{{ $i }}][method]" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm discount-method">
                                    @foreach($methods as $method)
                                        <option value="{{ $method->value }}" {{ ($discount['method'] ?? 'percentage') === $method->value ? 'selected' : '' }}>{{ $method->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('القيمة') }}</label>
                                <input type="number" step="0.01" name="discounts[{{ $i }}][value]" value="{{ $discount['value'] ?? 0 }}" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm discount-value">
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-xs text-gray-500 mb-1">{{ __('شرط الاستحقاق') }}</label>
                                <input type="text" name="discounts[{{ $i }}][condition]" value="{{ $discount['condition'] ?? '' }}" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                            </div>
                            <div class="md:col-span-1 flex items-end">
                                <button type="button" onclick="removeDiscount(this)" class="w-full py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 text-xs rounded-md">×</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Totals --}}
            <div class="bg-white rounded-md border border-gray-200 p-5 mb-6">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 text-center">
                    <div>
                        <p class="text-sm text-gray-500">{{ __('المجموع الفرعي') }}</p>
                        <p class="text-xl font-bold text-gray-800" id="subtotal">{{ __('0.00 ر.س') }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">{{ __('الخصومات') }}</p>
                        <p class="text-xl font-bold text-rose-600" id="discountsTotal">{{ __('0.00 ر.س') }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">{{ __('الضريبة') }}</p>
                        <p class="text-xl font-bold text-gray-800" id="taxTotal">{{ __('0.00 ر.س') }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">{{ __('الإجمالي شامل الضريبة') }}</p>
                        <p class="text-2xl font-bold text-teal-700" id="grandTotal">{{ __('0.00 ر.س') }}</p>
                    </div>
                </div>
            </div>

            <x-custom-fields entity="quote" :model="$quote" />

            <div class="flex justify-end gap-3">
                <a href="{{ route('facility.quotes.index') }}" class="py-2.5 px-5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-md">{{ __('إلغاء') }}</a>
                <button type="submit" class="py-2.5 px-5 bg-teal-600 hover:bg-teal-700 text-white rounded-md">{{ __('إنشاء عرض السعر') }}</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
let itemIndex = {{ $maxItem + 1 }};
let termIndex = {{ $maxTerm + 1 }};
let discountIndex = {{ $maxDiscount + 1 }};

function addItem() {
    const i = itemIndex++;
    const html = `
        <div class="quote-item relative grid grid-cols-1 md:grid-cols-12 gap-4 p-4 bg-gray-50 rounded-md" data-index="${i}">
            <button type="button" onclick="removeItem(this)" title="${@js(__('حذف البند'))}" class="absolute top-2 end-2 w-6 h-6 bg-rose-100 hover:bg-rose-200 text-rose-700 text-xs rounded-md">×</button>
            <div class="md:col-span-3"><label class="block text-xs text-gray-500 mb-1">${@js(__('الاسم'))}</label><input type="text" name="items[${i}][name]" required class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"></div>
            <div class="md:col-span-2"><label class="block text-xs text-gray-500 mb-1">${@js(__('الكمية'))}</label><input type="number" step="0.01" name="items[${i}][quantity]" value="1" required class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm item-qty"></div>
            <div class="md:col-span-2"><label class="block text-xs text-gray-500 mb-1">${@js(__('الوحدة'))}</label><input type="text" name="items[${i}][unit]" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm item-unit"></div>
            <div class="md:col-span-2"><label class="block text-xs text-gray-500 mb-1">${@js(__('سعر الوحدة'))}</label><input type="number" step="0.01" name="items[${i}][unit_price]" value="0" required class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm item-price"></div>
            <div class="md:col-span-2"><label class="block text-xs text-gray-500 mb-1">${@js(__('الإجمالي'))}</label><input type="text" readonly class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm bg-gray-100 item-total" value="0.00"></div>
            <div class="md:col-span-1 flex items-end gap-2"><button type="button" onclick="suggestPrice(${i})" title="${@js(__('اقتراح سعر بالذكاء الاصطناعي'))}" class="ai-btn w-full py-2 bg-teal-600 hover:bg-teal-700 text-white text-xs rounded-md"><i class="fas fa-magic"></i></button></div>
            <div class="md:col-span-12"><label class="block text-xs text-gray-500 mb-1">${@js(__('الوصف والمواصفات'))}</label><textarea name="items[${i}][description]" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"></textarea></div>
        </div>
    `;
    document.getElementById('itemsList').insertAdjacentHTML('beforeend', html);
    recalc();
    attachListeners();
}

function addTerm() {
    const i = termIndex++;
    const html = `
        <div class="quote-term grid grid-cols-1 md:grid-cols-12 gap-4 p-4 bg-gray-50 rounded-md" data-index="${i}">
            <div class="md:col-span-3"><label class="block text-xs text-gray-500 mb-1">${@js(__('العنوان'))}</label><input type="text" name="terms[${i}][title]" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"></div>
            <div class="md:col-span-8"><label class="block text-xs text-gray-500 mb-1">${@js(__('الشرط'))}</label><textarea name="terms[${i}][content]" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"></textarea></div>
            <div class="md:col-span-1 flex items-end"><button type="button" onclick="this.closest('.quote-term').remove()" class="w-full py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 text-xs rounded-md">×</button></div>
        </div>
    `;
    document.getElementById('termsList').insertAdjacentHTML('beforeend', html);
}

function addDiscount() {
    const i = discountIndex++;
    const html = `
        <div class="quote-discount grid grid-cols-1 md:grid-cols-12 gap-4 p-4 bg-gray-50 rounded-md" data-index="${i}">
            <div class="md:col-span-3"><label class="block text-xs text-gray-500 mb-1">${@js(__('اسم الدفعة'))}</label><input type="text" name="discounts[${i}][name]" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"></div>
            <div class="md:col-span-2"><label class="block text-xs text-gray-500 mb-1">${@js(__('الطريقة'))}</label><select name="discounts[${i}][method]" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm discount-method">@foreach($methods as $method)<option value="{{ $method->value }}">{{ $method->label() }}</option>@endforeach</select></div>
            <div class="md:col-span-2"><label class="block text-xs text-gray-500 mb-1">${@js(__('القيمة'))}</label><input type="number" step="0.01" name="discounts[${i}][value]" value="0" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm discount-value"></div>
            <div class="md:col-span-4"><label class="block text-xs text-gray-500 mb-1">${@js(__('شرط الاستحقاق'))}</label><input type="text" name="discounts[${i}][condition]" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"></div>
            <div class="md:col-span-1 flex items-end"><button type="button" onclick="this.closest('.quote-discount').remove(); recalc();" class="w-full py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 text-xs rounded-md">×</button></div>
        </div>
    `;
    document.getElementById('discountsList').insertAdjacentHTML('beforeend', html);
    attachListeners();
    recalc();
}

function suggestPrice(index) {
    const item = document.querySelector(`.quote-item[data-index="${index}"]`);
    const name = item.querySelector('input[name$="[name]"]').value;
    const unit = item.querySelector('input[name$="[unit]"]').value;
    const btn = item.querySelector('.ai-btn');
    btn.innerHTML = '...';

    fetch('{{ route('facility.quotes.suggest-price') }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ name, unit })
    })
    .then(r => r.json())
    .then(data => {
        if (data.price) {
            item.querySelector('input[name$="[unit_price]"]').value = data.price;
        }
        btn.innerHTML = '<i class="fas fa-magic"></i>';
        recalc();
    })
    .catch(() => { btn.innerHTML = '<i class="fas fa-magic"></i>'; alert(@js(__('لم يتم الحصول على تسعير'))); });
}

function removeItem(btn) { btn.closest('.quote-item').remove(); recalc(); }

function attachListeners() {
    document.querySelectorAll('.item-qty, .item-price, .discount-value, .discount-method, #tax_rate').forEach(el => {
        el.removeEventListener('input', recalc);
        el.removeEventListener('change', recalc);
        el.addEventListener('input', recalc);
        el.addEventListener('change', recalc);
    });
}

function recalc() {
    let subtotal = 0;
    document.querySelectorAll('.quote-item').forEach(item => {
        const qty = parseFloat(item.querySelector('.item-qty').value) || 0;
        const price = parseFloat(item.querySelector('.item-price').value) || 0;
        const total = qty * price;
        item.querySelector('.item-total').value = total.toFixed(2);
        subtotal += total;
    });

    let discounts = 0;
    document.querySelectorAll('.quote-discount').forEach(d => {
        const method = d.querySelector('.discount-method').value;
        const value = parseFloat(d.querySelector('.discount-value').value) || 0;
        if (method === 'percentage') {
            discounts += subtotal * (value / 100);
        } else {
            discounts += value;
        }
    });

    const grand = Math.max(0, subtotal - discounts);
    const taxRate = parseFloat(document.getElementById('tax_rate')?.value || 0) / 100;
    const tax = grand * taxRate;

    document.getElementById('subtotal').textContent = subtotal.toFixed(2) + (' ' + @js(__('ر.س')));
    document.getElementById('discountsTotal').textContent = discounts.toFixed(2) + (' ' + @js(__('ر.س')));
    document.getElementById('taxTotal').textContent = tax.toFixed(2) + (' ' + @js(__('ر.س')));
    document.getElementById('grandTotal').textContent = (grand + tax).toFixed(2) + (' ' + @js(__('ر.س')));
}

function removeTerm(btn) { btn.closest('.quote-term').remove(); }
function removeDiscount(btn) { btn.closest('.quote-discount').remove(); recalc(); }

document.addEventListener('DOMContentLoaded', () => {
    attachListeners();
    recalc();
});
</script>
@endpush
