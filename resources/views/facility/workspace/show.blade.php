@extends('facility.layouts.app')

@section('title', __('مساحة المشروع') . ' — ' . $project->title)

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $name = fn ($id) => $facilityNames[$id] ?? ('#' . $id);
    $member = $isHost ? null : $access;
    $can = fn ($m) => $isHost || $member->allows($m);
    $tabs = array_filter([
        'overview' => __('نظرة عامة'),
        'members' => $isHost ? __('الشركاء') : null,
        'commercial' => ($isHost || $can('certificates')) ? __('العقود والمستخلصات') : null,
        'rfis' => $can('rfis') ? __('طلبات الاستيضاح') : null,
        'letters' => $can('correspondence') ? __('المراسلات') : null,
        'documents' => $can('documents') ? __('المستندات') : null,
        'schedule' => $can('schedule') ? __('الجدول الزمني') : null,
        'site' => ($can('daily') || $can('safety')) ? __('تقارير الموقع') : null,
        'activity' => __('سجل النشاط'),
    ]);
    $rfiStatuses = \App\Models\WorkspaceRfi::statusLabels();
    $priorities = \App\Models\WorkspaceRfi::priorityLabels();
    $letterTypes = \App\Models\WorkspaceCorrespondence::typeLabels();
    $letterStatuses = \App\Models\WorkspaceCorrespondence::statusLabels();
    $revStatuses = \App\Models\WorkspaceDocumentRevision::statusLabels();
    $acceptance = ['internal' => __('داخلي'), 'pending' => __('بانتظار رد المقاول'), 'accepted' => __('مقبول'), 'rejected' => __('مرفوض')];
    $review = ['submitted' => __('قيد المراجعة'), 'returned' => __('معاد للتعديل'), 'approved' => __('معتمد')];
    $activitySubjects = ['member' => __('شركة شريكة'), 'subcontract' => __('عقد باطن'), 'variation' => __('أمر تغيير'), 'certificate' => __('مستخلص'),
        'rfi' => __('طلب استيضاح'), 'correspondence' => __('مراسلة'), 'document' => __('مستند'), 'phase' => __('مرحلة'),
        'daily_report' => __('تقرير يومي'), 'safety' => __('حادث سلامة')];
    $activityActions = ['invited' => __('دعا'), 'joined' => __('انضم'), 'declined' => __('رفض الدعوة'), 'removed' => __('أزال'),
        'accepted' => __('قبل'), 'rejected' => __('رفض'), 'issued' => __('أصدر'), 'submitted' => __('قدم'),
        'returned' => __('أعاد للتعديل'), 'approved' => __('اعتمد'), 'created' => __('أنشأ'), 'answered' => __('ردّ على'),
        'closed' => __('أغلق'), 'sent' => __('أرسل'), 'acknowledged' => __('أكد استلام'), 'uploaded' => __('رفع'),
        'revised' => __('أصدر نسخة جديدة من'), 'assigned' => __('أسند'), 'progress' => __('حدث إنجاز'), 'reported' => __('بلغ عن')];
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $project->title }}</h1>
            <p class="text-sm">{{ __('المقاول الرئيسي') }}: <strong>{{ $name($project->facility_id) }}</strong>
                @unless($isHost) · {{ __('دورك') }}: {{ \App\Models\ProjectMember::roleLabels()[$member->role] ?? $member->role }}@endunless</p>
        </div>
        <a href="{{ route('facility.workspace.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('كل المساحات') }}</a>
    </div>

    <nav class="flex flex-wrap gap-2 mb-5">
        @foreach($tabs as $k => $label)
            <a href="{{ route('facility.workspace.show', [$project, 'tab' => $k]) }}" class="btn btn-sm {{ $tab === $k ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
        @endforeach
    </nav>

    {{-- ───────── overview / dashboard ───────── --}}
    @if($tab === 'overview')
        @if($isHost)
            <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-5">
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('مستخلصات للمراجعة') }}</div><div class="text-xl font-bold">{{ $dashboard['rows']->sum('pending_certificates') }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('استيضاحات مفتوحة') }}</div><div class="text-xl font-bold">{{ $dashboard['rows']->sum('open_rfis') }} <span class="text-sm text-red-600">({{ $dashboard['rows']->sum('overdue_rfis') }} {{ __('متأخر') }})</span></div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('تقارير يومية للاعتماد') }}</div><div class="text-xl font-bold">{{ $dashboard['reports_to_approve'] }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('مستندات للمراجعة') }}</div><div class="text-xl font-bold">{{ $dashboard['documents_for_review'] }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('مراسلات لم تستلم') }}</div><div class="text-xl font-bold">{{ $dashboard['unacknowledged'] }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('بانتظار رد الباطن') }}</div><div class="text-xl font-bold">{{ $dashboard['pending_subcontracts'] + $dashboard['pending_variations'] }}</div></div>
            </div>
            <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('الدور') }}</th><th>{{ __('الإنجاز الفعلي / المخطط') }}</th><th>{{ __('استيضاحات مفتوحة') }}</th><th>{{ __('مستخلصات معلقة') }}</th><th>{{ __('تقرير اليوم') }}</th><th>{{ __('حوادث مفتوحة') }}</th></tr></thead>
                    <tbody>
                    @forelse($dashboard['rows'] as $r)
                        <tr>
                            <td>{{ $r['member']->member?->name }} @if($r['member']->status === 'invited')<span class="badge bg-warning">{{ __('مدعو') }}</span>@endif</td>
                            <td>{{ \App\Models\ProjectMember::roleLabels()[$r['member']->role] ?? '' }}</td>
                            <td>@if($r['actual'] !== null)<span class="{{ $r['actual'] + 5 < $r['planned'] ? 'text-red-600 font-bold' : '' }}">{{ $r['actual'] }}% / {{ $r['planned'] }}%</span>@else — @endif</td>
                            <td>{{ $r['open_rfis'] }} @if($r['overdue_rfis'])<span class="text-red-600">({{ $r['overdue_rfis'] }} {{ __('متأخر') }})</span>@endif</td>
                            <td>{{ $r['pending_certificates'] }}</td>
                            <td>{!! $r['reported_today'] ? '<span class="text-green-700">✓</span>' : '<span class="text-red-600">✗</span>' !!}</td>
                            <td>{{ $r['open_incidents'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center tone-muted py-4">{{ __('لم تدع أي شركة بعد — من تبويب الشركاء') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('استيضاحات مفتوحة') }}</div><div class="text-xl font-bold">{{ $rfis->where('status', 'open')->count() }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('مراحل مسندة إليك') }}</div><div class="text-xl font-bold">{{ $schedule['phases']->count() }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('مستخلصات قيد المراجعة') }}</div><div class="text-xl font-bold">{{ $certificates->where('review_status', 'submitted')->count() }}</div></div>
                <div class="bg-white rounded-lg shadow-sm p-3"><div class="text-xs tone-muted">{{ __('مراسلات واردة') }}</div><div class="text-xl font-bold">{{ $letters->where('to_facility_id', $fid)->where('status', 'sent')->count() }}</div></div>
            </div>
        @endif
    @endif

    {{-- ───────── members ───────── --}}
    @if($tab === 'members' && $isHost)
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('دعوة شركة إلى المشروع') }}</h2>
            <form method="POST" action="{{ route('facility.workspace.invite', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
                @csrf
                <div><label>{{ __('الشركة (رقمها في المنصة أو اسمها)') }}</label><input name="member" required class="w-full" value="{{ old('member') }}"></div>
                <div><label>{{ __('الدور') }}</label><select name="role" class="w-full">@foreach(\App\Models\ProjectMember::roleLabels() as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div><label>{{ __('عقد الباطن (اختياري)') }}</label><select name="subcontract_id" class="w-full"><option value="">—</option>@foreach($subcontracts as $s)<option value="{{ $s->id }}">{{ ($s->tr('scope') ?: $s->tr('subcontractor_name')) ?: ('#' . $s->id) }} — {{ $fmt($s->value) }}</option>@endforeach</select></div>
                <div><label>{{ __('بريد للتنبيه (اختياري)') }}</label><input type="email" name="invite_email" class="w-full"></div>
                <div class="col-span-2 md:col-span-4 flex flex-wrap gap-3">
                    <span class="text-xs tone-muted">{{ __('النطاق المسموح') }}:</span>
                    @foreach(\App\Models\ProjectMember::moduleLabels() as $k => $l)<label class="inline-flex items-center gap-1 text-sm"><input type="checkbox" name="modules[]" value="{{ $k }}" checked> {{ $l }}</label>@endforeach
                </div>
                <div class="col-span-2 md:col-span-3"><label>{{ __('رسالة') }}</label><input name="message" class="w-full"></div>
                <div><button class="btn btn-primary w-full">{{ __('إرسال الدعوة') }}</button></div>
            </form>
        </div>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('الدور') }}</th><th>{{ __('النطاق') }}</th><th>{{ __('عقد الباطن') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @foreach($members as $m)
                    <tr>
                        <td>{{ $m->member?->name }}</td>
                        <td>{{ \App\Models\ProjectMember::roleLabels()[$m->role] ?? $m->role }}</td>
                        <td class="text-xs">{{ collect($m->scope['modules'] ?? [])->map(fn ($x) => \App\Models\ProjectMember::moduleLabels()[$x] ?? $x)->join('، ') }}</td>
                        <td>{{ $m->subcontract?->tr('scope') }}</td>
                        <td>{{ \App\Models\ProjectMember::statusLabels()[$m->status] ?? $m->status }}</td>
                        <td>@if(in_array($m->status, ['invited', 'active']))<form method="POST" action="{{ route('facility.workspace.members.remove', $m) }}" onsubmit="return confirm('{{ __('إزالة الشركة من المشروع؟') }}')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">{{ __('إزالة') }}</button></form>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- ───────── subcontracts, variations, certificates ───────── --}}
    @if($tab === 'commercial')
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('عقود الباطن') }}</h2>
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('العقد') }}</th>@if($isHost)<th>{{ __('مقاول الباطن') }}</th>@endif<th>{{ __('القيمة') }}</th><th>{{ __('الضمان المحتجز') }}</th><th>{{ __('حالة القبول') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($subcontracts as $s)
                    <tr>
                        <td>{{ ($s->tr('scope') ?: $s->tr('subcontractor_name')) ?: ('#' . $s->id) }}</td>
                        @if($isHost)<td>{{ $s->subcontractor_facility_id ? $name($s->subcontractor_facility_id) : '—' }}</td>@endif
                        <td>{{ $fmt($s->value) }}</td>
                        <td>{{ (float) $s->retention_rate }}%</td>
                        <td>{{ $acceptance[$s->acceptance_status] ?? $s->acceptance_status }} @if($s->response_note)<div class="text-xs tone-muted">{{ $s->response_note }}</div>@endif</td>
                        <td class="text-xs">
                            @if(!$isHost && $s->acceptance_status === 'pending')
                                <form method="POST" action="{{ route('facility.workspace.subcontracts.respond', $s) }}" class="flex gap-1">@csrf
                                    <input name="note" placeholder="{{ __('ملاحظة') }}" class="w-32">
                                    <button name="decision" value="accept" class="btn btn-primary btn-sm">{{ __('قبول') }}</button>
                                    <button name="decision" value="reject" class="btn btn-outline-danger btn-sm">{{ __('رفض') }}</button>
                                </form>
                            @endif
                            @if($isHost && $s->subcontractor_facility_id)
                                <form method="POST" action="{{ route('facility.workspace.variations.store', $s) }}" class="flex gap-1">@csrf
                                    <input type="number" step="0.01" name="amount" placeholder="{{ __('مبلغ التغيير') }}" class="w-24" required>
                                    <input type="number" name="days" placeholder="{{ __('أيام') }}" class="w-16">
                                    <input name="description" placeholder="{{ __('الوصف') }}" class="w-32" required>
                                    <button class="btn btn-outline-primary btn-sm">{{ __('أمر تغيير') }}</button>
                                </form>
                            @endif
                            @if(!$isHost && $s->acceptance_status === 'accepted')
                                <form method="POST" action="{{ route('facility.workspace.certificates.submit', $s) }}" enctype="multipart/form-data" class="flex flex-wrap gap-1 mt-1">@csrf
                                    <input type="number" step="0.01" min="0.01" max="100" name="cumulative_percent" placeholder="{{ __('الإنجاز التراكمي %') }}" class="w-28" required>
                                    <input type="date" name="period_to" value="{{ now()->toDateString() }}">
                                    <input type="file" name="files[]" multiple accept=".pdf,image/*,.xlsx,.xls,.docx,.dwg,.zip" capture="environment">
                                    <button class="btn btn-primary btn-sm">{{ __('تقديم مستخلص') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center tone-muted">{{ __('لا توجد عقود باطن') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('أوامر التغيير') }}</h2>
            <table class="w-full text-sm">
                <thead><tr><th>#</th><th>{{ __('الوصف') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('أثر زمني') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($variations as $v)
                    <tr>
                        <td>{{ $v->number }}</td><td>{{ $v->translations->first()?->title }}</td><td>{{ $fmt($v->amount) }}</td><td>{{ $v->time_impact_days }}</td>
                        <td>{{ $acceptance[$v->acceptance_status] ?? $v->acceptance_status }}</td>
                        <td>@if(!$isHost && $v->acceptance_status === 'pending')
                            <form method="POST" action="{{ route('facility.workspace.variations.respond', $v) }}" class="flex gap-1">@csrf
                                <input name="note" placeholder="{{ __('ملاحظة') }}" class="w-32">
                                <button name="decision" value="accept" class="btn btn-primary btn-sm">{{ __('قبول') }}</button>
                                <button name="decision" value="reject" class="btn btn-outline-danger btn-sm">{{ __('رفض') }}</button>
                            </form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center tone-muted">{{ __('لا توجد أوامر تغيير') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold mb-3">{{ __('مستخلصات مقاولي الباطن') }}</h2>
            <table class="w-full text-sm">
                <thead><tr><th>#</th>@if($isHost)<th>{{ __('الشركة') }}</th>@endif<th>{{ __('الإنجاز التراكمي') }}</th><th>{{ __('إجمالي الفترة') }}</th><th>{{ __('المحتجز') }}</th><th>{{ __('الصافي') }}</th><th>{{ __('المراجعة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($certificates as $c)
                    <tr>
                        <td>{{ $c->number }}</td>
                        @if($isHost)<td>{{ $c->submitted_by_facility_id ? $name($c->submitted_by_facility_id) : __('داخلي') }}</td>@endif
                        <td>{{ (float) $c->cumulative_percent }}%</td><td>{{ $fmt($c->gross_this) }}</td><td>{{ $fmt($c->retention_amount) }}</td><td>{{ $fmt($c->net_amount) }}</td>
                        <td>{{ $review[$c->review_status] ?? ($c->status === 'approved' ? __('معتمد') : '—') }} @if($c->review_note)<div class="text-xs text-red-600">{{ $c->review_note }}</div>@endif</td>
                        <td>@if($isHost && $c->review_status === 'submitted')
                            <form method="POST" action="{{ route('facility.workspace.certificates.review', $c) }}" class="flex gap-1">@csrf
                                <input name="note" placeholder="{{ __('سبب الإرجاع') }}" class="w-32">
                                <button name="decision" value="approve" class="btn btn-primary btn-sm" onclick="return confirm('{{ __('اعتماد المستخلص يسجل قيدا في دفاترنا ودفاتر مقاول الباطن. متابعة؟') }}')">{{ __('اعتماد') }}</button>
                                <button name="decision" value="return" class="btn btn-outline-warning btn-sm">{{ __('إرجاع') }}</button>
                            </form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center tone-muted">{{ __('لا توجد مستخلصات') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ───────── RFIs ───────── --}}
    @if($tab === 'rfis')
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('طلب استيضاح جديد') }}</h2>
            <form method="POST" action="{{ route('facility.workspace.rfis.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">@csrf
                <div><label>{{ __('إلى') }}</label><select name="to_facility_id" class="w-full" required>@foreach($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="col-span-2"><label>{{ __('الموضوع') }}</label><input name="subject" required class="w-full"></div>
                <div><label>{{ __('الأولوية') }}</label><select name="priority" class="w-full">@foreach($priorities as $k => $l)<option value="{{ $k }}" @selected($k === 'normal')>{{ $l }}</option>@endforeach</select></div>
                <div class="col-span-2 md:col-span-3"><label>{{ __('السؤال') }}</label><textarea name="question" rows="2" required class="w-full"></textarea></div>
                <div><label>{{ __('الرد مطلوب قبل') }}</label><input type="date" name="due_date" value="{{ now()->addDays(7)->toDateString() }}" class="w-full"></div>
                <div><label>{{ __('التخصص') }}</label><input name="discipline" placeholder="{{ __('إنشائي، كهرباء...') }}" class="w-full"></div>
                <div><button class="btn btn-primary w-full">{{ __('إرسال') }}</button></div>
            <div class="col-span-full"><x-custom-fields entity="workspace_rfi" :facility-id="$fid" /></div></form>
        </div>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('من → إلى') }}</th><th>{{ __('الموضوع') }}</th><th>{{ __('الأولوية') }}</th><th>{{ __('الموعد') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الرد') }}</th></tr></thead>
                <tbody>
                @forelse($rfis as $r)
                    <tr class="{{ $r->is_overdue ? 'bg-red-50' : '' }}">
                        <td class="whitespace-nowrap">{{ $r->number }}</td>
                        <td class="text-xs">{{ $r->fromFacility?->name }} → {{ $r->toFacility?->name }}</td>
                        <td>{{ $r->subject }}<div class="text-xs tone-muted">{{ $r->question }}</div></td>
                        <td>{{ $priorities[$r->priority] ?? $r->priority }}</td>
                        <td>{{ $r->due_date?->toDateString() }} @if($r->is_overdue)<span class="text-red-600">{{ __('متأخر') }}</span>@endif</td>
                        <td>{{ $rfiStatuses[$r->status] ?? $r->status }}</td>
                        <td>
                            @if($r->answer)<div class="text-xs">{{ $r->answer }}</div>@endif
                            @if($r->status === 'open' && (int) $r->to_facility_id === $fid)
                                <form method="POST" action="{{ route('facility.workspace.rfis.answer', $r) }}" class="flex gap-1">@csrf<input name="answer" required class="w-48"><button class="btn btn-primary btn-sm">{{ __('رد') }}</button></form>
                            @endif
                            @if($r->status !== 'closed' && (int) $r->from_facility_id === $fid)
                                <form method="POST" action="{{ route('facility.workspace.rfis.close', $r) }}">@csrf<button class="btn btn-outline-secondary btn-sm">{{ __('إغلاق') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center tone-muted">{{ __('لا توجد طلبات استيضاح') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ───────── correspondence ───────── --}}
    @if($tab === 'letters')
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('مراسلة جديدة') }}</h2>
            <form method="POST" action="{{ route('facility.workspace.letters.store', $project) }}" enctype="multipart/form-data" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">@csrf
                <div><label>{{ __('النوع') }}</label><select name="type" class="w-full">@foreach($letterTypes as $k => $l)@if($k !== 'instruction' || $isHost)<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach</select></div>
                <div><label>{{ __('إلى') }}</label><select name="to_facility_id" class="w-full" required>@foreach($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="col-span-2"><label>{{ __('الموضوع') }}</label><input name="subject" required class="w-full"></div>
                <div class="col-span-2 md:col-span-3"><label>{{ __('النص') }}</label><textarea name="body" rows="3" class="w-full"></textarea></div>
                <div><label>{{ __('الرد مطلوب قبل') }}</label><input type="date" name="response_due" class="w-full"></div>
                <div class="col-span-2"><label>{{ __('مرفقات') }}</label><input type="file" name="files[]" multiple class="w-full"></div>
                <div><label>{{ __('رد على مراسلة') }}</label><select name="reply_to_id" class="w-full"><option value="">—</option>@foreach($letters as $r)<option value="{{ $r->id }}">{{ $r->number }} — {{ \Illuminate\Support\Str::limit($r->subject, 40) }}</option>@endforeach</select></div>
                <div><button class="btn btn-primary w-full">{{ __('إرسال') }}</button></div>
            <div class="col-span-full"><x-custom-fields entity="workspace_correspondence" :facility-id="$fid" /></div></form>
        </div>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('النوع') }}</th><th>{{ __('من → إلى') }}</th><th>{{ __('الموضوع') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($letters as $l)
                    <tr>
                        <td class="whitespace-nowrap">{{ $l->number }} <span class="text-xs tone-muted">({{ $l->id }})</span></td>
                        <td>{{ $letterTypes[$l->type] ?? $l->type }}</td>
                        <td class="text-xs">{{ $l->fromFacility?->name }} → {{ $l->toFacility?->name }}</td>
                        <td>{{ $l->subject }}<div class="text-xs tone-muted">{{ \Illuminate\Support\Str::limit($l->body, 160) }}</div></td>
                        <td>{{ $l->created_at->toDateString() }} @if($l->response_due)<div class="text-xs">{{ __('الرد قبل') }} {{ $l->response_due->toDateString() }}</div>@endif</td>
                        <td>{{ $letterStatuses[$l->status] ?? $l->status }}</td>
                        <td>@if($l->status === 'sent' && (int) $l->to_facility_id === $fid)<form method="POST" action="{{ route('facility.workspace.letters.acknowledge', $l) }}">@csrf<button class="btn btn-outline-primary btn-sm">{{ __('تأكيد الاستلام') }}</button></form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center tone-muted">{{ __('لا توجد مراسلات') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ───────── documents ───────── --}}
    @if($tab === 'documents')
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('رفع مستند') }}</h2>
            <form method="POST" action="{{ route('facility.workspace.documents.store', $project) }}" enctype="multipart/form-data" class="grid grid-cols-2 md:grid-cols-6 gap-3 items-end">@csrf
                <div class="col-span-2"><label>{{ __('العنوان') }}</label><input name="title" required class="w-full"></div>
                <div><label>{{ __('رمز المستند') }}</label><input name="code" class="w-full"></div>
                <div><label>{{ __('التخصص') }}</label><input name="discipline" class="w-full"></div>
                <div><label>{{ __('يراه') }}</label><select name="visibility" class="w-full"><option value="all">{{ __('كل الشركاء') }}</option><option value="host">{{ __('نحن والمقاول الرئيسي فقط') }}</option></select></div>
                <div><label>{{ __('الملف') }}</label><input type="file" name="file" required accept="*/*" capture="environment" class="w-full"></div>
                <div><button class="btn btn-primary w-full">{{ __('رفع') }}</button></div>
            <div class="col-span-full"><x-custom-fields entity="workspace_document" :facility-id="$fid" /></div></form>
        </div>
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('المالك') }}</th><th>{{ __('الإصدار') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($documents as $d)
                    @php $rev = $d->latest; @endphp
                    <tr>
                        <td>{{ $d->code }}</td>
                        <td>{{ $d->title }}</td>
                        <td class="text-xs">{{ $d->owner?->name }}</td>
                        <td>@if($rev)<a href="{{ route('facility.workspace.revisions.download', $rev) }}">Rev {{ $rev->revision }}</a>@endif</td>
                        <td>{{ $rev ? ($revStatuses[$rev->status] ?? $rev->status) : '' }} @if($rev?->review_note)<div class="text-xs">{{ $rev->review_note }}</div>@endif</td>
                        <td class="text-xs">
                            @if($isHost && $rev && $rev->status === 'for_review' && (int) $rev->uploaded_by_facility_id !== $fid)
                                <form method="POST" action="{{ route('facility.workspace.revisions.review', $rev) }}" class="flex gap-1">@csrf<input name="note" placeholder="{{ __('ملاحظة') }}" class="w-28"><button name="decision" value="approve" class="btn btn-primary btn-sm">{{ __('اعتماد') }}</button><button name="decision" value="reject" class="btn btn-outline-danger btn-sm">{{ __('رفض') }}</button></form>
                            @endif
                            @if($isHost || (int) $d->owner_facility_id === $fid)
                                <form method="POST" action="{{ route('facility.workspace.documents.revise', $d) }}" enctype="multipart/form-data" class="flex gap-1 mt-1">@csrf<input type="file" name="file" required><button class="btn btn-outline-secondary btn-sm">{{ __('إصدار جديد') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center tone-muted">{{ __('لا توجد مستندات') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ───────── schedule ───────── --}}
    @if($tab === 'schedule')
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('المرحلة') }}</th><th>{{ __('البداية') }}</th><th>{{ __('النهاية') }}</th><th>{{ __('الإنجاز') }}</th>@if($isHost)<th>{{ __('المسند إليه') }}</th>@endif</tr></thead>
                <tbody>
                @forelse($schedule['phases'] as $ph)
                    @php $isCrit = in_array($ph->id, $schedule['critical'], true); @endphp
                    <tr class="{{ $isCrit ? 'bg-red-50' : '' }}">
                        <td>{{ $ph->tr('name') ?? ('#' . $ph->id) }} @if($isCrit)<span class="badge bg-danger">{{ __('مسار حرج') }}</span>@endif</td>
                        <td>{{ $ph->start_date?->toDateString() }}</td>
                        <td>{{ $ph->end_date?->toDateString() }}</td>
                        <td>
                            <form method="POST" action="{{ route('facility.workspace.phases.progress', $ph) }}" class="flex gap-1 items-center">@csrf
                                <input type="number" min="0" max="100" name="progress" value="{{ (int) $ph->progress }}" class="w-16"> %
                                <button class="btn btn-outline-secondary btn-sm">{{ __('حفظ') }}</button>
                            </form>
                        </td>
                        @if($isHost)
                        <td>
                            <form method="POST" action="{{ route('facility.workspace.phases.assign', $ph) }}" class="flex gap-1">@csrf
                                <select name="facility_id"><option value="">{{ __('نحن') }}</option>@foreach($parties as $p)<option value="{{ $p->id }}" @selected((int) $ph->assigned_facility_id === $p->id)>{{ $p->name }}</option>@endforeach</select>
                                <button class="btn btn-outline-secondary btn-sm">{{ __('إسناد') }}</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center tone-muted">{{ $isHost ? __('لا توجد مراحل — أضفها من الجدول الزمني للمشروع') : __('لم تسند إليك مراحل بعد') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ───────── site reports ───────── --}}
    @if($tab === 'site')
        @if(!$isHost && $can('daily'))
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('تقرير يومي') }}</h2>
            <form method="POST" action="{{ route('facility.workspace.daily.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">@csrf
                <div><label>{{ __('التاريخ') }}</label><input type="date" name="report_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="w-full"></div>
                <div><label>{{ __('الطقس') }}</label><select name="weather" class="w-full"><option value="">—</option>@foreach(\App\Support\SiteLabels::WEATHER as $w => $wl)<option value="{{ $w }}">{{ __($wl) }}</option>@endforeach</select></div>
                <div><label>{{ __('ساعات العمل') }}</label><input type="number" step="0.5" min="0" max="24" name="work_hours" value="8" class="w-full"></div>
                <div><label class="inline-flex gap-2 items-center"><input type="checkbox" name="work_stopped" value="1"> {{ __('توقف العمل') }}</label></div>
                @for($i = 0; $i < 3; $i++)
                    <div><label>{{ __('المهنة') }}</label><select name="labour[{{ $i }}][trade]" class="w-full">@foreach(\App\Models\DailyReportLabour::TRADES as $t)<option value="{{ $t }}">{{ __(\App\Support\SiteLabels::trade($t)) }}</option>@endforeach</select></div>
                    <div><label>{{ __('العدد') }}</label><input type="number" min="0" name="labour[{{ $i }}][workers]" class="w-full" inputmode="numeric"></div>
                @endfor
                @foreach($boqLines as $i => $b)
                    <div class="col-span-2"><label>{{ $b->code }} — {{ $b->tr('description') }} ({{ $b->unit }})</label><input type="hidden" name="progress[{{ $i }}][boq_item_id]" value="{{ $b->id }}"><input type="number" step="0.001" min="0" name="progress[{{ $i }}][quantity]" placeholder="{{ __('الكمية المنفذة اليوم') }}" class="w-full" inputmode="decimal"></div>
                @endforeach
                <div class="col-span-2 md:col-span-4"><label>{{ __('الأعمال المنفذة') }}</label><textarea name="work_done" rows="2" class="w-full"></textarea></div>
                <div class="col-span-2 md:col-span-3"><label>{{ __('العوائق') }}</label><input name="obstacles" class="w-full"></div>
                <div><button class="btn btn-primary w-full">{{ __('تقديم التقرير') }}</button></div>
            </form>
        </div>
        @endif
        @if($can('safety'))
        <div class="bg-white rounded-lg shadow-sm p-5 mb-5">
            <h2 class="font-bold mb-3">{{ __('إبلاغ عن حادث أو حدث وشيك') }}</h2>
            <form method="POST" action="{{ route('facility.workspace.safety.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">@csrf
                <div><label>{{ __('الوقت') }}</label><input type="datetime-local" name="occurred_at" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full"></div>
                <div><label>{{ __('النوع') }}</label><select name="type" class="w-full">@foreach(['near_miss' => 'حدث وشيك', 'first_aid' => 'إسعافات أولية', 'medical' => 'علاج طبي', 'lost_time' => 'إصابة مع انقطاع', 'property_damage' => 'تلف ممتلكات', 'environmental' => 'بيئي', 'fatality' => 'وفاة'] as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                <div><label>{{ __('الخطورة') }}</label><select name="severity" class="w-full">@foreach(['low' => 'منخفضة', 'medium' => 'متوسطة', 'high' => 'عالية', 'critical' => 'حرجة'] as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                <div><label>{{ __('عدد المصابين') }}</label><input type="number" min="0" name="injured_count" value="0" class="w-full"></div>
                <div class="col-span-2"><label>{{ __('العنوان') }}</label><input name="title" required class="w-full"></div>
                <div class="col-span-2 md:col-span-1"><label>{{ __('الوصف') }}</label><input name="description" class="w-full"></div>
                <div><button class="btn btn-danger w-full">{{ __('إبلاغ') }}</button></div>
            </form>
        </div>
        @endif
        <div class="grid md:grid-cols-2 gap-5">
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h3 class="font-bold mb-2">{{ __('التقارير اليومية') }}</h3>
                <table class="w-full text-sm"><thead><tr><th>{{ __('التاريخ') }}</th>@if($isHost)<th>{{ __('الشركة') }}</th>@endif<th>{{ __('العمالة') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
                @forelse($reports as $r)
                    <tr><td>{{ $r->report_date->toDateString() }}</td>@if($isHost)<td>{{ $name($r->submitted_by_facility_id) }}</td>@endif<td>{{ (int) $r->labour_sum_workers }}</td><td>{{ $r->status === 'approved' ? __('معتمد') : __('مقدم') }}
                        @if($isHost && $r->status === 'submitted')<a href="{{ route('facility.projects.site', [$project, 'tab' => 'daily', 'report' => $r->id]) }}" class="text-xs">{{ __('مراجعة واعتماد') }}</a>@endif</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center tone-muted">{{ __('لا توجد تقارير') }}</td></tr>
                @endforelse
                </tbody></table>
            </div>
            <div class="bg-white rounded-lg shadow-sm p-5">
                <h3 class="font-bold mb-2">{{ __('حوادث السلامة') }}</h3>
                <table class="w-full text-sm"><thead><tr><th>#</th><th>{{ __('الوقت') }}</th><th>{{ __('العنوان') }}</th>@if($isHost)<th>{{ __('الشركة') }}</th>@endif<th>{{ __('الحالة') }}</th></tr></thead><tbody>
                @forelse($incidents as $i)
                    <tr><td>{{ $i->number }}</td><td>{{ $i->occurred_at->format('Y-m-d H:i') }}</td><td>{{ $i->translations->first()?->title }}</td>@if($isHost)<td>{{ $name($i->submitted_by_facility_id) }}</td>@endif<td>{{ \App\Support\SiteLabels::status($i->status) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-center tone-muted">{{ __('لا توجد حوادث') }}</td></tr>
                @endforelse
                </tbody></table>
            </div>
        </div>
    @endif

    {{-- ───────── activity log ───────── --}}
    @if($tab === 'activity')
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('الشركة') }}</th><th>{{ __('المستخدم') }}</th><th>{{ __('على') }}</th><th>{{ __('الإجراء') }}</th></tr></thead>
                <tbody>
                @forelse($activity as $a)
                    <tr><td class="whitespace-nowrap">{{ $a->created_at?->format('Y-m-d H:i') }}</td><td>{{ $a->facility?->name }}</td><td>{{ $a->user?->name }}</td><td>{{ $activitySubjects[$a->subject_type] ?? $a->subject_type }} #{{ $a->subject_id }}</td><td>{{ $activityActions[$a->action] ?? $a->action }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-center tone-muted">{{ __('لا يوجد نشاط') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
