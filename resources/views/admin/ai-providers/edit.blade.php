@extends('admin.layouts.app')

@section('title', __('مزودو الذكاء الاصطناعي'))

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="fas fa-robot me-2"></i>{{ __('مزودو الذكاء الاصطناعي') }}</h4>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger" style="word-break:break-word">{{ session('error') }}</div>@endif

    <div class="alert alert-info small">
        {{ __('كل ميزات الذكاء في المنصة (المساعد في لوحة الشركات، محادثة الاستثمار، وصف العقار، الاستخراج من الصوت والمستندات، الوسيط الذكي، دراسة الأرض) تستخدم المزود الأساسي. إذا فشل وكان التحويل التلقائي مفعلا، تنتقل للمزود التالي الجاهز.') }}
        <div class="mt-1"><strong>{{ __('ترتيب الاستخدام الآن:') }}</strong>
            @forelse($order as $i => $p)
                <span class="badge bg-primary">{{ $i + 1 }}. {{ $providers[$p]['label'] }}</span>
            @empty
                <span class="badge bg-danger">{{ __('لا يوجد مزود جاهز — أضف مفتاحا واحدا على الأقل') }}</span>
            @endforelse
        </div>
    </div>

    <form method="POST" action="{{ route('admin.ai-providers.update') }}" autocomplete="off">
        @csrf
        <div class="card mb-3">
            <div class="card-body row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label fw-bold">{{ __('المزود الأساسي') }}</label>
                    <select name="primary" class="form-select">
                        @foreach($providers as $key => $p)
                            <option value="{{ $key }}" @selected($primary === $key)>{{ $p['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-7">
                    <input type="hidden" name="fallback" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="fallback" value="1" id="aiFallback" @checked($fallback)>
                        <label class="form-check-label" for="aiFallback">{{ __('التحويل التلقائي لمزود آخر عند فشل الأساسي') }}</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            @foreach($providers as $key => $p)
            <div class="col-lg-4">
                <div class="card h-100 {{ $primary === $key ? 'border-primary' : '' }}">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>{{ $p['label'] }}</strong>
                        @if($p['has_key'] && $p['enabled'])
                            <span class="badge bg-success">{{ __('جاهز') }}</span>
                        @elseif(! $p['has_key'])
                            <span class="badge bg-secondary">{{ __('بدون مفتاح') }}</span>
                        @else
                            <span class="badge bg-warning text-dark">{{ __('موقوف') }}</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <input type="hidden" name="providers[{{ $key }}][enabled]" value="0">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" name="providers[{{ $key }}][enabled]" value="1" id="en_{{ $key }}" @checked($p['enabled'])>
                            <label class="form-check-label" for="en_{{ $key }}">{{ __('مفعل') }}</label>
                        </div>

                        <label class="form-label">{{ __('مفتاح API') }}</label>
                        <input type="password" name="providers[{{ $key }}][api_key]" class="form-control" placeholder="{{ $p['has_key'] ? __('محفوظ').' '.$p['key_hint'].' — '.__('اتركه فارغا للإبقاء عليه') : __('الصق المفتاح هنا') }}" autocomplete="new-password">
                        <div class="form-text">
                            @if($p['key_source'] === 'env') {{ __('المفتاح الحالي من ملف .env') }}
                            @elseif($p['key_source'] === 'admin') {{ __('المفتاح محفوظ مشفرا من هذه الصفحة') }}
                            @endif
                        </div>
                        @if($p['key_source'] === 'admin')
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" name="providers[{{ $key }}][clear_key]" value="1" id="clr_{{ $key }}">
                                <label class="form-check-label small" for="clr_{{ $key }}">{{ __('حذف المفتاح المحفوظ هنا') }}</label>
                            </div>
                        @endif

                        <label class="form-label mt-3">{{ __('النموذج') }}</label>
                        <input type="text" name="providers[{{ $key }}][model]" class="form-control" dir="ltr" value="{{ $p['model_input'] }}" placeholder="{{ $p['model'] }}">
                        <div class="form-text">{{ __('المستخدم الآن:') }} <code>{{ $p['model'] }}</code></div>
                    </div>
                    <div class="card-footer bg-transparent">
                        <button type="submit" form="aiTest_{{ $key }}" class="btn btn-sm btn-outline-secondary" @disabled(! $p['has_key'])>
                            <i class="fas fa-vial me-1"></i>{{ __('اختبار الاتصال') }}
                        </button>
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <div class="mt-3">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>{{ __('حفظ') }}</button>
        </div>
    </form>

    @foreach($providers as $key => $p)
        <form id="aiTest_{{ $key }}" method="POST" action="{{ route('admin.ai-providers.test', $key) }}" class="d-none">@csrf</form>
    @endforeach
</div>
@endsection
