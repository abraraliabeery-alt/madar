@extends('facility.layouts.app')

@section('title', __('دليل المطورين — الربط البرمجي'))

@section('content')
<div class="container mx-auto px-4 py-6 max-w-5xl">
    <div class="mb-6 flex flex-wrap justify-between items-center gap-2">
        <h1 class="text-2xl font-bold">{{ __('دليل المطورين — Integration API v1') }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('integration.v1.openapi') }}" class="px-3 py-2 rounded border" dir="ltr">openapi.yaml</a>
            <a href="{{ route('facility.integrations.index') }}" class="px-3 py-2 rounded border">{{ __('المفاتيح والإشعارات') }}</a>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
        <h2 class="font-bold mb-2">{{ __('البداية') }}</h2>
        <p class="text-sm mb-2">{{ __('العنوان الأساسي') }}: <code dir="ltr">{{ $baseUrl }}</code></p>
        <pre class="bg-gray-50 p-3 rounded text-xs overflow-x-auto" dir="ltr">curl -H "Authorization: Bearer mdr_xxxxxxxx_..." {{ $baseUrl }}/me
curl -H "Authorization: Bearer mdr_..." "{{ $baseUrl }}/invoices?updated_since=2026-01-01T00:00:00Z&limit=200"</pre>
        <ul class="list-disc ms-5 text-sm mt-3 space-y-1">
            <li>{{ __('كل مفتاح يرى بيانات منشأته فقط، وأي سجل من منشأة أخرى يرجع 404.') }}</li>
            <li>{{ __('الترقيم بالمؤشر: خذ meta.next_cursor وأرسله في cursor للصفحة التالية. مع updated_since تحصل على مزامنة تزايدية.') }}</li>
            <li>{{ __('أرسل الترويسة Idempotency-Key مع كل POST؛ إعادة الطلب بنفس المفتاح ترجع الرد الأول ولا تنشئ سجلا مكررا.') }}</li>
            <li>{{ __('الأخطاء دائما بالشكل') }} <code dir="ltr">{"error": {"code", "message", "details"}}</code>. {{ __('رسائل عربية مع') }} <code dir="ltr">Accept-Language: ar</code>.</li>
            <li>{{ __('حد الطلبات لكل مفتاح (افتراضيا 120 في الدقيقة)؛ عند تجاوزه يرجع 429 مع Retry-After.') }}</li>
        </ul>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
        <h2 class="font-bold mb-2">{{ __('الصلاحيات') }}</h2>
        <table class="w-full text-sm">
            @foreach($scopes as $s => [$ar, $en])
                <tr class="border-b"><td class="py-1" dir="ltr"><code>{{ $s }}</code></td><td>{{ __($ar) }}</td></tr>
            @endforeach
        </table>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
        <h2 class="font-bold mb-2">{{ __('النقاط المتاحة') }}</h2>
        <table class="w-full text-sm" dir="ltr">
            @foreach([
                ['GET', '/me', '—'], ['GET', '/invoices', 'invoices:read'], ['GET', '/invoices/{id}', 'invoices:read'], ['POST', '/invoices', 'invoices:write'],
                ['GET', '/payments', 'payments:read'], ['GET', '/payments/{id}', 'payments:read'], ['POST', '/payments', 'payments:write'],
                ['GET', '/customers', 'customers:read'], ['GET', '/customers/{id}', 'customers:read'],
                ['GET', '/suppliers', 'suppliers:read'], ['GET', '/suppliers/{id}', 'suppliers:read'],
                ['GET', '/projects', 'projects:read'], ['GET', '/projects/{id}', 'projects:read'],
                ['GET', '/payment-certificates', 'certificates:read'], ['GET', '/payment-certificates/{id}', 'certificates:read'],
                ['GET', '/journal-entries', 'journals:read'], ['GET', '/journal-entries/{id}', 'journals:read'],
                ['GET', '/accounts', 'accounts:read'], ['GET', '/employees', 'employees:read'], ['GET', '/employees/{id}', 'employees:read'],
            ] as [$m, $p, $s])
                <tr class="border-b"><td class="py-1 font-bold">{{ $m }}</td><td><code>{{ $p }}</code></td><td><code>{{ $s }}</code></td></tr>
            @endforeach
        </table>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
        <h2 class="font-bold mb-2">{{ __('الإشعارات الآلية (Webhooks)') }}</h2>
        <p class="text-sm mb-2">{{ __('الأحداث') }}:</p>
        <ul class="list-disc ms-5 text-sm mb-3">
            @foreach($events as $e => [$ar, $en])<li><code dir="ltr">{{ $e }}</code> — {{ __($ar) }}</li>@endforeach
        </ul>
        <p class="text-sm mb-2">{{ __('تحقق من التوقيع قبل قبول الإشعار، وتجاهل الأحداث المكررة بالمعرف X-Madar-Delivery:') }}</p>
        <pre class="bg-gray-50 p-3 rounded text-xs overflow-x-auto" dir="ltr">// PHP
[$t, $v1] = sscanf($_SERVER['HTTP_X_MADAR_SIGNATURE'], 't=%d,v1=%s');
$expected = hash_hmac('sha256', $t . '.' . file_get_contents('php://input'), $secret);
if (!hash_equals($expected, $v1) || abs(time() - $t) > 300) { http_response_code(400); exit; }

// Node.js
const [t, v1] = req.get('X-Madar-Signature').match(/t=(\d+),v1=([a-f0-9]+)/).slice(1);
const expected = crypto.createHmac('sha256', secret).update(`${t}.${rawBody}`).digest('hex');
if (!crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(v1))) return res.sendStatus(400);</pre>
        <p class="text-xs tone-muted mt-2">{{ __('رد بـ 2xx خلال 15 ثانية. عند الفشل نعيد المحاولة بعد 30ث، 2د، 10د، 30د، 2س، 6س، 12س، وتتوقف النقطة بعد 15 فشلا متتاليا.') }}</p>
    </div>
</div>
@endsection
