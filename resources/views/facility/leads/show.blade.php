@extends('facility.layouts.app')

@section('title', $lead->name)

@section('content')
@php
    $leadCat = auth()->user()?->mainFacility()?->facilityCategory;
    $leadRealEstate = $leadCat?->isRealEstate() ?? true;
    $leadContracting = $leadCat?->isContracting() ?? false;
    // A developer sells units through the development sale (transaction tax, escrow), not a generic contract
    $leadDevProjects = \App\Models\ReProject::where('facility_id', $lead->facility_id);
    $leadDev = \App\Support\DevelopmentUnits::projectFor($lead->product_id) ?? ((clone $leadDevProjects)->count() === 1 ? (clone $leadDevProjects)->first() : null);
    $leadContractUrl = $leadDev
        ? route('facility.accounting.real-estate.show', [$leadDev, 'lead_id' => $lead->id] + ($lead->product_id ? ['unit' => $lead->product_id] : [])) . '#sale'
        : ((clone $leadDevProjects)->exists() ? route('facility.accounting.real-estate.index') : route('facility.contracts.create', ['lead_id' => $lead->id]));
    $leadContractLabel = (clone $leadDevProjects)->exists() ? __('بيع وحدة') : __('إنشاء عقد');
@endphp
<div class="container-fluid" style="max-width: 1000px;">
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ $lead->name }}</h1>
            <a href="{{ route('facility.leads.index') }}" class="text-muted small">{{ __('← العودة للعملاء المحتملين') }}</a>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($leadContracting)
                @if($lead->quote)
                    <a href="{{ route('facility.quotes.show', $lead->quote) }}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file-invoice me-1"></i> {{ __('عرض السعر') }} {{ $lead->quote->quote_number }}</a>
                @elseif(\App\Support\FacilityAccess::can(auth()->user(), 'quotes.edit'))
                    <form method="POST" action="{{ route('facility.leads.convert-quote', $lead) }}">@csrf
                        <button class="btn btn-sm btn-outline-success"><i class="fas fa-file-invoice me-1"></i> {{ __('تحويل إلى عرض سعر') }}</button>
                    </form>
                @endif
                @if($lead->tender)
                    <a href="{{ route('facility.tenders.show', $lead->tender) }}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file-contract me-1"></i> {{ __('المناقصة') }}</a>
                @elseif(\App\Support\FacilityAccess::can(auth()->user(), 'tenders.edit'))
                    <a href="{{ route('facility.tenders.create', ['lead_id' => $lead->id]) }}" class="btn btn-sm btn-outline-warning"><i class="fas fa-file-contract me-1"></i> {{ __('تحويل إلى مناقصة') }}</a>
                @endif
            @endif
            @if($leadRealEstate)
            <a href="{{ route('facility.bookings.create', ['lead_id' => $lead->id]) }}" class="btn btn-sm btn-outline-info">
                <i class="fas fa-calendar-check me-1"></i> {{ __('إنشاء معاينة') }}
            </a>
            <a href="{{ $leadContractUrl }}" class="btn btn-sm btn-outline-success">
                <i class="fas fa-file-signature me-1"></i> {{ $leadContractLabel }}
            </a>
            @endif
            <a href="{{ route('facility.leads.edit', $lead) }}" class="btn btn-sm btn-outline-primary">
                <i class="fas fa-edit me-1"></i> {{ __('تعديل') }}
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <form method="POST" action="{{ route('facility.leads.update-stage', $lead) }}" class="d-flex gap-2 mb-3 flex-wrap">
                        @csrf
                        @method('PATCH')
                        <select name="stage" class="form-select form-select-sm" style="flex:1 1 120px" data-lost-toggle="#stageLostReason">
                            @foreach(\App\Models\Lead::STAGES as $key => $label)
                                <option value="{{ $key }}" @selected(old('stage', $lead->stage) === $key)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <select name="lost_reason" id="stageLostReason" class="form-select form-select-sm @error('lost_reason') is-invalid @enderror" style="flex:1 1 120px" aria-label="{{ __('سبب الخسارة') }}">
                            <option value="">{{ __('سبب الخسارة') }}</option>
                            @foreach(\App\Models\Lead::LOST_REASONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('lost_reason', $lead->lost_reason) === $key)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-sm btn-primary text-nowrap">{{ __('تحديث المرحلة') }}</button>
                        @error('lost_reason')<div class="text-danger small w-100">{{ $message }}</div>@enderror
                    </form>

                    <table class="table table-sm mb-0">
                        <tbody>
                            @if($lead->stage === 'lost' && $lead->lost_reason)
                            <tr><td class="text-muted">{{ __('سبب الخسارة') }}</td><td class="text-end text-danger">{{ $lead->lostReasonLabel() }}</td></tr>
                            @endif
                            <tr><td class="text-muted">{{ __('الجوال') }}</td><td dir="ltr" class="text-end">{{ $lead->phone ?? '—' }}</td></tr>
                            <tr><td class="text-muted">{{ __('البريد') }}</td><td dir="ltr" class="text-end">{{ $lead->email ?? '—' }}</td></tr>
                            <tr><td class="text-muted">{{ __('المصدر') }}</td><td class="text-end">{{ isset(\App\Models\Lead::SOURCES[$lead->source]) ? __(\App\Models\Lead::SOURCES[$lead->source]) : '—' }}</td></tr>
                            <tr><td class="text-muted">{{ __('الاهتمام') }}</td><td class="text-end">{{ $lead->interest_type === 'buy' ? __('شراء') : ($lead->interest_type === 'rent' ? __('إيجار') : '—') }}</td></tr>
                            @if($lead->project_type || $lead->location)
                            <tr><td class="text-muted">{{ __('نوع المشروع / الأعمال') }}</td><td class="text-end">{{ $lead->project_type ?: '—' }}</td></tr>
                            <tr><td class="text-muted">{{ __('موقع المشروع') }}</td><td class="text-end">{{ $lead->location ?: '—' }}</td></tr>
                            @endif
                            <tr><td class="text-muted">{{ __('الميزانية') }}</td><td class="text-end">{{ $lead->budget ? number_format($lead->budget, 2) : '—' }}</td></tr>
                            <tr><td class="text-muted">{{ __('العقار') }}</td><td class="text-end">
                                @if($lead->product)
                                    <a href="{{ route('facility.products.show', $lead->product) }}">{{ $lead->product->getTranslatedTitle() ?? '#'.$lead->product->id }}</a>
                                @else — @endif
                            </td></tr>
                            <tr><td class="text-muted">{{ __('المسؤول') }}</td><td class="text-end">{{ $lead->assignedTo->name ?? '—' }}</td></tr>
                            <tr><td class="text-muted">{{ __('أضيف') }}</td><td class="text-end">{{ $lead->created_at->format('Y-m-d') }}</td></tr>
                        </tbody>
                    </table>
                    <div class="mt-3"><x-custom-fields-view :model="$lead" /></div>
                </div>
            </div>

            @if($lead->stage === 'won' && $leadRealEstate)
                <div class="card shadow-sm border-success">
                    <div class="card-body text-center">
                        <div class="text-success fw-semibold mb-2"><i class="fas fa-trophy me-1"></i> {{ __('عميل مغلق بنجاح') }}</div>
                        <a href="{{ $leadContractUrl }}" class="btn btn-sm btn-success">{{ $leadContractLabel }}</a>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-light fw-semibold">{{ __('تسجيل نشاط / متابعة') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('facility.leads.activities.store', $lead) }}">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-4">
                                <select name="type" class="form-select form-select-sm">
                                    @foreach(\App\Models\LeadActivity::TYPES as $key => $label)
                                        <option value="{{ $key }}">{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <input type="datetime-local" name="follow_up_at" class="form-control form-control-sm" title="{{ __('موعد المتابعة القادم (اختياري)') }}">
                            </div>
                            <div class="col-12">
                                <textarea name="body" class="form-control form-control-sm" rows="2" placeholder="{{ __('ماذا حدث؟ ماذا قال العميل؟') }}"></textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i> {{ __('تسجيل') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-light fw-semibold">{{ __('سجل النشاطات') }}</div>
                <div class="card-body">
                    @forelse($lead->activities as $activity)
                        <div class="d-flex gap-2 mb-3 pb-3 border-bottom">
                            <div class="flex-shrink-0">
                                <span class="badge bg-{{ $activity->type === 'call' ? 'info' : ($activity->type === 'meeting' ? 'primary' : ($activity->type === 'follow_up' ? 'warning text-dark' : 'secondary')) }}">
                                    {{ $activity->typeLabel() }}
                                </span>
                            </div>
                            <div class="flex-grow-1">
                                <div class="small">{{ $activity->body }}</div>
                                <div class="text-muted" style="font-size:.7rem">
                                    {{ $activity->user->name ?? __('النظام') }} — {{ $activity->created_at->diffForHumans() }}
                                    @if($activity->follow_up_at)
                                        <span class="badge {{ $activity->completed_at ? 'bg-success' : ($activity->follow_up_at->isPast() ? 'bg-danger' : 'bg-light text-dark border') }} ms-1">
                                            {{ $activity->completed_at ? __('تمت المتابعة') : __('متابعة:') }} {{ $activity->follow_up_at->format('Y-m-d H:i') }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            @if($activity->follow_up_at && !$activity->completed_at)
                                <form method="POST" action="{{ route('facility.leads.activities.complete', [$lead, $activity]) }}" class="flex-shrink-0">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-sm btn-outline-success text-nowrap"><i class="fas fa-check me-1"></i> {{ __('تمت') }}</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="text-muted text-center py-3">{{ __('لا نشاطات بعد — سجل أول تواصل') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@include('facility.leads._lost-reason-toggle')
@endsection
