@extends('facility.layouts.app')

@section('title', __('الأمان وتسجيل الدخول'))

@section('content')
<div class="container mx-auto px-4 my-8 max-w-5xl space-y-6">
    <div class="flex justify-between items-center">
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ __('الأمان وتسجيل الدخول') }}</h1>
            <p class="text-sm text-gray-500">{{ __('التحقق الثنائي لفريق العمل، والدخول الموحد بحسابات الشركة (Microsoft Entra ID أو Google Workspace).') }}</p>
        </div>
        <a href="{{ route('two-factor.setup') }}" class="text-sm bg-gray-100 hover:bg-gray-200 rounded-lg px-4 py-2">{{ __('تحققي الثنائي الشخصي') }}</a>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('facility.security.update') }}" class="space-y-6">
        @csrf
        <div class="bg-white rounded-lg shadow p-5">
            <h2 class="font-semibold text-gray-800 mb-3">{{ __('التحقق الثنائي') }}</h2>
            <label class="flex items-start gap-3">
                <input type="checkbox" name="require_two_factor" value="1" class="mt-1" @checked(old('require_two_factor', $settings->require_two_factor))>
                <span>{{ __('إلزام كل أعضاء الفريق بالتحقق الثنائي') }}
                    <span class="block text-xs text-gray-500">{{ __('من لم يفعله يطلب منه إعداده عند دخوله التالي قبل أي شيء آخر.') }}</span></span>
            </label>
        </div>

        <div class="bg-white rounded-lg shadow p-5 space-y-4" x-data="{ p: '{{ old('sso_provider', $settings->sso_provider ?? 'entra') }}' }">
            <h2 class="font-semibold text-gray-800">{{ __('الدخول الموحد (SSO)') }}</h2>
            <div class="bg-blue-50 border border-blue-100 rounded-lg p-3 text-xs text-blue-900 space-y-1">
                <p>{{ __('سجل تطبيقا لدى مزود الهوية لشركتك وضع فيه رابط الرجوع التالي:') }}</p>
                <code dir="ltr" class="block bg-white rounded px-2 py-1 select-all">{{ $callbackUrl }}</code>
                <p>{{ __('Microsoft: بوابة Entra ← App registrations ← New registration (Web). Google: Google Cloud Console ← Credentials ← OAuth client ID (Web application، نوع Internal).') }}</p>
                <p>{{ __('رابط دخول مباشر لشركتك:') }} <code dir="ltr" class="select-all">{{ $directUrl }}</code></p>
            </div>
            <div class="grid md:grid-cols-2 gap-4 text-sm">
                <label>{{ __('المزود') }}
                    <select name="sso_provider" x-model="p" class="mt-1 w-full border rounded-lg px-2 py-2">
                        @foreach(\App\Models\Security\FacilitySecuritySetting::PROVIDERS as $k => $name)
                            <option value="{{ $k }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label x-show="p !== 'oidc'"><span x-text="p === 'google' ? '{{ __('نطاق Google Workspace') }}' : '{{ __('معرف المستأجر (Directory / Tenant ID)') }}'">{{ __('معرف المستأجر (Entra) أو نطاق Google Workspace') }}</span>
                    <input name="sso_tenant" value="{{ old('sso_tenant', $settings->sso_tenant) }}" dir="ltr" class="mt-1 w-full border rounded-lg px-2 py-2" placeholder="Entra: xxxxxxxx-xxxx-…  /  Google: company.com">
                </label>
                <label x-show="p === 'oidc'">{{ __('رابط المصدر (Issuer)') }}
                    <input name="sso_issuer" value="{{ old('sso_issuer', $settings->sso_issuer) }}" dir="ltr" class="mt-1 w-full border rounded-lg px-2 py-2" placeholder="https://id.company.com">
                </label>
                <label>{{ __('معرف التطبيق (Client ID)') }}
                    <input name="sso_client_id" value="{{ old('sso_client_id', $settings->sso_client_id) }}" dir="ltr" class="mt-1 w-full border rounded-lg px-2 py-2">
                </label>
                <label>{{ __('سر التطبيق (Client secret)') }}
                    <input type="password" name="sso_client_secret" autocomplete="new-password" dir="ltr" class="mt-1 w-full border rounded-lg px-2 py-2"
                           placeholder="{{ $settings->sso_client_secret ? __('محفوظ — اتركه فارغا للإبقاء عليه') : '' }}">
                </label>
                <label class="md:col-span-2">{{ __('نطاقات بريد الشركة') }}
                    <input name="sso_domains" value="{{ old('sso_domains', implode(', ', $settings->sso_domains ?? [])) }}" dir="ltr" class="mt-1 w-full border rounded-lg px-2 py-2" placeholder="company.com, company.sa">
                    <span class="text-xs text-gray-500">{{ __('يربط الحساب أول مرة بعضو في فريقك له نفس البريد الموثق فقط، ولا تنشأ حسابات جديدة.') }}</span>
                </label>
            </div>
            <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="sso_satisfies_two_factor" value="1" @checked(old('sso_satisfies_two_factor', $settings->sso_satisfies_two_factor ?? true))>
                {{ __('الدخول الموحد يغني عن رمز التحقق الثنائي (المزود يطبق MFA الخاص به)') }}</label>
            <label class="flex items-center gap-3 text-sm font-medium"><input type="checkbox" name="sso_enabled" value="1" @checked(old('sso_enabled', $settings->sso_enabled))>
                {{ __('تفعيل الدخول الموحد') }}</label>
        </div>

        <div class="flex gap-2">
            <button class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-5 py-2">{{ __('حفظ') }}</button>
        </div>
    </form>
    @if($settings->exists && $settings->issuer())
        <form method="POST" action="{{ route('facility.security.test') }}">@csrf
            <button class="text-sm bg-gray-100 hover:bg-gray-200 rounded-lg px-4 py-2">{{ __('اختبار الاتصال بالمزود') }}</button>
        </form>
    @endif

    <div class="bg-white rounded-lg shadow overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-4 py-2 text-right">{{ __('العضو') }}</th><th class="px-4 py-2 text-right">{{ __('التحقق الثنائي') }}</th>
                <th class="px-4 py-2 text-right">{{ __('الدخول الموحد') }}</th><th></th>
            </tr></thead>
            <tbody>
            @foreach($members as $m)
                <tr class="border-t">
                    <td class="px-4 py-2">{{ $m->name }} <span class="text-xs text-gray-500" dir="ltr">{{ $m->email }}</span></td>
                    <td class="px-4 py-2">{!! $m->confirmed_at ? '<span class="text-green-700">'.e(__('مفعل')).'</span>' : '<span class="text-gray-400">'.e(__('غير مفعل')).'</span>' !!}</td>
                    <td class="px-4 py-2">{{ $linked->has($m->id) ? __('مربوط') . ($linked[$m->id] ? ' · ' . \Illuminate\Support\Carbon::parse($linked[$m->id])->format('Y-m-d') : '') : '—' }}</td>
                    <td class="px-4 py-2">
                        @if($linked->has($m->id))
                            <form method="POST" action="{{ route('facility.security.unlink', $m->id) }}">@csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">{{ __('فك الربط') }}</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
