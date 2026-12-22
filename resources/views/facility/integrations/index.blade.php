@extends('facility.layouts.app')

@section('title', __('مركز التكاملات'))

@section('content')
@php($isAr = app()->getLocale() === 'ar')
<div class="container mx-auto px-4 py-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مركز التكاملات') }}</h1>
            <p class="text-sm tone-muted">{{ __('اربط أنظمة شركتك والخدمات الخارجية ببيانات المنشأة. كل مفتاح وكل ربط يخص هذه المنشأة فقط.') }}</p>
        </div>
        <a href="{{ route('facility.integrations.docs') }}" class="px-4 py-2 rounded border">{{ __('دليل المطورين') }}</a>
    </div>

    @if($suspended)
        <div class="mb-4 p-3 rounded bg-red-50 text-red-800">{{ __('أوقفت إدارة المنصة وصول شركتك للواجهة البرمجية. كل الطلبات ترجع 403 حتى يعاد التفعيل.') }} @if($suspended->reason)({{ $suspended->reason }})@endif</div>
    @endif
    @if(session('success'))<div class="mb-4 p-3 rounded bg-green-50 text-green-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded bg-red-50 text-red-800">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded bg-red-50 text-red-800">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @if(session('new_api_token'))
        <div class="mb-6 p-4 rounded border-2 border-amber-400 bg-amber-50">
            <div class="font-bold mb-2">{{ __('المفتاح الجديد — يظهر هذه المرة فقط') }}</div>
            <code class="block p-2 bg-white rounded break-all select-all" dir="ltr">{{ session('new_api_token') }}</code>
            <p class="text-xs mt-2">{{ __('احفظه في مكان آمن. يرسل في الترويسة Authorization: Bearer') }}</p>
        </div>
    @endif
    @if(session('new_webhook_secret'))
        <div class="mb-6 p-4 rounded border-2 border-amber-400 bg-amber-50">
            <div class="font-bold mb-2">{{ __('مفتاح توقيع الإشعارات — يظهر هذه المرة فقط') }}</div>
            <code class="block p-2 bg-white rounded break-all select-all" dir="ltr">{{ session('new_webhook_secret') }}</code>
            <p class="text-xs mt-2">{{ __('تحقق به من الترويسة X-Madar-Signature في كل إشعار يصلك.') }}</p>
        </div>
    @endif

    <nav class="flex flex-wrap gap-1 border-b mb-5">
        @foreach(['keys' => __('مفاتيح الربط'), 'webhooks' => __('الإشعارات الآلية'), 'connections' => __('الخدمات الخارجية'), 'logs' => __('سجل الاستدعاءات والأخطاء')] as $t => $label)
            <a href="{{ route('facility.integrations.index', ['tab' => $t]) }}" class="px-4 py-2 -mb-px border-b-2 {{ $tab === $t ? 'border-blue-600 font-bold' : 'border-transparent tone-muted' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if($tab === 'keys')
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b">
                <th class="text-start py-2">{{ __('الاسم') }}</th><th class="text-start">{{ __('المعرف') }}</th><th class="text-start">{{ __('الصلاحيات') }}</th>
                <th class="text-start">{{ __('آخر استخدام') }}</th><th class="text-start">{{ __('الاستدعاءات (7 أيام)') }}</th><th class="text-start">{{ __('تجاوز الحد') }}</th><th class="text-start">{{ __('الانتهاء') }}</th><th class="text-start">{{ __('الحالة') }}</th><th></th>
            </tr></thead>
            <tbody>
            @forelse($keys as $k)
                @php($u = $usage[$k->id] ?? null)
                <tr class="border-b align-top">
                    <td class="py-2">{{ $k->name }}<div class="text-xs tone-muted">{{ $k->creator?->name }} · {{ $k->rate_limit_per_minute }}/{{ __('دقيقة') }}</div></td>
                    <td dir="ltr"><code>{{ $k->prefix }}…</code></td>
                    <td class="text-xs">@foreach((array) $k->scopes as $s)<span class="inline-block px-1 rounded bg-gray-100 me-1 mb-1" dir="ltr">{{ $s }}</span>@endforeach</td>
                    <td class="text-xs">{{ $k->last_used_at?->diffForHumans() ?? '—' }}<div dir="ltr">{{ $k->last_used_ip }}</div></td>
                    <td class="text-xs">{{ $u ? number_format($u->calls) : 0 }} @if($u && $u->errors)<span class="text-red-700">({{ $u->errors }} {{ __('خطأ') }})</span>@endif @if($u)<div>{{ (int) $u->avg_ms }} ms</div>@endif</td>
                    <td class="text-xs">{{ $u ? (int) $u->throttled : 0 }}</td>
                    <td class="text-xs">{{ $k->expires_at?->toDateString() ?? __('بلا انتهاء') }}</td>
                    <td>
                        @if($k->isRevoked())<span class="text-red-700">{{ __('ملغى') }}</span>
                        @elseif($k->isExpired())<span class="text-amber-700">{{ __('منته') }}</span>
                        @else<span class="text-green-700">{{ __('فعال') }}</span>@endif
                    </td>
                    <td>
                        @if($k->isUsable())
                        <form method="POST" action="{{ route('facility.integrations.keys.revoke', $k->id) }}" onsubmit="return confirm('{{ __('إلغاء المفتاح يوقف كل الأنظمة التي تستخدمه فورا. متابعة؟') }}')">
                            @csrf<button class="text-red-700 text-sm">{{ __('إلغاء') }}</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-3 tone-muted">{{ __('لا توجد مفاتيح بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>

        <form method="POST" action="{{ route('facility.integrations.keys.store') }}" class="mt-5 border-t pt-4">
            @csrf
            <h3 class="font-bold mb-2">{{ __('مفتاح جديد') }}</h3>
            <div class="grid md:grid-cols-3 gap-3 mb-3">
                <div><label class="text-sm">{{ __('الاسم (مثل: نظام ERP)') }}</label><input name="name" value="{{ old('name') }}" required maxlength="100" class="w-full border rounded px-2 py-1"></div>
                <div><label class="text-sm">{{ __('تاريخ الانتهاء (اختياري)') }}</label><input type="date" name="expires_at" value="{{ old('expires_at') }}" class="w-full border rounded px-2 py-1"></div>
                <div><label class="text-sm">{{ __('الحد الأقصى للطلبات في الدقيقة') }}</label><input type="number" name="rate_limit_per_minute" min="10" max="6000" value="{{ old('rate_limit_per_minute', 120) }}" class="w-full border rounded px-2 py-1"></div>
            </div>
            <div class="grid md:grid-cols-3 gap-1 mb-3">
                @foreach(\App\Models\Integration\ApiKey::SCOPES as $scope => [$ar, $en])
                    <label class="text-sm"><input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, old('scopes', []), true))> {{ $isAr ? $ar : $en }} <span class="text-xs tone-muted" dir="ltr">{{ $scope }}</span></label>
                @endforeach
            </div>
            <p class="text-xs tone-muted mb-2">{{ __('امنح كل نظام أقل صلاحية يحتاجها. صلاحية الإنشاء تشمل القراءة.') }}</p>
            <button class="px-4 py-2 rounded bg-blue-600 text-white">{{ __('إنشاء المفتاح') }}</button>
        </form>
    </div>
    @endif

    @if($tab === 'webhooks')
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <p class="text-xs tone-muted mb-3">{{ __('نرسل طلب POST موقعا إلى نظامك عند وقوع الحدث، ونعيد المحاولة تلقائيا عند الفشل. تتوقف نقطة الاستقبال بعد فشل متكرر وتعيد تفعيلها من هنا.') }}</p>
        @forelse($endpoints as $ep)
            @php($last = $lastDelivery[$ep->id] ?? null)
            <div class="border rounded p-3 mb-3">
                <div class="flex flex-wrap justify-between gap-2">
                    <div dir="ltr" class="font-mono text-sm break-all">{{ $ep->url }}</div>
                    <div class="text-sm">
                        @if($ep->active)<span class="text-green-700">{{ __('فعالة') }}</span>
                        @else<span class="text-red-700">{{ __('متوقفة') }}</span> @if($ep->disabled_reason)<span class="text-xs">({{ $ep->disabled_reason }})</span>@endif
                        @endif
                        @if($ep->consecutive_failures)<span class="text-xs text-amber-700">· {{ __('إخفاقات متتالية') }}: {{ $ep->consecutive_failures }}</span>@endif
                        @if($last)<span class="text-xs tone-muted">· {{ __('آخر إرسال') }}: {{ $last->event }} — {{ $last->status }} {{ $last->response_code }} ({{ $last->created_at?->diffForHumans() }})</span>@endif
                    </div>
                </div>
                <form method="POST" action="{{ route('facility.integrations.webhooks.update', $ep->id) }}" class="mt-2">
                    @csrf @method('PUT')
                    <div class="grid md:grid-cols-4 gap-1">
                        @foreach(\App\Models\Integration\WebhookEndpoint::EVENTS as $ev => [$ar, $en])
                            <label class="text-xs"><input type="checkbox" name="events[]" value="{{ $ev }}" @checked($ep->listensTo($ev))> {{ $isAr ? $ar : $en }} <span dir="ltr" class="tone-muted">{{ $ev }}</span></label>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap gap-3 mt-2 text-sm">
                        <button class="text-blue-700">{{ __('حفظ الأحداث') }}</button>
                        <button name="active" value="{{ $ep->active ? 0 : 1 }}" class="{{ $ep->active ? 'text-amber-700' : 'text-green-700' }}">{{ $ep->active ? __('إيقاف') : __('إعادة التفعيل') }}</button>
                    </div>
                </form>
                <div class="flex gap-3 mt-2 text-sm">
                    <form method="POST" action="{{ route('facility.integrations.webhooks.rotate', $ep->id) }}" onsubmit="return confirm('{{ __('سيتوقف التحقق بالمفتاح القديم فورا. متابعة؟') }}')">@csrf<button class="text-gray-700">{{ __('تغيير مفتاح التوقيع') }}</button></form>
                    <form method="POST" action="{{ route('facility.integrations.webhooks.destroy', $ep->id) }}" onsubmit="return confirm('{{ __('حذف نقطة الاستقبال وسجل إرسالها؟') }}')">@csrf @method('DELETE')<button class="text-red-700">{{ __('حذف') }}</button></form>
                </div>
            </div>
        @empty
            <p class="text-sm tone-muted mb-3">{{ __('لا توجد نقاط استقبال بعد.') }}</p>
        @endforelse

        <form method="POST" action="{{ route('facility.integrations.webhooks.store') }}" class="mt-4 border-t pt-4">
            @csrf
            <h3 class="font-bold mb-2">{{ __('نقطة استقبال جديدة') }}</h3>
            <input name="url" type="url" required placeholder="https://erp.example.com/webhooks/madar" value="{{ old('url') }}" dir="ltr" class="w-full border rounded px-2 py-1 mb-2">
            <div class="grid md:grid-cols-4 gap-1 mb-2">
                @foreach(\App\Models\Integration\WebhookEndpoint::EVENTS as $ev => [$ar, $en])
                    <label class="text-xs"><input type="checkbox" name="events[]" value="{{ $ev }}" @checked(in_array($ev, old('events', []), true))> {{ $isAr ? $ar : $en }} <span dir="ltr" class="tone-muted">{{ $ev }}</span></label>
                @endforeach
            </div>
            <button class="px-4 py-2 rounded bg-blue-600 text-white">{{ __('إضافة') }}</button>
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('سجل الإرسال (آخر 50)') }}</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b"><th class="text-start py-2">#</th><th class="text-start">{{ __('الحدث') }}</th><th class="text-start">{{ __('الوجهة') }}</th><th class="text-start">{{ __('الحالة') }}</th><th class="text-start">{{ __('المحاولات') }}</th><th class="text-start">{{ __('الرد') }}</th><th class="text-start">{{ __('الوقت') }}</th><th></th></tr></thead>
            <tbody>
            @forelse($deliveries as $d)
                <tr class="border-b">
                    <td class="py-2">{{ $d->id }}</td>
                    <td dir="ltr">{{ $d->event }}</td>
                    <td dir="ltr" class="text-xs break-all">{{ \Illuminate\Support\Str::limit($d->endpoint?->url, 40) }}</td>
                    <td>
                        @switch($d->status)
                            @case('succeeded')<span class="text-green-700">{{ __('وصل') }}</span>@break
                            @case('failed')<span class="text-red-700">{{ __('فشل') }}</span>@break
                            @default<span class="text-amber-700">{{ __('قيد المحاولة') }}</span>
                        @endswitch
                    </td>
                    <td>{{ $d->attempts }}</td>
                    <td class="text-xs" dir="ltr">{{ $d->response_code ?? '' }} {{ \Illuminate\Support\Str::limit($d->error, 60) }}</td>
                    <td class="text-xs">{{ $d->created_at?->format('Y-m-d H:i') }}</td>
                    <td><form method="POST" action="{{ route('facility.integrations.deliveries.resend', $d->id) }}">@csrf<button class="text-blue-700 text-xs">{{ __('إعادة الإرسال') }}</button></form></td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-3 tone-muted">{{ __('لم يرسل أي حدث بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
    @endif

    @if($tab === 'connections')
        @foreach($groups as $category => $providers)
            <h2 class="font-bold mt-4 mb-2">{{ $isAr ? (\App\Integrations\Contracts\IntegrationProvider::CATEGORIES[$category][0] ?? $category) : (\App\Integrations\Contracts\IntegrationProvider::CATEGORIES[$category][1] ?? $category) }}</h2>
            <div class="grid md:grid-cols-3 gap-3">
                @foreach($providers as $p)
                    @php($c = $connections[$p->key()] ?? null)
                    <a href="{{ route('facility.integrations.connections.show', $p->key()) }}" class="block bg-white rounded-lg shadow-sm p-4 border hover:border-blue-400">
                        <div class="flex justify-between gap-2">
                            <div class="font-bold">{{ $p->name()[$isAr ? 'ar' : 'en'] }}</div>
                            @if($p->availability() !== 'available')
                                <span class="text-xs px-2 rounded bg-gray-100">{{ __('قريبا') }}</span>
                            @elseif(!$c)
                                <span class="text-xs px-2 rounded bg-gray-100">{{ __('غير مربوط') }}</span>
                            @elseif($c->status === 'connected')
                                <span class="text-xs px-2 rounded bg-green-100 text-green-800">{{ __('متصل') }}</span>
                            @elseif($c->status === 'error')
                                <span class="text-xs px-2 rounded bg-red-100 text-red-800">{{ __('خطأ') }}</span>
                            @elseif($c->status === 'disabled')
                                <span class="text-xs px-2 rounded bg-gray-200">{{ __('موقوف') }}</span>
                            @else
                                <span class="text-xs px-2 rounded bg-amber-100 text-amber-800">{{ __('بحاجة لاختبار') }}</span>
                            @endif
                        </div>
                        <p class="text-xs tone-muted mt-1">{{ $p->description()[$isAr ? 'ar' : 'en'] }}</p>
                        @if($c?->last_checked_at)<p class="text-xs mt-2">{{ __('آخر فحص') }}: {{ $c->last_checked_at->diffForHumans() }}</p>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
    @endif

    @if($tab === 'logs')
        @php($source = $filters['source'] ?? 'api')
        <form method="GET" action="{{ route('facility.integrations.index') }}" class="bg-white rounded-lg shadow-sm p-4 mb-4 grid md:grid-cols-7 gap-2 text-sm">
            <input type="hidden" name="tab" value="logs">
            <select name="source" class="border rounded px-2 py-1">
                <option value="api" @selected($source === 'api')>{{ __('استدعاءات الواجهة البرمجية') }}</option>
                <option value="integrations" @selected($source === 'integrations')>{{ __('الخدمات الخارجية') }}</option>
            </select>
            @if($source === 'api')
                <select name="key" class="border rounded px-2 py-1"><option value="">{{ __('كل المفاتيح') }}</option>@foreach($keys as $k)<option value="{{ $k->id }}" @selected(($filters['key'] ?? null) == $k->id)>{{ $k->name }}</option>@endforeach</select>
                <input name="route" value="{{ $filters['route'] ?? '' }}" placeholder="{{ __('المسار (مثل invoices)') }}" class="border rounded px-2 py-1" dir="ltr">
                <select name="status" class="border rounded px-2 py-1"><option value="">{{ __('كل الحالات') }}</option>@foreach(['2xx', '4xx', '5xx', '429'] as $s)<option @selected(($filters['status'] ?? null) === $s)>{{ $s }}</option>@endforeach</select>
            @else
                <select name="provider" class="border rounded px-2 py-1"><option value="">{{ __('كل الخدمات') }}</option>@foreach($providers as $k => $p)<option value="{{ $k }}" @selected(($filters['provider'] ?? null) === $k)>{{ $p->name()[$isAr ? 'ar' : 'en'] }}</option>@endforeach</select>
                <select name="status" class="border rounded px-2 py-1"><option value="">{{ __('كل الحالات') }}</option><option value="ok" @selected(($filters['status'] ?? null) === 'ok')>{{ __('نجاح') }}</option><option value="error" @selected(($filters['status'] ?? null) === 'error')>{{ __('خطأ') }}</option></select>
                <span></span>
            @endif
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="border rounded px-2 py-1">
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="border rounded px-2 py-1">
            <button class="px-3 py-1 rounded bg-blue-600 text-white md:col-span-7 md:w-32">{{ __('تصفية') }}</button>
        </form>
        <div class="bg-white rounded-lg shadow-sm p-4 overflow-x-auto">
            <table class="w-full text-sm">
                @if($source === 'api')
                    <thead><tr class="border-b"><th class="text-start py-2">{{ __('الوقت') }}</th><th class="text-start">{{ __('المفتاح') }}</th><th class="text-start">{{ __('الطلب') }}</th><th class="text-start">{{ __('الحالة') }}</th><th class="text-start">ms</th><th class="text-start">IP</th></tr></thead>
                    <tbody>
                    @php($keyNames = $keys->pluck('name', 'id'))
                    @forelse($logs as $l)
                        <tr class="border-b"><td class="py-1 text-xs">{{ $l->created_at?->format('Y-m-d H:i:s') }}</td><td class="text-xs">{{ $keyNames[$l->api_key_id] ?? '—' }}</td><td dir="ltr" class="text-xs">{{ $l->method }} /{{ $l->route }}</td><td class="{{ $l->status >= 400 ? 'text-red-700' : 'text-green-700' }}">{{ $l->status }}</td><td>{{ $l->duration_ms }}</td><td dir="ltr" class="text-xs">{{ $l->ip }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="py-3 tone-muted">{{ __('لا توجد سجلات.') }}</td></tr>
                    @endforelse
                    </tbody>
                @else
                    <thead><tr class="border-b"><th class="text-start py-2">{{ __('الوقت') }}</th><th class="text-start">{{ __('الخدمة') }}</th><th class="text-start">{{ __('العملية') }}</th><th class="text-start">{{ __('الحالة') }}</th><th class="text-start">HTTP</th><th class="text-start">ms</th><th class="text-start">{{ __('الخطأ') }}</th></tr></thead>
                    <tbody>
                    @forelse($logs as $l)
                        <tr class="border-b"><td class="py-1 text-xs">{{ $l->created_at?->format('Y-m-d H:i:s') }}</td><td class="text-xs">{{ isset($providers[$l->provider]) ? $providers[$l->provider]->name()[$isAr ? 'ar' : 'en'] : $l->provider }}</td><td dir="ltr" class="text-xs">{{ $l->action }}</td><td class="{{ $l->status === 'ok' ? 'text-green-700' : 'text-red-700' }}">{{ $l->status }}</td><td>{{ $l->http_code }}</td><td>{{ $l->duration_ms }}</td><td dir="ltr" class="text-xs">{{ \Illuminate\Support\Str::limit($l->error, 80) }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="py-3 tone-muted">{{ __('لا توجد سجلات.') }}</td></tr>
                    @endforelse
                    </tbody>
                @endif
            </table>
            <div class="mt-3">{{ $logs->links() }}</div>
        </div>
    @endif
</div>
@endsection
