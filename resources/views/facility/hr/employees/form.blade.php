@extends('facility.layouts.app')

@section('title', $employee->exists ? __('تعديل ملف الموظف') : __('موظف جديد'))

@section('content')
@php
    $existingTranslations = $employee->exists
        ? $employee->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name, 'job_title' => $t->job_title, 'notes' => $t->notes])->values()->all()
        : [];
    $v = fn ($field, $default = null) => old($field, $employee->{$field} instanceof \Carbon\Carbon ? $employee->{$field}->format('Y-m-d') : ($employee->{$field} ?? $default));
    $nationalities = ['SA' => __('السعودية'), 'EG' => __('مصر'), 'IN' => __('الهند'), 'PK' => __('باكستان'), 'BD' => __('بنغلاديش'), 'NP' => __('نيبال'), 'PH' => __('الفلبين'), 'YE' => __('اليمن'), 'SD' => __('السودان'), 'SY' => __('سوريا'), 'JO' => __('الأردن'), 'LK' => __('سريلانكا')];
@endphp
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $employee->exists ? __('تعديل ملف الموظف') : __('موظف جديد') }}</h1>
            <p class="text-sm">{{ __('البيانات التي عليها تنبيهات: انتهاء الإقامة ورخصة العمل والجواز') }}</p>
        </div>
    </div>

    @include('facility.hr._nav')

    @if($errors->any())
        <div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $employee->exists ? route('facility.hr.employees.update', $employee) : route('facility.hr.employees.store') }}" class="space-y-6">
        @csrf
        @if($employee->exists) @method('PUT') @endif

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-lg font-semibold mb-4"><i class="fas fa-user ml-1 tone-text"></i>{{ __('البيانات الأساسية') }}</h2>
            @include('components.translations-repeater', [
                'locales' => config('locales.available', []),
                'namePrefix' => 'translations',
                'fields' => [
                    ['type' => 'input', 'key' => 'name', 'label' => __('اسم الموظف'), 'requiredFirst' => true],
                    ['type' => 'input', 'key' => 'job_title', 'label' => __('المسمى الوظيفي'), 'placeholder' => __('مثال: نجار مسلح، مهندس موقع، كهربائي')],
                    ['type' => 'textarea', 'key' => 'notes', 'label' => __('ملاحظات'), 'rows' => 2],
                ],
                'items' => $existingTranslations,
                'addLabel' => __('إضافة ترجمة'),
                'removeLabel' => __('حذف'),
                'minItems' => 1,
                'maxItems' => count(config('locales.available', [])) ?: null,
            ])
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                <div><label>{{ __('الرقم الوظيفي') }}</label><input type="text" name="employee_number" value="{{ $v('employee_number') }}" class="w-full"></div>
                <div><label>{{ __('الجوال') }}</label><input type="text" name="phone" value="{{ $v('phone') }}" class="w-full" placeholder="05xxxxxxxx"></div>
                <div>
                    <label>{{ __('الجنسية') }}</label>
                    <select name="nationality" class="w-full">
                        <option value="">—</option>
                        @foreach($nationalities as $code => $label)
                            <option value="{{ $code }}" @selected($v('nationality') === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>{{ __('المشروع / الموقع الحالي') }}</label>
                    <select name="product_id" class="w-full">
                        <option value="">{{ __('بدون مشروع') }}</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" @selected((string) $v('product_id', request('product_id')) === (string) $p->id)>{{ ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? (__('مشروع #') . $p->id) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>{{ __('حسابه في النظام (اختياري)') }}</label>
                    <select name="user_id" class="w-full">
                        <option value="">{{ __('بدون حساب دخول') }}</option>
                        @foreach($teamUsers ?? [] as $tu)
                            <option value="{{ $tu->id }}" @selected((string) $v('user_id') === (string) $tu->id)>{{ $tu->name }}@if($tu->phone_number) — {{ $tu->phone_number }}@endif</option>
                        @endforeach
                    </select>
                    <p class="text-xs tone-muted mt-1">{{ __('اربطه بحسابه ليظهر مشروعه في "مساحتي" عند دخوله.') }}</p>
                </div>
                <div>
                    <label>{{ __('الحالة') }}</label>
                    <select name="status" class="w-full">
                        <option value="active" @selected($v('status', 'active') === 'active')>{{ __('على رأس العمل') }}</option>
                        <option value="on_leave" @selected($v('status') === 'on_leave')>{{ __('في إجازة') }}</option>
                        <option value="terminated" @selected($v('status') === 'terminated')>{{ __('منتهي الخدمة') }}</option>
                    </select>
                </div>
                <div><label>{{ __('تاريخ انتهاء الخدمة') }}</label><input type="date" name="termination_date" value="{{ $v('termination_date') }}" class="w-full"></div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-lg font-semibold mb-4"><i class="fas fa-passport ml-1 tone-text"></i>{{ __('الوثائق') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label>{{ __('نوع الهوية') }}</label>
                    <select name="id_type" class="w-full">
                        <option value="iqama" @selected($v('id_type', 'iqama') === 'iqama')>{{ __('إقامة') }}</option>
                        <option value="national_id" @selected($v('id_type') === 'national_id')>{{ __('هوية وطنية') }}</option>
                    </select>
                </div>
                <div><label>{{ __('رقم الإقامة/الهوية') }}</label><input type="text" name="id_number" value="{{ $v('id_number') }}" class="w-full"></div>
                <div><label>{{ __('تاريخ انتهاء الإقامة/الهوية') }}</label><input type="date" name="id_expiry" value="{{ $v('id_expiry') }}" class="w-full"></div>
                <div><label>{{ __('رقم رخصة العمل') }}</label><input type="text" name="work_permit_number" value="{{ $v('work_permit_number') }}" class="w-full"></div>
                <div><label>{{ __('تاريخ انتهاء رخصة العمل') }}</label><input type="date" name="work_permit_expiry" value="{{ $v('work_permit_expiry') }}" class="w-full"></div>
                <div></div>
                <div><label>{{ __('رقم الجواز') }}</label><input type="text" name="passport_number" value="{{ $v('passport_number') }}" class="w-full"></div>
                <div><label>{{ __('تاريخ انتهاء الجواز') }}</label><input type="date" name="passport_expiry" value="{{ $v('passport_expiry') }}" class="w-full"></div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-lg font-semibold mb-4"><i class="fas fa-file-contract ml-1 tone-text"></i>{{ __('العقد والراتب') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div><label>{{ __('تاريخ المباشرة') }}</label><input type="date" name="hire_date" value="{{ $v('hire_date') }}" class="w-full"></div>
                <div><label>{{ __('تاريخ أول تسجيل في التأمينات') }}</label><input type="date" name="gosi_registration_date" value="{{ $v('gosi_registration_date') }}" class="w-full"><p class="text-xs text-gray-500 mt-1">{{ __('للسعوديين: من سجل أول مرة من 3 يوليو 2024 يخضع لنظام التأمينات الجديد. إن ترك فارغا يعتمد تاريخ المباشرة.') }}</p></div>
                <div>
                    <label>{{ __('نظام التأمينات') }}</label>
                    <select name="gosi_law" class="w-full">
                        <option value="" @selected(!$v('gosi_law'))>{{ __('تلقائي حسب تاريخ التسجيل') }}</option>
                        <option value="legacy" @selected($v('gosi_law') === 'legacy')>{{ __('النظام السابق (9%)') }}</option>
                        <option value="new" @selected($v('gosi_law') === 'new')>{{ __('النظام الجديد (تدرج حتى 11%)') }}</option>
                    </select>
                </div>
                <div>
                    <label>{{ __('نوع العقد') }}</label>
                    <select name="contract_type" class="w-full">
                        <option value="limited" @selected($v('contract_type', 'limited') === 'limited')>{{ __('محدد المدة') }}</option>
                        <option value="unlimited" @selected($v('contract_type') === 'unlimited')>{{ __('غير محدد المدة') }}</option>
                    </select>
                </div>
                <div><label>{{ __('تاريخ انتهاء العقد') }}</label><input type="date" name="contract_end_date" value="{{ $v('contract_end_date') }}" class="w-full"></div>
                <div><label>{{ __('الراتب الأساسي') }} *</label><input type="number" step="0.01" min="0" name="basic_salary" value="{{ $v('basic_salary', 0) }}" class="w-full" required></div>
                <div><label>{{ __('بدل السكن') }}</label><input type="number" step="0.01" min="0" name="housing_allowance" value="{{ $v('housing_allowance', 0) }}" class="w-full"></div>
                <div><label>{{ __('بدل النقل') }}</label><input type="number" step="0.01" min="0" name="transport_allowance" value="{{ $v('transport_allowance', 0) }}" class="w-full"></div>
                <div><label>{{ __('بدلات أخرى') }}</label><input type="number" step="0.01" min="0" name="other_allowance" value="{{ $v('other_allowance', 0) }}" class="w-full"></div>
                <div><label>{{ __('البنك') }}</label><input type="text" name="bank_name" value="{{ $v('bank_name') }}" class="w-full" placeholder="{{ __('مثال: الراجحي') }}"></div>
                <div><label>{{ __('رقم الآيبان') }}</label><input type="text" name="iban" value="{{ $v('iban') }}" class="w-full" placeholder="SA0000000000000000000000" dir="ltr"></div>
            </div>
        </div>

        <x-custom-fields entity="employee" :model="$employee" />

        <div class="flex gap-3">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>{{ __('حفظ') }}</button>
            <a href="{{ $employee->exists ? route('facility.hr.employees.show', $employee) : route('facility.hr.employees.index') }}" class="btn btn-outline-secondary">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
@endsection
