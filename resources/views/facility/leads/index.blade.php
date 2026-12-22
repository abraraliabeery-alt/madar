@extends('facility.layouts.app')

@section('title', __('العملاء المحتملون'))

@section('content')
<div class="container-fluid">
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h1 class="h4 fw-bold mb-0">{{ __('العملاء المحتملون') }}</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('facility.leads.report') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-chart-bar me-1"></i> {{ __('تقرير التحويل') }}
            </a>
            <a href="{{ route('facility.leads.create') }}" class="btn btn-sm btn-primary">
                <i class="fas fa-plus me-1"></i> {{ __('عميل محتمل جديد') }}
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-3">
                <div class="text-muted small">{{ __('الإجمالي') }}</div>
                <div class="h4 fw-bold mb-0">{{ $stats['total'] }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-3">
                <div class="text-muted small">{{ __('جدد') }}</div>
                <div class="h4 fw-bold mb-0 text-primary">{{ $stats['new'] }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-3">
                <div class="text-muted small">{{ __('مغلقون بنجاح') }}</div>
                <div class="h4 fw-bold mb-0 text-success">{{ $stats['won'] }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm text-center py-3 {{ $stats['due_followups'] ? 'border-danger' : '' }}">
                <div class="text-muted small">{{ __('متابعات مستحقة') }}</div>
                <div class="h4 fw-bold mb-0 {{ $stats['due_followups'] ? 'text-danger' : '' }}">{{ $stats['due_followups'] }}</div>
            </div>
        </div>
    </div>

    <form method="GET" class="d-flex gap-2 mb-4 flex-wrap">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('بحث بالاسم أو الجوال') }}" class="form-control form-control-sm" style="max-width:220px">
        <select name="assigned_to" class="form-select form-select-sm" style="max-width:180px">
            <option value="">{{ __('كل الموظفين') }}</option>
            @foreach($users as $u)
                <option value="{{ $u->id }}" @selected(request('assigned_to') == $u->id)>{{ $u->name }}</option>
            @endforeach
        </select>
        <x-custom-fields-filters :fields="$cfFields" />
        <button class="btn btn-sm btn-outline-secondary">{{ __('تصفية') }}</button>
        <a href="{{ route('facility.leads.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('تفريغ') }}</a>
    </form>

    <div class="row g-3">
        @foreach(\App\Models\Lead::STAGES as $stageKey => $stageLabel)
            @php $stageLeads = $byStage->get($stageKey, collect()); @endphp
            <div class="col-12 col-md-4 col-xl-2">
                <div class="card shadow-sm h-100">
                    <div class="card-header py-2 d-flex justify-content-between align-items-center
                        {{ $stageKey === 'won' ? 'bg-success-subtle' : ($stageKey === 'lost' ? 'bg-danger-subtle' : 'bg-light') }}">
                        <span class="fw-semibold small">{{ __($stageLabel) }}</span>
                        <span class="badge bg-secondary">{{ is_countable($stageLeads) ? count($stageLeads) : $stageLeads->total() }}</span>
                    </div>
                    <div class="px-2 pt-1 text-muted stage-value" style="font-size:.7rem" title="{{ __('مجموع ميزانيات العملاء في هذه المرحلة') }}">{{ number_format((float) $stageLeads->sum('budget')) }}</div>
                    <div class="card-body p-2 lead-column" data-stage="{{ $stageKey }}" style="min-height: 60px;">
                        @forelse($stageLeads as $lead)
                            @php $followUp = $lead->nextFollowUp->first()?->follow_up_at; @endphp
                            <a href="{{ route('facility.leads.show', $lead) }}" draggable="true" data-lead-id="{{ $lead->id }}" data-budget="{{ (float) $lead->budget }}"
                               class="d-block border rounded p-2 mb-2 text-decoration-none text-dark bg-white lead-card"
                               style="cursor: grab;">
                                <div class="fw-semibold small">{{ $lead->name }}</div>
                                @if($lead->phone)
                                    <div class="text-muted" style="font-size:.75rem" dir="ltr">{{ $lead->phone }}</div>
                                @endif
                                @if($lead->product)
                                    <div class="text-muted text-truncate" style="font-size:.75rem">
                                        <i class="fas fa-building"></i> {{ $lead->product->getTranslatedTitle() ?? '#'.$lead->product->id }}
                                    </div>
                                @endif
                                @foreach($cfColumns as $col)
                                    @if($v = $cfValues->get($lead->id)?->get($col->id)?->display())
                                        <div class="text-muted text-truncate" style="font-size:.75rem">{{ $col->getTranslatedName() }}: {{ $v }}</div>
                                    @endif
                                @endforeach
                                <div class="d-flex justify-content-between align-items-center mt-1">
                                    @if($lead->assignedTo)
                                        <span class="text-muted" style="font-size:.7rem"><i class="fas fa-user"></i> {{ $lead->assignedTo->name }}</span>
                                    @else
                                        <span></span>
                                    @endif
                                    @if($followUp && in_array($lead->stage, \App\Models\Lead::OPEN_STAGES, true))
                                        <span class="badge {{ $followUp <= now() ? 'bg-danger' : 'bg-warning text-dark' }}" style="font-size:.65rem" title="{{ $followUp <= now() ? __('متابعة متأخرة') : __('المتابعة القادمة') }}">
                                            {{ $followUp->format('m-d H:i') }}
                                        </span>
                                    @endif
                                </div>
                            </a>
                        @empty
                            <div class="text-muted text-center small py-2 empty-hint">—</div>
                        @endforelse
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if($leads instanceof \Illuminate\Pagination\LengthAwarePaginator && $leads->hasPages())
        <div class="mt-3">{{ $leads->links() }}</div>
    @endif
</div>

<dialog id="lostReasonDialog" class="border-0 rounded shadow p-3" style="min-width:280px">
    <form method="dialog">
        <label class="form-label fw-semibold" for="lostReasonSelect">{{ __('سبب الخسارة') }}</label>
        <select id="lostReasonSelect" class="form-select form-select-sm mb-3">
            @foreach(\App\Models\Lead::LOST_REASONS as $key => $label)
                <option value="{{ $key }}">{{ __($label) }}</option>
            @endforeach
        </select>
        <div class="d-flex gap-2 justify-content-end">
            <button value="cancel" class="btn btn-sm btn-outline-secondary">{{ __('إلغاء') }}</button>
            <button value="ok" class="btn btn-sm btn-danger">{{ __('نقل إلى مفقود') }}</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    const urlTemplate = @json(route('facility.leads.update-stage', ['lead' => 0]));
    const csrf = @json(csrf_token());
    let dragged = null;

    document.querySelectorAll('.lead-card').forEach(card => {
        card.addEventListener('dragstart', e => {
            dragged = card;
            card.style.opacity = '0.4';
            e.dataTransfer.effectAllowed = 'move';
        });
        card.addEventListener('dragend', () => { card.style.opacity = ''; });
    });

    document.querySelectorAll('.lead-column').forEach(col => {
        col.addEventListener('dragover', e => {
            e.preventDefault();
            col.classList.add('bg-light');
        });
        col.addEventListener('dragleave', () => col.classList.remove('bg-light'));
        col.addEventListener('drop', e => {
            e.preventDefault();
            col.classList.remove('bg-light');
            if (!dragged || dragged.closest('.lead-column') === col) return;

            const card = dragged;
            if (col.dataset.stage !== 'lost') return move(card, col, {});
            // A lost lead needs its reason first
            const dialog = document.getElementById('lostReasonDialog');
            dialog.returnValue = '';
            dialog.onclose = () => {
                if (dialog.returnValue === 'ok') move(card, col, {lost_reason: document.getElementById('lostReasonSelect').value});
            };
            dialog.showModal();
        });
    });

    function move(card, col, extra) {
        const leadId = card.dataset.leadId;
        const stage = col.dataset.stage;
        const url = urlTemplate.replace('/0/stage', '/' + leadId + '/stage');

        fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(Object.assign({_method: 'PATCH', stage: stage}, extra)),
        }).then(r => {
            if (!r.ok) throw new Error();
            col.querySelector('.empty-hint')?.remove();
            col.appendChild(card);
            const src = document.querySelectorAll('.lead-column');
            src.forEach(c => {
                const headerBadge = c.closest('.card').querySelector('.badge');
                const count = c.querySelectorAll('.lead-card').length;
                headerBadge.textContent = count;
                const value = [...c.querySelectorAll('.lead-card')].reduce((sum, el) => sum + (parseFloat(el.dataset.budget) || 0), 0);
                c.closest('.card').querySelector('.stage-value').textContent = Math.round(value).toLocaleString('en-US');
                if (!c.querySelector('.empty-hint') && count === 0) {
                    const hint = document.createElement('div');
                    hint.className = 'text-muted text-center small py-2 empty-hint';
                    hint.textContent = '—';
                    c.appendChild(hint);
                }
            });
        }).catch(() => alert(@js(__('تعذر تحديث المرحلة'))));
    }
})();
</script>
@endsection
