{{-- Extra controls on a company connection page: OAuth sign-in, accounting import, cloud sync. Params: $provider, $connection --}}
@php
    $creds = (array) ($connection?->credentials ?? []);
    $oauth = $provider instanceof \App\Integrations\Contracts\UsesOAuth;
    $linked = \App\Integrations\Support\OAuthTokens::connected($connection);
    $entities = \App\Support\DataImport\DataImporter::entities();
@endphp
@if($connection && ($oauth || $provider instanceof \App\Integrations\Contracts\AccountingSource || $provider instanceof \App\Integrations\Contracts\CloudDrive))
<div class="bg-white rounded-lg shadow-sm p-5 space-y-4">
    @if($oauth)
    <div>
        <h2 class="font-bold mb-1">{{ __('ربط الحساب') }}</h2>
        <p class="text-xs text-gray-500 mb-2">{{ __('عنوان الرجوع الذي تضيفه في إعدادات التطبيق لدى الخدمة:') }} <code dir="ltr" class="bg-gray-100 px-1 rounded">{{ \App\Http\Controllers\Facility\IntegrationConnectController::redirectUri() }}</code></p>
        <div class="flex flex-wrap items-center gap-2">
            @if($linked)
                <span class="text-sm text-green-700"><i class="fas fa-link"></i> {{ __('مربوط') }}
                    @foreach(['account', 'tenant_name', 'organization_name', 'realm_id'] as $k)@if(filled($creds['oauth_' . $k] ?? null)) — <span dir="ltr">{{ $creds['oauth_' . $k] }}</span>@break @endif @endforeach
                </span>
                <form method="POST" action="{{ route('facility.integrations.oauth.disconnect', $provider->key()) }}">@csrf<button class="px-3 py-1.5 rounded border text-sm">{{ __('فصل') }}</button></form>
            @endif
            <form method="POST" action="{{ route('facility.integrations.oauth.connect', $provider->key()) }}">@csrf
                <button class="px-4 py-2 rounded bg-blue-600 text-white text-sm">{{ $linked ? __('إعادة الربط') : __('ربط الحساب') }}</button>
            </form>
        </div>
    </div>
    @endif

    @if($provider instanceof \App\Integrations\Contracts\AccountingSource && $provider->importable())
    <div>
        <h2 class="font-bold mb-1">{{ __('استيراد إلى معالج الترحيل') }}</h2>
        <p class="text-xs text-gray-500 mb-2">{{ __('تجلب البيانات وتظهر في تقرير التحقق، ولا يحفظ شيء حتى تضغط "استيراد" هناك. تستطيع التراجع عن الدفعة لاحقا.') }}</p>
        <div class="flex flex-wrap gap-2">
            @foreach($provider->importable() as $e)
                <form method="POST" action="{{ route('facility.integrations.import', [$provider->key(), $e]) }}">@csrf
                    <button class="px-3 py-1.5 rounded border text-sm hover:bg-gray-50">{{ isset($entities[$e]) ? $entities[$e]->label() : $e }}</button>
                </form>
            @endforeach
        </div>
    </div>
    @endif

    @if($provider instanceof \App\Integrations\Contracts\CloudDrive)
    <div>
        <h2 class="font-bold mb-1">{{ __('المزامنة والنسخ الاحتياطي') }}</h2>
        <p class="text-xs text-gray-500 mb-2">{{ __('يعمل في الخلفية: مجلد لكل مشروع لمستنداته، ونسخة كاملة من بيانات الشركة في مجلد Backups.') }}
            @if($connection->last_sync_at) — {{ __('آخر تشغيل') }}: {{ $connection->last_sync_at->format('Y-m-d H:i') }} @endif</p>
        <div class="flex flex-wrap gap-2">
            @foreach(['documents' => __('مزامنة مستندات المشاريع'), 'backup' => __('نسخة احتياطية الآن')] as $what => $label)
                <form method="POST" action="{{ route('facility.integrations.cloud-sync', $provider->key()) }}">@csrf
                    <input type="hidden" name="what" value="{{ $what }}">
                    <button class="px-3 py-1.5 rounded border text-sm hover:bg-gray-50" @disabled(!$linked)>{{ $label }}</button>
                </form>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endif
