{{-- بيانات المشتري — الفاتورة الضريبية (زاتكا) --}}
@php($inv = $invoice ?? null)
<div class="mb-6 border border-gray-200 rounded-lg p-4 bg-gray-50">
    <h4 class="text-sm font-semibold text-gray-800 mb-3">{{ __('بيانات المشتري (الفاتورة الضريبية)') }}</h4>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label for="invoice_kind" class="block text-sm font-medium text-gray-700 mb-2">{{ __('نوع الفاتورة الضريبية') }}</label>
            <select name="invoice_kind" id="invoice_kind" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                <option value="simplified" @selected(old('invoice_kind', $inv->invoice_kind ?? 'simplified') === 'simplified')>{{ __('فاتورة ضريبية مبسطة (أفراد)') }}</option>
                <option value="standard" @selected(old('invoice_kind', $inv->invoice_kind ?? 'simplified') === 'standard')>{{ __('فاتورة ضريبية (منشآت وجهات حكومية)') }}</option>
            </select>
            <p class="text-xs text-gray-500 mt-1">{{ __('إدخال الرقم الضريبي للمشتري يجعلها فاتورة ضريبية تلقائيا.') }}</p>
        </div>
        <div>
            <label for="buyer_name" class="block text-sm font-medium text-gray-700 mb-2">{{ __('اسم المشتري') }}</label>
            <input type="text" name="buyer_name" id="buyer_name" value="{{ old('buyer_name', $inv->buyer_name ?? '') }}" maxlength="255"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 @error('buyer_name') border-red-500 @enderror">
            @error('buyer_name')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="buyer_vat_number" class="block text-sm font-medium text-gray-700 mb-2">{{ __('الرقم الضريبي للمشتري') }}</label>
            <input type="text" name="buyer_vat_number" id="buyer_vat_number" value="{{ old('buyer_vat_number', $inv->buyer_vat_number ?? '') }}"
                   inputmode="numeric" maxlength="15" pattern="3[0-9]{13}3" placeholder="3XXXXXXXXXXXXX3" dir="ltr"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 @error('buyer_vat_number') border-red-500 @enderror">
            @error('buyer_vat_number')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="buyer_cr_number" class="block text-sm font-medium text-gray-700 mb-2">{{ __('السجل التجاري للمشتري') }}</label>
            <input type="text" name="buyer_cr_number" id="buyer_cr_number" value="{{ old('buyer_cr_number', $inv->buyer_cr_number ?? '') }}" maxlength="20" dir="ltr"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 @error('buyer_cr_number') border-red-500 @enderror">
            @error('buyer_cr_number')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label for="buyer_address" class="block text-sm font-medium text-gray-700 mb-2">{{ __('عنوان المشتري') }}</label>
            <input type="text" name="buyer_address" id="buyer_address" value="{{ old('buyer_address', $inv->buyer_address ?? '') }}" maxlength="500"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 @error('buyer_address') border-red-500 @enderror">
            @error('buyer_address')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
    </div>
</div>
