@extends('admin.layouts.app')

@section('content')
@php($isAr = app()->getLocale() === 'ar')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <h4 class="mb-0">{{ __('مركز التكاملات — المنصة') }}</h4>
        <div class="btn-group">
            @foreach([1 => __('يوم'), 7 => __('7 أيام'), 30 => __('30 يوما')] as $d => $label)
                <a href="{{ route('admin.integrations.index', ['tab' => $tab, 'days' => $d]) }}" class="btn btn-sm {{ $days === $d ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger" dir="auto">{{ session('error') }}</div>@endif

    <ul class="nav nav-tabs mb-3">
        @foreach(['usage' => __('استخدام الواجهة البرمجية'), 'platform' => __('تكاملات المنصة'), 'companies' => __('تكاملات الشركات')] as $t => $label)
            <li class="nav-item"><a class="nav-link {{ $tab === $t ? 'active' : '' }}" href="{{ route('admin.integrations.index', ['tab' => $t, 'days' => $days]) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    @if($tab === 'usage')
        <div class="row g-3 mb-3">
            @foreach([__('الاستدعاءات') => number_format($totals['calls']), __('نسبة الأخطاء') => ($totals['calls'] ? round($totals['errors'] * 100 / $totals['calls'], 1) : 0) . '%', __('شركات نشطة') => $totals['companies'], __('مفاتيح فعالة') => $totals['active_keys'], __('نقاط Webhook فعالة') => $totals['webhooks']] as $label => $value)
                <div class="col"><div class="card"><div class="card-body"><div class="text-muted small">{{ $label }}</div><div class="fs-4 fw-bold">{{ $value }}</div></div></div></div>
            @endforeach
        </div>

        <div class="card mb-3">
            <div class="card-header">{{ __('الشركات') }}</div>
            <div class="card-body table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('الاستدعاءات') }}</th><th>{{ __('الأخطاء') }}</th><th>5xx</th><th>429</th><th>{{ __('متوسط الزمن') }}</th><th>{{ __('آخر استدعاء') }}</th><th>{{ __('المفاتيح') }}</th><th>{{ __('الوصول') }}</th><th>{{ __('Webhooks داخلية') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse($facilities as $id => $f)
                        @php($s = $stats[$id] ?? null)
                        @php($sus = $suspensions[$id] ?? null)
                        <tr>
                            <td>{{ $f->name }} <span class="text-muted small">#{{ $id }}</span></td>
                            <td>{{ number_format($s->calls ?? 0) }}</td>
                            <td class="{{ ($s->errors ?? 0) ? 'text-danger' : '' }}">{{ $s->errors ?? 0 }} @if($s && $s->calls)<small>({{ round($s->errors * 100 / $s->calls, 1) }}%)</small>@endif</td>
                            <td>{{ $s->server_errors ?? 0 }}</td>
                            <td>{{ $s->throttled ?? 0 }}</td>
                            <td>{{ $s ? (int) $s->avg_ms . ' ms' : '—' }}</td>
                            <td class="small">{{ $s->last_call ?? '—' }}</td>
                            <td><a href="{{ route('admin.integrations.index', ['tab' => 'usage', 'days' => $days, 'facility' => $id]) }}">{{ $keyCounts[$id] ?? 0 }}</a></td>
                            <td>
                                @if($sus)<span class="badge bg-danger">{{ __('موقوف') }}</span> <small class="text-muted">{{ $sus->reason }}</small>
                                @else<span class="badge bg-success">{{ __('فعال') }}</span>@endif
                            </td>
                            <td>
                                @php($priv = isset($privateAllowed[$id]))
                                <form method="POST" action="{{ route('admin.integrations.private-webhooks', $id) }}" onsubmit="return confirm('{{ $priv ? __('إعادة منع عناوين الشبكة الداخلية؟') : __('السماح لهذه الشركة بإرسال Webhooks إلى عناوين شبكة داخلية (للأنظمة المستضافة لديها)؟') }}')">@csrf
                                    <input type="hidden" name="allow" value="{{ $priv ? 0 : 1 }}">
                                    <button class="btn btn-sm {{ $priv ? 'btn-warning' : 'btn-outline-secondary' }}" title="{{ __('مغلق افتراضيا لحماية المنصة') }}">{{ $priv ? __('مسموح') : __('ممنوع') }}</button>
                                </form>
                            </td>
                            <td>
                                @if($sus)
                                    <form method="POST" action="{{ route('admin.integrations.unsuspend', $id) }}">@csrf<button class="btn btn-sm btn-outline-success">{{ __('إعادة التفعيل') }}</button></form>
                                @else
                                    <form method="POST" action="{{ route('admin.integrations.suspend', $id) }}" class="d-flex gap-1" onsubmit="return confirm('{{ __('إيقاف كل استدعاءات هذه الشركة؟') }}')">@csrf
                                        <input name="reason" class="form-control form-control-sm" placeholder="{{ __('السبب') }}">
                                        <button class="btn btn-sm btn-outline-danger">{{ __('إيقاف') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="text-muted">{{ __('لا يوجد استخدام بعد.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($allKeys->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header">{{ __('مفاتيح الشركة') }} — {{ $facilities[request('facility')]->name ?? '' }}</div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        @foreach($allKeys as $k)
                            <tr>
                                <td>{{ $k->name }}</td><td dir="ltr"><code>{{ $k->prefix }}…</code></td>
                                <td class="small" dir="ltr">{{ implode(', ', (array) $k->scopes) }}</td>
                                <td class="small">{{ $k->last_used_at?->diffForHumans() ?? '—' }}</td>
                                <td>@if($k->isUsable())<form method="POST" action="{{ route('admin.integrations.keys.revoke', $k->id) }}" onsubmit="return confirm('{{ __('إلغاء المفتاح؟') }}')">@csrf<button class="btn btn-sm btn-outline-danger">{{ __('إلغاء') }}</button></form>@else<span class="text-muted">{{ $k->isRevoked() ? __('ملغى') : __('منته') }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header">{{ __('أكثر المفاتيح استخداما') }}</div>
            <div class="card-body table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>{{ __('المفتاح') }}</th><th>{{ __('الشركة') }}</th><th>{{ __('الاستدعاءات') }}</th><th>{{ __('الأخطاء') }}</th><th></th></tr></thead>
                    @foreach($topKeys as $row)
                        @php($k = $keys[$row->api_key_id] ?? null)
                        <tr>
                            <td>{{ $k?->name }} <code dir="ltr">{{ $k?->prefix }}</code></td><td>{{ $k?->facility?->name }}</td><td>{{ number_format($row->calls) }}</td><td>{{ $row->errors }}</td>
                            <td>@if($k && $k->isUsable())<form method="POST" action="{{ route('admin.integrations.keys.revoke', $k->id) }}" onsubmit="return confirm('{{ __('إلغاء المفتاح؟') }}')">@csrf<button class="btn btn-sm btn-outline-danger">{{ __('إلغاء') }}</button></form>@endif</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    @endif

    @if($tab === 'platform')
        <p class="text-muted small">{{ __('هذه الخدمات مضبوطة في ملف إعدادات الخادم (.env). القيم السرية تظهر بآخر أربعة أحرف فقط، والتعديل يتم من ملف الإعدادات.') }}</p>
        @foreach($groups as $category => $providers)
            <h6 class="mt-3">{{ $isAr ? (\App\Integrations\Contracts\IntegrationProvider::CATEGORIES[$category][0] ?? $category) : (\App\Integrations\Contracts\IntegrationProvider::CATEGORIES[$category][1] ?? $category) }}</h6>
            <div class="row g-3">
                @foreach($providers as $p)
                    @php($check = $checks[$p->key()] ?? null)
                    @php($configured = count($p->platformCredentials()) > 0)
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <strong>{{ $p->name()[$isAr ? 'ar' : 'en'] }}</strong>
                                    @if(!$configured)<span class="badge bg-secondary">{{ __('غير مضبوط') }}</span>
                                    @elseif($check)<span class="badge {{ $check['ok'] ? 'bg-success' : 'bg-danger' }}">{{ $check['ok'] ? __('متصل') : __('خطأ') }}</span>
                                    @else<span class="badge bg-warning text-dark">{{ __('لم يختبر') }}</span>@endif
                                </div>
                                <dl class="small mt-2 mb-2">
                                    @foreach(\App\Http\Controllers\Admin\AdminIntegrationController::maskedPlatform($p) as $row)
                                        <dt class="fw-normal text-muted">{{ $row['label'] }}</dt><dd dir="ltr" class="mb-1">{{ $row['value'] ?? '—' }}</dd>
                                    @endforeach
                                </dl>
                                @if($check)<div class="small text-muted" dir="ltr">{{ $check['message'] ?? '' }} · {{ $check['checked_at'] ?? '' }}</div>@endif
                                <form method="POST" action="{{ route('admin.integrations.platform.test', $p->key()) }}" class="mt-2">@csrf<button class="btn btn-sm btn-outline-primary" @disabled(!$configured)>{{ __('اختبار الاتصال') }}</button></form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    @endif

    @if($tab === 'companies')
        <div class="card mb-3">
            <div class="card-header">{{ __('الخدمات المربوطة من الشركات') }}</div>
            <div class="card-body table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>{{ __('الخدمة') }}</th><th>{{ __('الشركات') }}</th><th>{{ __('مفعلة') }}</th><th>{{ __('متصلة') }}</th><th>{{ __('بها خطأ') }}</th></tr></thead>
                    @foreach($providers as $key => $p)
                        @continue(!in_array($p->scope(), ['company', 'both'], true))
                        @php($row = $byProvider[$key] ?? null)
                        <tr><td>{{ $p->name()[$isAr ? 'ar' : 'en'] }} @if($p->availability() !== 'available')<span class="badge bg-secondary">{{ __('قريبا') }}</span>@endif</td><td>{{ $row->total ?? 0 }}</td><td>{{ $row->enabled ?? 0 }}</td><td>{{ $row->connected ?? 0 }}</td><td class="{{ ($row->failing ?? 0) ? 'text-danger' : '' }}">{{ $row->failing ?? 0 }}</td></tr>
                    @endforeach
                </table>
            </div>
        </div>
        <div class="card">
            <div class="card-header">{{ __('آخر الأخطاء') }}</div>
            <div class="card-body table-responsive">
                <table class="table table-sm">
                    @forelse($recentErrors as $l)
                        <tr><td class="small">{{ $l->created_at?->format('Y-m-d H:i') }}</td><td>{{ $facilityNames[$l->facility_id] ?? __('المنصة') }}</td><td>{{ $l->provider }}</td><td dir="ltr" class="small">{{ $l->action }}</td><td>{{ $l->http_code }}</td><td dir="ltr" class="small">{{ \Illuminate\Support\Str::limit($l->error, 90) }}</td></tr>
                    @empty
                        <tr><td class="text-muted">{{ __('لا أخطاء في هذه الفترة.') }}</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
