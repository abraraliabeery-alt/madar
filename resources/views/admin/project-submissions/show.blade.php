@extends('admin.layouts.app')

@section('panel_title', 'مراجعة مشروع')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0 fw-bold">مشروع #{{ $submission->id }}: {{ $submission->title }}</h5>
        <a href="{{ route('admin.project-submissions.index') }}" class="btn btn-sm btn-outline-secondary">رجوع للقائمة</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header bg-white fw-bold">ما أرسله المالك</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">نوع المشروع</dt><dd class="col-sm-8">{{ $submission->project_type_label ?: '—' }}</dd>
                        <dt class="col-sm-4">المدينة</dt><dd class="col-sm-8">{{ $submission->city ?: '—' }}</dd>
                        <dt class="col-sm-4">الميزانية التقريبية</dt><dd class="col-sm-8">{{ $submission->budget ? number_format((float) $submission->budget) . ' ر.س' : '—' }}</dd>
                        <dt class="col-sm-4">موعد البدء</dt><dd class="col-sm-8">{{ $submission->due_date?->format('Y-m-d') ?: '—' }}</dd>
                        <dt class="col-sm-4">الوصف</dt><dd class="col-sm-8" style="white-space:pre-line">{{ $submission->description }}</dd>
                    </dl>
                </div>
            </div>

            @if($submission->executionRequest)
                <div class="card shadow-sm border-0 border-start border-success border-4 mb-3">
                    <div class="card-body">
                        <div class="fw-bold mb-1"><i class="fas fa-check-circle text-success"></i> منشور في سوق المنافسات</div>
                        <div class="text-muted small mb-2">طلب التنفيذ #{{ $submission->executionRequest->id }}، الحالة: {{ $submission->executionRequest->status }}، العروض المستلمة: {{ $submission->executionRequest->bids->count() }}</div>
                        <a href="{{ route('public.execution.show', $submission->executionRequest) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">عرضه في السوق</a>
                        <small class="d-block text-muted mt-2">تدير العروض وترسي على أحدها من لوحة المنشأة التي نشر باسمها، في صفحة "طلبات التنفيذ".</small>
                    </div>
                </div>
            @else
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header bg-white fw-bold">نشر في سوق المنافسات</div>
                    <div class="card-body">
                        <p class="small text-muted">راجع النص قبل النشر. يظهر للمقاولين العنوان والوصف والنوع والميزانية والموعد فقط، ولا يظهر اسم المالك ولا رقمه.</p>
                        <form method="POST" action="{{ route('admin.project-submissions.publish', $submission) }}">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label">ينشر باسم المنشأة</label>
                                <select name="facility_id" class="form-select" required>
                                    <option value="">اختر منشأتك (الوسيط)</option>
                                    @foreach($facilities as $facility)
                                        <option value="{{ $facility->id }}" @selected((int) old('facility_id', $brokerFacilityId) === $facility->id)>{{ $facility->name }}</option>
                                    @endforeach
                                </select>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="remember_facility" value="1" id="remember_facility" checked>
                                    <label class="form-check-label small" for="remember_facility">اجعلها المنشأة الافتراضية للنشر</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">العنوان</label>
                                <input type="text" name="title" class="form-control" required maxlength="200" value="{{ old('title', $submission->title) }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">الوصف</label>
                                <textarea name="description" rows="6" class="form-control" required maxlength="5000">{{ old('description', $submission->description) }}</textarea>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label">النوع</label>
                                    <select name="project_type" class="form-select">
                                        <option value="">—</option>
                                        @foreach($projectTypes as $value => $label)
                                            <option value="{{ $value }}" @selected(old('project_type', $submission->project_type) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">الميزانية (ر.س)</label>
                                    <input type="number" name="budget" min="0" class="form-control" value="{{ old('budget', $submission->budget) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">آخر موعد</label>
                                    <input type="date" name="due_date" class="form-control" value="{{ old('due_date', $submission->due_date?->format('Y-m-d')) }}">
                                </div>
                            </div>
                            <button class="btn btn-success" onclick="return confirm('نشر المشروع في سوق المنافسات؟ سيراه كل الزوار.')">
                                <i class="fas fa-bullhorn"></i> نشر في السوق
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header bg-white fw-bold">المالك (خاص، لا ينشر)</div>
                <div class="card-body">
                    <div class="fw-semibold">{{ $submission->name }}</div>
                    <div dir="ltr" class="text-end">{{ $submission->phone }}</div>
                    @if($submission->email)<div>{{ $submission->email }}</div>@endif
                    <div class="mt-2 d-flex gap-2">
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $submission->phone) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-phone"></i> اتصال</a>
                        @php($waNumber = preg_replace('/^0/', '966', preg_replace('/[^0-9]/', '', $submission->phone)))
                        <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="fab fa-whatsapp"></i> واتساب</a>
                    </div>
                    <small class="text-muted d-block mt-2">أرسل في {{ $submission->created_at?->format('Y-m-d H:i') }}</small>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold">الحالة والملاحظات</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.project-submissions.update', $submission) }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <select name="status" class="form-select" @disabled($submission->status === 'published')>
                                @foreach($statuses as $key => $label)
                                    @continue($key === 'published' && $submission->status !== 'published')
                                    <option value="{{ $key }}" @selected($submission->status === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @if($submission->status === 'published')
                                <input type="hidden" name="status" value="published">
                            @endif
                        </div>
                        <div class="mb-3">
                            <textarea name="admin_notes" rows="4" class="form-control" placeholder="ملاحظات داخلية: ما اتفقت عليه مع المالك، العمولة...">{{ old('admin_notes', $submission->admin_notes) }}</textarea>
                        </div>
                        <button class="btn btn-primary btn-sm">حفظ</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
