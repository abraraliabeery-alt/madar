{{-- ملخص صاحب شركة المقاولات: أهم الأرقام وما يحتاج متابعة، بنقرة وحدة لكل إجراء يومي --}}
@php
    $o = $stats['owner'] ?? [];
    $locale = app()->getLocale();
    $money = fn ($v) => number_format((float) $v, 0);
    $kpis = [
        ['icon' => 'fa-helmet-safety', 'alert' => false, 'value' => $o['projects_count'] ?? 0, 'label' => __('مشاريع قائمة'), 'url' => route('facility.projects.index')],
        ['icon' => 'fa-hand-holding-dollar', 'alert' => ($o['overdue_amount'] ?? 0) > 0, 'value' => $money($o['receivables'] ?? 0), 'unit' => __('ر.س'), 'label' => __('مستحقات للتحصيل'), 'sub' => ($o['overdue_amount'] ?? 0) > 0 ? __('منها متأخر') . ' ' . $money($o['overdue_amount']) : null, 'url' => route('facility.invoices.index')],
        ['icon' => 'fa-file-signature', 'alert' => false, 'value' => $o['open_quotes'] ?? 0, 'label' => __('عروض أسعار مفتوحة'), 'url' => route('facility.quotes.index')],
        ['icon' => 'fa-cart-shopping', 'alert' => false, 'value' => $o['open_pos'] ?? 0, 'label' => __('أوامر شراء جارية'), 'sub' => ($o['open_pos_total'] ?? 0) > 0 ? $money($o['open_pos_total']) . ' ' . __('ر.س') : null, 'url' => route('facility.procurement.index')],
    ];
    $followUps = collect();
    $docNames = ['id' => __('الإقامة'), 'work_permit' => __('رخصة العمل'), 'passport' => __('الجواز')];
    foreach (($o['expiring_docs'] ?? collect())->take(4) as $d) {
        $followUps->push(['icon' => 'fa-passport', 'alert' => true, 'text' => ($docNames[$d['key']] ?? '') . ' ' . $d['employee']->name . ' — ' . ($d['days'] == 0 ? __('تنتهي اليوم') : ($d['days'] < 0 ? __('منتهية منذ') . ' ' . abs($d['days']) . ' ' . __('يوم') : __('تنتهي بعد') . ' ' . $d['days'] . ' ' . __('يوم'))), 'url' => route('facility.hr.employees.show', $d['employee'])]);
    }
    foreach ($o['expiring_guarantees'] ?? [] as $g) {
        $gd = (int) today()->diffInDays($g->expiry_date, false);
        $followUps->push(['icon' => 'fa-shield-halved', 'alert' => true, 'text' => (\App\Models\BankGuarantee::typeLabels()[$g->type] ?? '') . ' — ' . $g->tr('bank_name') . ' — ' . $money($g->amount) . ' ' . __('ر.س') . ' · ' . ($gd < 0 ? __('منتهي منذ') . ' ' . abs($gd) . ' ' . __('يوم') : __('ينتهي بعد') . ' ' . $gd . ' ' . __('يوم')), 'url' => route('facility.guarantees.index', ['status' => 'expiring'])]);
    }
    foreach ($o['overdue_invoices'] ?? [] as $inv) {
        $followUps->push(['icon' => 'fa-file-invoice-dollar', 'alert' => true, 'text' => __('فاتورة متأخرة') . ' ' . $inv->invoice_number . ' — ' . $money($inv->remaining_amount) . ' ' . __('ر.س'), 'url' => route('facility.invoices.show', $inv->id)]);
    }
    if (($o['draft_invoices'] ?? 0) > 0) {
        $followUps->push(['icon' => 'fa-file-circle-exclamation', 'alert' => false, 'text' => ($o['draft_invoices']) . ' ' . __('فواتير مسودة لم ترسل للعميل') . ' — ' . $money($o['draft_invoices_total'] ?? 0) . ' ' . __('ر.س'), 'url' => route('facility.invoices.index', ['status' => 'draft'])]);
    }
    foreach ($o['late_projects'] ?? [] as $lp) {
        $lpt = $lp['project']->translations->firstWhere('locale', $locale) ?? $lp['project']->translations->first();
        $followUps->push(['icon' => 'fa-bars-progress', 'alert' => true, 'text' => __('مشروع متأخر عن الخطة') . ': ' . ($lpt->title ?? ('#' . $lp['id'])) . ' — ' . $lp['late'] . ' ' . __('مرحلة متأخرة'), 'url' => route('facility.projects.commercial', [$lp['id'], 'tab' => 'schedule'])]);
    }
    foreach ($o['approval_projects'] ?? [] as $project) {
        $translation = $project->translations->firstWhere('locale', $locale) ?? $project->translations->first();
        $title = $translation->title ?? ('#' . $project->id);
        if ($project->certificate_count > 0) {
            $followUps->push(['icon' => 'fa-file-circle-check', 'alert' => false, 'text' => $title . ' — ' . __('مستخلصات بانتظار الاعتماد') . ' (' . $project->certificate_count . ')', 'url' => route('facility.projects.commercial', [$project->id, 'tab' => 'certificates'])]);
        }
        if ($project->variation_count > 0) {
            $followUps->push(['icon' => 'fa-code-compare', 'alert' => false, 'text' => $title . ' — ' . __('أوامر تغيير بانتظار الاعتماد') . ' (' . $project->variation_count . ')', 'url' => route('facility.projects.commercial', [$project->id, 'tab' => 'variations'])]);
        }
    }
    if ((int) ($o['amount_approvals']->c ?? 0) > 0) {
        $followUps->push(['icon' => 'fa-scale-balanced', 'alert' => true, 'text' => __('طلبات فوق حدود الاعتماد بانتظار قرارك') . ' (' . $o['amount_approvals']->c . ') — ' . $money($o['amount_approvals']->s) . ' ' . __('ر.س'), 'url' => route('facility.approval-requests.index')]);
    }
    foreach ($o['pending_approvals'] ?? [] as $ap) {
        $followUps->push(['icon' => 'fa-stamp', 'alert' => false, 'text' => __('طلب موافقة') . ': ' . ($ap->notes ?: __('بدون تفاصيل')) . ($ap->requester?->name ? ' — ' . $ap->requester->name : ''), 'url' => route('facility.projects.show', $ap->approvable_id) . '#approvals']);
    }
    foreach ($o['overdue_tasks'] ?? [] as $task) {
        $who = $task->users->first()?->name;
        $late = $task->deadline ? $task->deadline->diffForHumans(null, true) : '';
        $followUps->push(['icon' => 'fa-clock', 'alert' => true, 'text' => __('مهمة متأخرة') . ': ' . ($task->getTranslatedName() ?: (\Illuminate\Support\Facades\Lang::has('enums.task_type.' . $task->type) ? __('enums.task_type.' . $task->type) : ('#' . $task->id))) . ($who ? ' — ' . $who : '') . ($late ? ' · ' . __('متأخرة') . ' ' . $late : ''), 'url' => route('facility.tasks.edit', $task->id)]);
    }
    foreach ($o['draft_quotes'] ?? [] as $q) {
        $followUps->push(['icon' => 'fa-paper-plane', 'alert' => false, 'text' => __('عرض سعر لم يرسل') . ': ' . ($q->title ?: $q->quote_number) . ($q->client_name ? ' — ' . $q->client_name : ''), 'url' => route('facility.quotes.show', $q->id)]);
    }
    foreach ($o['tenders_in_progress'] ?? [] as $t) {
        $followUps->push(['icon' => 'fa-file-contract', 'alert' => false, 'text' => __('منافسة لم يقدم عليها') . ': ' . $t->title, 'url' => route('facility.tenders.show', $t->id)]);
    }
    // Development sales, leads, notifications and suggestions from the rest of the page (holding companies)
    $followUps = $followUps->concat($extraFollow ?? []);
@endphp

<div class="owner-overview mb-4">
    <div class="d-flex flex-wrap gap-2 mb-3 owner-quick">
        <a href="{{ route('facility.projects.create') }}" class="btn tone-solid btn-sm"><i class="fas fa-plus me-1"></i>{{ __('مشروع جديد') }}</a>
        <a href="{{ route('facility.quotes.create') }}" class="btn tone-outline btn-sm"><i class="fas fa-file-signature me-1"></i>{{ __('عرض سعر جديد') }}</a>
        <a href="{{ route('facility.invoices.create') }}" class="btn tone-outline btn-sm"><i class="fas fa-file-invoice me-1"></i>{{ __('فاتورة جديدة') }}</a>
        <a href="{{ route('facility.procurement.create') }}" class="btn tone-outline btn-sm"><i class="fas fa-cart-plus me-1"></i>{{ __('أمر شراء') }}</a>
        <a href="{{ route('facility.tenders.index') }}" class="btn tone-outline btn-sm"><i class="fas fa-file-contract me-1"></i>{{ __('المناقصات') }}</a>
        <a href="{{ route('facility.tasks.create') }}" class="btn tone-outline btn-sm"><i class="fas fa-list-check me-1"></i>{{ __('مهمة جديدة') }}</a>
        @if($isRealEstate ?? false)
            <a href="{{ route('facility.products.create') }}" class="btn tone-outline btn-sm"><i class="fas fa-building me-1"></i>{{ __('إضافة عقار') }}</a>
            <a href="{{ route('facility.leads.create') }}" class="btn tone-outline btn-sm"><i class="fas fa-user-tag me-1"></i>{{ __('عميل محتمل') }}</a>
        @endif
    </div>
    @php
        $setup = collect($o['setup'] ?? []);
        $setupDone = $setup->where('done', true)->count();
    @endphp
    @if($setup->isNotEmpty() && $setupDone < $setup->count())
        <details class="card border-0 shadow-sm mb-3 owner-setup" id="ownerSetup" @if(!$setupDone) open @endif>
            <summary class="card-header bg-transparent">
                <span class="fw-bold"><i class="fas fa-flag-checkered tone-text me-1"></i>{{ __('ابدأ من هنا') }}
                    <span class="text-muted small fw-normal">— {{ $setupDone }} / {{ $setup->count() }} {{ __('خطوات') }}</span>
                </span>
            </summary>
            <div class="progress rounded-0 tone-track" style="height:4px">
                <div class="progress-bar tone-bar" style="width: {{ round($setupDone / $setup->count() * 100) }}%"></div>
            </div>
            <div class="list-group list-group-flush">
                @foreach($setup->sortBy('done') as $i => $step)
                    <a href="{{ $step['url'] }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 {{ $step['done'] ? 'opacity-50' : '' }}">
                        <span class="owner-step-num {{ $step['done'] ? 'tone-solid' : 'tone-soft' }}">
                            @if($step['done'])<i class="fas fa-check"></i>@else{{ $i + 1 }}@endif
                        </span>
                        <span class="min-w-0">
                            <span class="d-block fw-semibold {{ $step['done'] ? 'text-decoration-line-through' : '' }}">{{ $step['label'] }}</span>
                            <span class="d-block small text-muted">{{ $step['hint'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </details>
    @endif

    <div class="row g-3 mb-3">
        @foreach($kpis as $k)
            <div class="col-6 col-lg-3">
                <a href="{{ $k['url'] }}" class="card border-0 shadow-sm h-100 text-decoration-none owner-kpi">
                    <div class="card-body d-flex align-items-start gap-3">
                        <span class="owner-kpi-icon {{ $k['alert'] ? 'tone-alert' : 'tone-soft' }}"><i class="fas {{ $k['icon'] }}"></i></span>
                        <div class="min-w-0">
                            <div class="text-muted small">{{ $k['label'] }}</div>
                            <div class="fs-4 fw-bold text-body text-break">{{ $k['value'] }} @isset($k['unit'])<small class="fs-6 fw-normal text-muted">{{ $k['unit'] }}</small>@endisset</div>
                            @if(!empty($k['sub']))<div class="small {{ $k['alert'] ? 'tone-text fw-bold' : 'tone-muted' }}">@if($k['alert'])<i class="fas fa-triangle-exclamation me-1"></i>@endif{{ $k['sub'] }}</div>@endif
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    @php $cash = $o['cash'] ?? null; @endphp
    @if($cash)
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-transparent d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span class="fw-bold"><i class="fas fa-money-bill-transfer tone-text me-1"></i>{{ __('التدفق النقدي') }} — {{ $cash['month'] }}</span>
                <span class="badge rounded-pill {{ $cash['net'] < 0 ? 'tone-alert' : 'tone-soft' }}">
                    {{ __('الصافي المتوقع') }}: {{ $money($cash['net']) }} {{ __('ر.س') }}
                </span>
            </div>
            <div class="card-body">
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="small text-muted">{{ __('المحصل فعلا') }}</div>
                        <div class="fw-bold tone-text">{{ $money($cash['collected']) }}</div>
                    </div>
                    <div class="col-4">
                        <div class="small text-muted">{{ __('المتوقع تحصيله') }}</div>
                        <div class="fw-bold tone-fg">{{ $money($cash['expected_in']) }}</div>
                    </div>
                    <div class="col-4">
                        <div class="small text-muted">{{ __('مطلوب للموردين') }}</div>
                        <div class="fw-bold tone-muted">{{ $money($cash['expected_out']) }}</div>
                    </div>
                </div>
                @php $flowMax = max(1, $cash['collected'] + $cash['expected_in'], $cash['expected_out']); @endphp
                <div class="mt-3 small">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="text-muted" style="width:4.5rem">{{ __('الوارد') }}</span>
                        <div class="progress flex-grow-1 tone-track" style="height:8px">
                            <div class="progress-bar tone-bar" style="width: {{ round($cash['collected'] / $flowMax * 100) }}%"></div>
                            <div class="progress-bar tone-bar-soft" style="width: {{ round($cash['expected_in'] / $flowMax * 100) }}%"></div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted" style="width:4.5rem">{{ __('الصادر') }}</span>
                        <div class="progress flex-grow-1 tone-track" style="height:8px">
                            <div class="progress-bar tone-bar-muted" style="width: {{ round($cash['expected_out'] / $flowMax * 100) }}%"></div>
                        </div>
                    </div>
                </div>
                <div class="small text-muted mt-2">{{ __('المتوقع يشمل المتأخر من الأشهر السابقة، ولا تحسب المسودات.') }}</div>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent d-flex align-items-center justify-content-between">
                    <span class="fw-bold"><i class="fas fa-helmet-safety tone-text me-1"></i>{{ __('مشاريعك') }}</span>
                    <a href="{{ route('facility.projects.index') }}" class="small">{{ __('الكل') }}</a>
                </div>
                <div class="list-group list-group-flush">
                    @forelse($o['projects'] ?? [] as $p)
                        @php
                            $pt = $p->translations->firstWhere('locale', $locale) ?? $p->translations->first();
                            $stage = $p->lifecycleStage?->translations->firstWhere('locale', $locale)?->name
                                ?? $p->lifecycleStage?->translations->first()?->name;
                        @endphp
                        <a href="{{ route('facility.projects.show', $p) }}" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2">
                            <span class="text-truncate">{{ $pt->title ?? (__('مشروع #') . $p->id) }}</span>
                            <span class="badge rounded-pill {{ $stage ? 'tone-soft' : 'tone-outline' }}">{{ $stage ?: __('لم تبدأ') }}</span>
                        </a>
                    @empty
                        <div class="list-group-item text-center text-muted py-4">
                            {{ __('لا توجد مشاريع بعد') }}
                            <div class="mt-2"><a href="{{ route('facility.projects.create') }}" class="btn btn-sm btn-primary">{{ __('إنشاء مشروع') }}</a></div>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent fw-bold"><i class="fas fa-list-check tone-text me-1"></i>{{ __('يحتاج متابعتك') }}</div>
                <div class="list-group list-group-flush">
                    @forelse($followUps->sortByDesc('alert') as $f)
                        @if($loop->iteration === 7)
                            <details><summary class="list-group-item fw-semibold">{{ __('متابعات إضافية') }} ({{ $loop->count - 6 }})</summary>
                        @endif
                        <a href="{{ $f['url'] }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                            <i class="fas {{ $f['icon'] }} {{ $f['alert'] ? 'tone-text' : 'tone-muted' }}"></i>
                            <span class="small text-break {{ $f['alert'] ? 'fw-bold' : '' }}">{{ $f['text'] }}</span>
                        </a>
                        @if($loop->last && $loop->count > 6)</details>@endif
                    @empty
                        <div class="list-group-item text-center text-muted py-4"><i class="fas fa-circle-check tone-text me-1"></i>{{ __('كل شيء تحت السيطرة') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>


</div>

@once
@push('styles')
<style>
    .owner-kpi { transition: transform .15s, box-shadow .15s; }
    .owner-kpi:hover { transform: translateY(-2px); box-shadow: 0 .5rem 1rem rgba(var(--brand-brown-rgb), .14) !important; }
    .owner-kpi-icon { width: 44px; height: 44px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.15rem; flex-shrink: 0; }
    .owner-overview .min-w-0 { min-width: 0; }
    .owner-step-num { width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: .85rem; flex-shrink: 0; }
    @media (max-width: 575.98px) {
        .owner-kpi .card-body { flex-direction: column; gap: .5rem !important; padding: .85rem; }
        .owner-kpi .fs-4 { font-size: 1.15rem !important; }
        .owner-quick .btn { flex: 1 1 calc(50% - .5rem); }
    }
</style>
@endpush
@push('scripts')
<script>
    (function () {
        var box = document.getElementById('ownerSetup');
        if (!box) return;
        var key = 'ownerSetupHidden:{{ $facility?->id }}';
        try {
            const hidden = localStorage.getItem(key);
            if (hidden !== null) box.open = hidden === '0';
        } catch {}
        box.addEventListener('toggle', () => {
            try { localStorage.setItem(key, box.open ? '0' : '1'); } catch {}
        });
    })();
</script>
@endpush
@endonce
