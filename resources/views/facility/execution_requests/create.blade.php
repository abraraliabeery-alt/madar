@extends('facility.layouts.app')

@section('title', __('facility.execution_requests.create'))
@section('content')
<div class="container-fluid py-4">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ __('طلب تنفيذ جديد') }}</h1>
            <p class="text-muted mb-0">{{ __('أنشئ طلبا عاما لاستقبال عروض من منفذين (مقاولات، صيانة، تصميم، وغيرها) مع دعم كامل لتعدد اللغات.') }}</p>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('facility.execution-requests.store') }}" class="vstack gap-4">
                @csrf

                @include('components.translations-repeater', [
                    'locales' => $locales,
                    'namePrefix' => 'translations',
                    'fields' => [
                        [
                            'type' => 'input',
                            'key' => 'title',
                            'label' => __('العنوان'),
                            'required' => true,
                        ],
                        [
                            'type' => 'textarea',
                            'key' => 'description',
                            'label' => __('الوصف'),
                            'rows' => 4,
                        ],
                    ],
                    'addLabel' => __('إضافة ترجمة'),
                    'removeLabel' => __('حذف'),
                    'minItems' => 1,
                    'maxItems' => is_array($locales) ? count($locales) : null,
                ])

                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label">{{ __('النوع (اختياري)') }}</label>
                        <input type="text" name="type" value="{{ old('type') }}" class="form-control" placeholder="{{ __('مثال: مقاولات، صيانة، تصميم') }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">{{ __('الأولوية') }}</label>
                        <select name="priority" class="form-select">
                            @foreach(\App\Enums\ExecutionRequestPriority::cases() as $p)
                                <option value="{{ $p->value }}" {{ old('priority', 'medium') === $p->value ? 'selected' : '' }}>{{ $p->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">{{ __('تاريخ مستهدف (اختياري)') }}</label>
                        <input type="date" name="due_date" value="{{ old('due_date') }}" class="form-control">
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label">{{ __('الميزانية الدنيا (اختياري)') }}</label>
                        <input type="number" step="0.01" name="budget_min" value="{{ old('budget_min') }}" class="form-control">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">{{ __('الميزانية القصوى (اختياري)') }}</label>
                        <input type="number" step="0.01" name="budget_max" value="{{ old('budget_max') }}" class="form-control">
                    </div>
                </div>

                <div class="border rounded-3 p-3">
                    <div>
                        <div class="fw-bold">{{ __('متطلبات تقديم العروض (اعتماد-ستايل)') }}</div>
                        <div class="text-muted small">{{ __('تحدد ما يجب على المنفذ إكماله قبل الإرسال النهائي.') }}</div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-12 col-md-4">
                            <label class="form-label">{{ __('الحد الأدنى للمرفقات المطلوبة') }}</label>
                            <input type="number" min="0" max="10" name="bid_requirements[required_attachments_min]" value="{{ old('bid_requirements.required_attachments_min', 1) }}" class="form-control">
                            <div class="form-text">{{ __('0 = بدون مرفقات إلزامية.') }}</div>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">{{ __('الحقول الإلزامية للإرسال النهائي') }}</label>
                            @php
                                $rf = (array) old('bid_requirements.required_fields', ['price_total','message','technical_plan','declaration']);
                            @endphp
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <label class="d-flex align-items-center gap-2">
                                        <input type="checkbox" name="bid_requirements[required_fields][]" value="price_total" {{ in_array('price_total', $rf, true) ? 'checked' : '' }}>
                                        <span>{{ __('قيمة العرض الإجمالية') }}</span>
                                    </label>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="d-flex align-items-center gap-2">
                                        <input type="checkbox" name="bid_requirements[required_fields][]" value="message" {{ in_array('message', $rf, true) ? 'checked' : '' }}>
                                        <span>{{ __('ملخص/رسالة العرض') }}</span>
                                    </label>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="d-flex align-items-center gap-2">
                                        <input type="checkbox" name="bid_requirements[required_fields][]" value="technical_plan" {{ in_array('technical_plan', $rf, true) ? 'checked' : '' }}>
                                        <span>{{ __('العرض الفني') }}</span>
                                    </label>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="d-flex align-items-center gap-2">
                                        <input type="checkbox" name="bid_requirements[required_fields][]" value="declaration" {{ in_array('declaration', $rf, true) ? 'checked' : '' }}>
                                        <span>{{ __('الإقرار والتعهد') }}</span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-text">{{ __('إذا لم تحدد شيئا سيتم تطبيق الإعدادات الافتراضية.') }}</div>
                        </div>
                    </div>

                    @php
                        $ra = (array) old('bid_requirements.required_attachments', []);
                        if (empty($ra)) {
                            $ra = [
                                ['key' => 'technical', 'label' => __('مرفقات العرض الفني'), 'category' => 'technical', 'required' => true],
                                ['key' => 'financial', 'label' => __('مرفقات العرض المالي'), 'category' => 'financial', 'required' => false],
                            ];
                        }
                    @endphp

                    <hr class="my-3">

                    <div class="fw-bold mb-1">{{ __('أنواع المرفقات المطلوبة') }}</div>
                    <div class="text-muted small mb-2">{{ __('اكتب "مفتاح" نوع المرفق (مثال: technical) ليستخدمه النظام في تصنيف المرفقات والتحقق من الإلزامي.') }}</div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 22%">{{ __('المفتاح') }}</th>
                                    <th style="width: 38%">{{ __('الاسم الظاهر') }}</th>
                                    <th style="width: 20%">{{ __('التصنيف') }}</th>
                                    <th style="width: 20%">{{ __('إلزامي') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach(array_slice($ra, 0, 6) as $i => $row)
                                    <tr>
                                        <td>
                                            <input type="text" class="form-control form-control-sm" name="bid_requirements[required_attachments][{{ $i }}][key]" value="{{ $row['key'] ?? '' }}" placeholder="{{ __('رمز بالإنجليزي، مثال: technical') }}">
                                        </td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm" name="bid_requirements[required_attachments][{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" placeholder="{{ __('مرفقات العرض الفني') }}">
                                        </td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm" name="bid_requirements[required_attachments][{{ $i }}][category]" value="{{ $row['category'] ?? '' }}" placeholder="{{ __('رمز بالإنجليزي، مثال: technical') }}">
                                        </td>
                                        <td>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="bid_requirements[required_attachments][{{ $i }}][required]" value="1" {{ !empty($row['required']) ? 'checked' : '' }}>
                                                <label class="form-check-label small">{{ __('إلزامي') }}</label>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="form-text mt-2">{{ __('يمكنك ترك صفوف فارغة. سيتم تجاهل أي صف بدون "مفتاح".') }}</div>
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save ms-2"></i>
                        {{ __('حفظ الطلب') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection
