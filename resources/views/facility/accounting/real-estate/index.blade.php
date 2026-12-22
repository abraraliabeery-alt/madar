@extends('facility.layouts.app')

@section('title', __('التطوير العقاري'))

@php
    $showGross = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.view');
    $fmt = fn ($v) => number_format((float) $v, 2);
    $statuses = \App\Models\ReProject::statusLabels();
    $methods = \App\Models\ReProject::revenueMethodLabels();
    $sum = fn ($k) => collect($rows)->sum($k);
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold">{{ __('التطوير العقاري') }}</h1>
            <p class="text-sm">{{ __('مشاريع التطوير كمخزون (معيار المحاسبة الدولي 2)، إيراد بيع الوحدات (المعيار الدولي للتقرير المالي 15)، حسابات ضمان وافي، تمويل المشاريع (معيار المحاسبة الدولي 23)، وضريبة التصرفات العقارية 5%.') }}</p>
        </div>
        <a href="{{ route('facility.accounting.real-estate.rett') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-file-invoice me-1"></i>{{ __('تقرير ضريبة التصرفات العقارية') }}</a>
    </div>

    @if(\App\Support\FacilityAccess::can(auth()->user(), 'accounting.edit'))
    <details class="bg-white rounded-lg shadow-sm p-4 mb-6 text-sm">
        <summary class="cursor-pointer font-semibold"><i class="fas fa-shield-halved me-1"></i>{{ __('ضمان الوحدات بعد التسليم') }}: {{ __('الهيكل') }} {{ $warrantyYears['structure'] }} · {{ __('التشطيبات والتركيبات') }} {{ $warrantyYears['finishes'] }} ({{ __('بالسنوات') }})</summary>
        <form method="POST" action="{{ route('facility.accounting.real-estate.warranty') }}" class="flex flex-wrap items-end gap-3 mt-3">
            @csrf
            <label class="flex flex-col"><span>{{ __('ضمان الهيكل (سنوات)') }}</span><input type="number" min="0" max="30" name="structure_years" value="{{ $warrantyYears['structure'] }}" required class="w-28"></label>
            <label class="flex flex-col"><span>{{ __('ضمان التشطيبات والتركيبات (سنوات)') }}</span><input type="number" min="0" max="30" name="finishes_years" value="{{ $warrantyYears['finishes'] }}" required class="w-28"></label>
            <button class="btn btn-primary btn-sm">{{ __('حفظ') }}</button>
            <span class="text-xs tone-muted w-full">{{ __('تحسب من تاريخ التسليم، وتظهر في طلبات الصيانة على الوحدات المسلمة.') }}</span>
        </form>
    </details>
    @endif

    {{-- inventory, recognised revenue, buyer advances, escrow and loans are accounting; sales staff see units, prices and sales --}}
    @if($showGross)
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('أراض للتطوير') }}</div><div class="text-xl font-bold">{{ $fmt($sum('land')) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('عقارات قيد التطوير') }}</div><div class="text-xl font-bold">{{ $fmt($sum('wip')) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('وحدات جاهزة للبيع') }}</div><div class="text-xl font-bold">{{ $fmt($sum('finished')) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('إيراد مثبت') }}</div><div class="text-xl font-bold">{{ $fmt($sum('revenue')) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('دفعات مقدمة من المشترين') }}</div><div class="text-xl font-bold">{{ $fmt($sum('contract_liability')) }}</div></div>
    </div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('المشروع') }}</th><th>{{ __('الحالة') }}</th>@if($showGross)<th>{{ __('الإيراد') }}</th>@endif<th>{{ __('الوحدات') }}</th><th>{{ __('متاحة') }}</th>@if($showGross)<th>{{ __('المخزون') }}</th>@endif<th>{{ __('قيمة الحجوزات') }}</th><th>{{ __('المحصل من الحجوزات') }}</th><th>{{ __('قيمة المبيعات') }}</th><th>{{ __('المحصل') }}</th>@if($showGross)<th>{{ __('الإيراد المثبت') }}</th><th>{{ __('مجمل الربح المثبت') }}</th><th>{{ __('حساب الضمان') }}</th>@endif</tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php $p = $r['project']; @endphp
                <tr>
                    <td class="font-semibold"><a href="{{ route('facility.accounting.real-estate.show', $p) }}">{{ $p->code }} — {{ $p->name }}</a>@if($p->is_off_plan) <span class="badge bg-info">{{ __('على الخارطة') }}</span>@endif</td>
                    <td>{{ $statuses[$p->status] ?? $p->status }} @if($p->status === 'under_construction')({{ (float) $p->completion_percent }}%)@endif</td>
                    @if($showGross)<td class="text-xs">{{ $methods[$p->revenue_method] ?? $p->revenue_method }}</td>@endif
                    <td>{{ $r['units'] }}</td>
                    <td>{{ $r['available'] }}</td>
                    @if($showGross)<td>{{ $fmt($r['land'] + $r['wip'] + $r['finished']) }}</td>@endif
                    <td>{{ $fmt($r['reserved_value']) }}</td><td>{{ $fmt($r['reserved_collected']) }}</td>
                    <td>{{ $fmt($r['sales_value']) }}</td>
                    <td>{{ $fmt($r['collected']) }}</td>
                    @if($showGross)
                    <td>{{ $fmt($r['revenue']) }}</td>
                        <td class="text-nowrap">
                            @if(\App\Support\FacilityAccess::canSeeProject(auth()->user(), $p->product_id))
                                <a href="{{ route('facility.accounting.real-estate.show', $p) }}#development-profit"><bdi dir="ltr" class="{{ $r['booked']['profit'] < 0 ? 'text-danger' : 'font-semibold' }}">{{ number_format($r['booked']['profit'], 2) }}</bdi></a>
                                @if($r['booked']['margin'] !== null)<small class="d-block"><bdi dir="ltr">{{ number_format($r['booked']['margin'], 2) }}%</bdi></small>@endif
                                @if($r['difference'] > 0)<small class="d-block text-warning">{{ __('راجع التكلفة') }}</small>@endif
                            @else — @endif
                        </td>
                    <td>{{ $r['escrow'] ? $fmt($r['escrow']['balance']) : '—' }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $showGross ? 13 : 8 }}" class="text-center tone-muted py-4">{{ __('لا توجد مشاريع تطوير بعد') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if(\App\Support\FacilityAccess::can(auth()->user(), 'accounting.edit'))
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('مشروع تطوير جديد') }}</h2>
        <form method="POST" action="{{ route('facility.accounting.real-estate.store') }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            @csrf
            <div><label>{{ __('رمز المشروع') }}</label><input name="code" value="{{ old('code') }}" required maxlength="30" class="w-full"></div>
            @if(($existingProjects ?? collect())->isNotEmpty())
            <div class="col-span-2"><label>{{ __('مشروع قائم من مشاريعك (اختياري)') }}</label><select name="product_id" class="w-full"><option value="">{{ __('— مشروع جديد باسم جديد —') }}</option>@foreach($existingProjects as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->title }}</option>@endforeach</select></div>
            @endif
            <div class="col-span-2 md:col-span-4">
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'items' => [],
                    'fields' => [
                        ['key' => 'title', 'label' => __('اسم المشروع')],
                        ['key' => 'description', 'label' => __('وصف المشروع'), 'type' => 'textarea', 'rows' => 3],
                    ],
                ])
            </div>
            <div><label>{{ __('المدينة') }}</label><select name="city_id" class="w-full"><option value="">{{ __('مدينة المنشأة') }}</option>@foreach(\App\Models\City::where('is_active', true)->orderBy('name')->get() as $c)<option value="{{ $c->id }}" @selected(old('city_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div><label>{{ __('التكلفة التقديرية الكلية') }}</label><input type="number" step="0.01" min="0" name="estimated_total_cost" value="{{ old('estimated_total_cost') }}" class="w-full"></div>
            <div><label>{{ __('تاريخ الإنجاز المتوقع') }}</label><input type="date" name="expected_completion" value="{{ old('expected_completion') }}" class="w-full"></div>
            <div><label>{{ __('توزيع التكلفة على الوحدات') }}</label><select name="allocation_basis" class="w-full"><option value="area">{{ __('حسب المساحة') }}</option><option value="value">{{ __('حسب القيمة البيعية') }}</option></select></div>
            <div><label>{{ __('إثبات الإيراد') }}</label><select name="revenue_method" class="w-full"><option value="">{{ __('تلقائي (على الخارطة = حسب الإنجاز)') }}</option>@foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-span-2 md:col-span-4 border-t pt-3"><label class="inline-flex items-center gap-2"><input type="checkbox" name="is_off_plan" value="1" @checked(old('is_off_plan'))> {{ __('بيع على الخارطة (وافي) — ينشأ حساب ضمان خاص بالمشروع') }}</label></div>
            <div><label>{{ __('رقم ترخيص وافي') }}</label><input name="wafi_license_number" value="{{ old('wafi_license_number') }}" class="w-full"></div>
            <div><label>{{ __('تاريخ الترخيص') }}</label><input type="date" name="wafi_license_date" value="{{ old('wafi_license_date') }}" class="w-full"></div>
            <div><label>{{ __('بنك حساب الضمان') }}</label><input name="escrow_bank" value="{{ old('escrow_bank') }}" class="w-full"></div>
            <div><label>{{ __('آيبان حساب الضمان') }}</label><input name="escrow_iban" value="{{ old('escrow_iban') }}" placeholder="SA..." dir="ltr" class="w-full"></div>
            <div><label>{{ __('نسبة المحتجز حتى الإنجاز %') }}</label><input type="number" step="0.01" min="0" max="100" name="escrow_retention_percent" value="{{ old('escrow_retention_percent', 10) }}" class="w-full"></div>
            <div><label>{{ __('الاستشاري المعتمد') }}</label><input name="consultant_name" value="{{ old('consultant_name') }}" class="w-full"></div>
            <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('إنشاء المشروع') }}</button></div>
            <p class="col-span-2 md:col-span-4 text-xs tone-muted">{{ __('المشروع يسجل منتجا في فئة «مشروع تطوير عقاري» ووحداته منتجات فرعية؛ يمكن إضافة حقول وصفية أخرى من شاشة الخصائص دون برمجة.') }}</p>
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
            <h2 class="font-bold">{{ __('قروض تمويل المشاريع') }}</h2>
            <form method="POST" action="{{ route('facility.accounting.real-estate.loans.interest') }}" class="flex gap-2 items-end">
                @csrf
                <div><label class="text-xs">{{ __('استحقاق فوائد شهر') }}</label><input type="month" name="period" value="{{ now()->subMonthNoOverflow()->format('Y-m') }}" required></div>
                <button class="btn btn-primary btn-sm">{{ __('استحقاق الفوائد') }}</button>
            </form>
        </div>
        <p class="text-xs tone-muted mb-3">{{ __('فائدة قرض مشروع تحت الإنشاء ترسمل على تكلفة المشروع؛ قبل بدء الإنشاء أو بعد اكتماله تحمل مصروفا (معيار المحاسبة الدولي 23).') }}</p>
        <table class="w-full text-sm mb-4">
            <thead><tr><th>{{ __('الجهة المقرضة') }}</th><th>{{ __('المشروع') }}</th><th>{{ __('أصل القرض') }}</th><th>{{ __('الرصيد') }}</th><th>{{ __('الفائدة السنوية') }}</th><th>{{ __('سداد') }}</th></tr></thead>
            <tbody>
            @forelse($loans as $l)
                <tr>
                    <td>{{ $l->lender }} <span class="text-xs tone-muted">{{ $l->reference }}</span></td>
                    <td>{{ $l->project?->code ?? '—' }}</td>
                    <td>{{ $fmt($l->principal) }}</td>
                    <td>{{ $fmt($l->outstanding) }}</td>
                    <td>{{ (float) $l->annual_rate }}%</td>
                    <td>
                        @if($l->status === 'active')
                        <form method="POST" action="{{ route('facility.accounting.real-estate.loans.repay', $l) }}" class="flex gap-1">
                            @csrf
                            <input type="number" step="0.01" min="0" name="principal" placeholder="{{ __('أصل') }}" class="w-24" required>
                            <input type="number" step="0.01" min="0" name="interest" placeholder="{{ __('فائدة') }}" class="w-20" required>
                            <input type="date" name="date" value="{{ now()->toDateString() }}" required>
                            <button class="btn btn-outline-secondary btn-sm">{{ __('سداد') }}</button>
                        </form>
                        @else {{ __('مسدد') }} @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center tone-muted">{{ __('لا توجد قروض') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <form method="POST" action="{{ route('facility.accounting.real-estate.loans.store') }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            @csrf
            <div><label>{{ __('الجهة المقرضة') }}</label><input name="lender" required class="w-full"></div>
            <div><label>{{ __('المشروع') }}</label><select name="product_id" class="w-full"><option value="">{{ __('عام (بدون مشروع)') }}</option>@foreach($rows as $r)<option value="{{ $r['project']->product_id }}">{{ $r['project']->code }}</option>@endforeach</select></div>
            <div><label>{{ __('أصل القرض') }}</label><input type="number" step="0.01" min="1" name="principal" required class="w-full"></div>
            <div><label>{{ __('نسبة الفائدة السنوية %') }}</label><input type="number" step="0.001" min="0" name="annual_rate" required class="w-full"></div>
            <div><label>{{ __('تاريخ الاستلام') }}</label><input type="date" name="start_date" value="{{ now()->toDateString() }}" required class="w-full"></div>
            <div><label>{{ __('المدة بالأشهر') }}</label><input type="number" min="1" name="term_months" value="36" required class="w-full"></div>
            <div><label>{{ __('المرجع') }}</label><input name="reference" class="w-full"></div>
            <div><label class="inline-flex items-center gap-2"><input type="checkbox" name="capitalise" value="1" checked> {{ __('رسملة الفوائد أثناء الإنشاء') }}</label></div>
            <div><button class="btn btn-primary w-full">{{ __('تسجيل القرض') }}</button></div>
        </form>
    </div>
    @endif
</div>
@endsection
