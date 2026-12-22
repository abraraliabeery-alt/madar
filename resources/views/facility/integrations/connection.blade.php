@extends('facility.layouts.app')

@php($isAr = app()->getLocale() === 'ar')
@section('title', $provider->name()[app()->getLocale() === 'ar' ? 'ar' : 'en'])

@section('content')
<div class="container mx-auto px-4 py-6 max-w-4xl">
    <a href="{{ route('facility.integrations.index', ['tab' => 'connections']) }}" class="text-sm text-blue-700">← {{ __('الخدمات الخارجية') }}</a>
    <div class="flex flex-wrap justify-between items-start gap-3 mt-2 mb-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $provider->name()[$isAr ? 'ar' : 'en'] }}</h1>
            <p class="text-sm tone-muted">{{ $provider->description()[$isAr ? 'ar' : 'en'] }}</p>
            @if($provider->docsUrl())<a href="{{ $provider->docsUrl() }}" target="_blank" rel="noopener" class="text-xs text-blue-700" dir="ltr">{{ $provider->docsUrl() }}</a>@endif
        </div>
        @if($connection)
            <div class="text-sm text-end">
                <div>{{ __('الحالة') }}: <strong>{{ ['connected' => __('متصل'), 'error' => __('خطأ'), 'disabled' => __('موقوف'), 'not_configured' => __('بحاجة لاختبار')][$connection->status] ?? $connection->status }}</strong></div>
                @if($connection->last_checked_at)
                    <div class="text-xs">{{ __('آخر فحص') }}: {{ $connection->last_checked_at->format('Y-m-d H:i') }} — <span dir="ltr">{{ $connection->last_check_result['message'] ?? '' }}</span></div>
                @endif
            </div>
        @endif
    </div>

    @if(session('success'))<div class="mb-4 p-3 rounded bg-green-50 text-green-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded bg-red-50 text-red-800" dir="auto">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded bg-red-50 text-red-800">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @if($provider->availability() !== 'available')
        <div class="bg-white rounded-lg shadow-sm p-5">{{ __('هذا التكامل قيد التطوير وسيتاح قريبا.') }}</div>
    @else
        <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
            @if(count($provider->credentialSchema()))
                <form method="POST" action="{{ route('facility.integrations.connections.save', $provider->key()) }}">
                    @csrf @method('PUT')
                    <div class="grid md:grid-cols-2 gap-3">
                        @foreach($provider->credentialSchema() as $field)
                            <div>
                                <label class="text-sm">{{ $isAr ? $field->labelAr : $field->labelEn }} @if($field->required)<span class="text-red-600">*</span>@endif</label>
                                @if($field->type === 'select')
                                    <select name="{{ $field->name }}" class="w-full border rounded px-2 py-1">
                                        @foreach($field->options as $v => $label)<option value="{{ $v }}" @selected(old($field->name, $values[$field->name] ?? $field->default) == $v)>{{ $label }}</option>@endforeach
                                    </select>
                                @elseif($field->type === 'checkbox')
                                    <div><input type="hidden" name="{{ $field->name }}" value="0"><input type="checkbox" name="{{ $field->name }}" value="1" @checked(old($field->name, $values[$field->name] ?? $field->default))></div>
                                @elseif($field->secret)
                                    <input type="password" name="{{ $field->name }}" autocomplete="new-password" dir="ltr" class="w-full border rounded px-2 py-1"
                                           placeholder="{{ $masked[$field->name] ?? '' }}">
                                    @if(!empty($masked[$field->name]))<p class="text-xs tone-muted">{{ __('محفوظ ومشفر. اتركه فارغا للإبقاء عليه.') }}</p>@endif
                                @else
                                    <input type="{{ in_array($field->type, ['email', 'url', 'number'], true) ? $field->type : 'text' }}" name="{{ $field->name }}" dir="ltr"
                                           value="{{ old($field->name, $values[$field->name] ?? $field->default) }}" class="w-full border rounded px-2 py-1">
                                @endif
                                @if($field->help)<p class="text-xs tone-muted">{{ $field->help }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                    <button class="mt-4 px-4 py-2 rounded bg-blue-600 text-white">{{ __('حفظ') }}</button>
                </form>
            @else
                <p class="text-sm">{{ __('لا يحتاج هذا التكامل بيانات دخول. يفحص من بيانات المنشأة المسجلة.') }}</p>
                @if($provider->key() === 'mudad_wps' && Route::has('facility.payroll.wps-settings'))
                    <a href="{{ route('facility.payroll.wps-settings') }}" class="text-blue-700 text-sm">{{ __('إعدادات حماية الأجور') }} ←</a>
                @endif
            @endif
        </div>

        <div class="flex flex-wrap gap-3 mb-6">
            <form method="POST" action="{{ route('facility.integrations.connections.test', $provider->key()) }}">@csrf<button class="px-4 py-2 rounded border">{{ __('اختبار الاتصال') }}</button></form>
            @if($connection)
                <form method="POST" action="{{ route('facility.integrations.connections.toggle', $provider->key()) }}">@csrf
                    <input type="hidden" name="enabled" value="{{ $connection->enabled ? 0 : 1 }}">
                    <button class="px-4 py-2 rounded border">{{ $connection->enabled ? __('إيقاف التكامل') : __('تفعيل التكامل') }}</button>
                </form>
                @if($provider instanceof \App\Integrations\Contracts\HasActions)
                    @foreach($provider->actions() as $action => [$ar, $en])
                        <form method="POST" action="{{ route('facility.integrations.connections.action', [$provider->key(), $action]) }}" class="flex gap-1">@csrf
                            <input name="to" placeholder="{{ __('المستلم') }}" class="border rounded px-2 py-1 text-sm" dir="ltr">
                            <button class="px-3 py-2 rounded border text-sm">{{ $isAr ? $ar : $en }}</button>
                        </form>
                    @endforeach
                @endif
            @endif
        </div>

        @include('integrations.connection-extras')

        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold mb-2">{{ __('آخر العمليات') }}</h2>
            <table class="w-full text-sm">
                @forelse($logs as $l)
                    <tr class="border-b"><td class="py-1 text-xs">{{ $l->created_at?->format('Y-m-d H:i:s') }}</td><td dir="ltr" class="text-xs">{{ $l->action }}</td><td class="{{ $l->status === 'ok' ? 'text-green-700' : 'text-red-700' }}">{{ $l->status }}</td><td>{{ $l->http_code }}</td><td>{{ $l->duration_ms }} ms</td><td dir="ltr" class="text-xs">{{ \Illuminate\Support\Str::limit($l->error, 80) }}</td></tr>
                @empty
                    <tr><td class="py-2 tone-muted">{{ __('لا توجد عمليات بعد.') }}</td></tr>
                @endforelse
            </table>
        </div>
    @endif
</div>
@endsection
