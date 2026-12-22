@extends('facility.layouts.app')

@section('title', $project->code . ' — ' . __('مشروع تطوير'))

@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $unitStatuses = \App\Models\ReUnit::statusLabels();
    $saleStatuses = \App\Models\ReSale::statusLabels();
    $costTypes = \App\Models\ReCost::typeLabels();
    $statuses = \App\Models\ReProject::statusLabels();
    $available = $units->where('status', 'available');
    // Sales staff (units.sales.*) sell, reserve and collect; costs, stages, tax, handover and escrow stay with accounting
    $canAcc = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.edit');
    // sales staff see units, prices and sale contracts; costs, profit, stage postings and escrow are accounting
    $seeFin = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.view');
    $canSell = \App\Support\FacilityAccess::can(auth()->user(), ['accounting.edit', 'units.sales.edit']);
@endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $project->code }} — {{ $project->name }}</h1>
            <p class="text-sm">
                {{ $statuses[$project->status] ?? $project->status }} · {{ \App\Models\ReProject::revenueMethodLabels()[$project->revenue_method] ?? '' }}
                · {{ __('الإنجاز') }} {{ (float) $project->completion_percent }}%
                @if($project->is_off_plan) · {{ __('ترخيص وافي') }} <strong>{{ $project->wafi_license_number }}</strong> · {{ __('حساب الضمان') }} {{ $project->escrow_account_code }} {{ $project->escrow_iban }}@endif
            </p>
        </div>
        <a href="{{ route('facility.accounting.real-estate.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('كل المشاريع') }}</a>
    </div>

    @if($seeFin)
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('التكاليف المرسملة') }}</div><div class="text-xl font-bold">{{ $fmt($balances['total_cost']) }}</div><div class="text-xs tone-muted">{{ __('التقديرية') }} {{ $fmt($project->estimated_total_cost) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('أرض للتطوير') }}</div><div class="text-xl font-bold">{{ $fmt($balances['land']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('قيد التطوير') }}</div><div class="text-xl font-bold">{{ $fmt($balances['wip']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('وحدات جاهزة') }}</div><div class="text-xl font-bold">{{ $fmt($balances['finished']) }}</div></div>
        <div class="bg-white rounded-lg shadow-sm p-4"><div class="text-xs tone-muted">{{ __('الإنجاز حسب التكلفة') }}</div><div class="text-xl font-bold">{{ $balances['measured'] }}%</div></div>
    </div>
    @endif

    @if($profitability && $seeFin)
        <section class="bg-white rounded-lg shadow-sm p-5 mb-6" id="development-profit">
            <h2 class="font-bold mb-3">{{ __('ربحية المشروع') }} <small class="tone-muted">{{ __('بالريال السعودي') }}</small></h2>
            @if($profitability['difference'] > 0)
                <div class="alert alert-warning mb-3" role="status">
                    <strong>{{ __('راجع التكلفة قبل اعتماد الربح') }}</strong>
                    {{ __('يوجد فرق بين مستخلصات المقاولين المعتمدة والتكاليف المرتبطة بقيودها بقيمة') }}
                    <bdi>{{ $fmt($profitability['difference']) }}</bdi> {{ __('ر.س. تأكد من عدم تسجيله يدويا قبل إضافته. الأرقام أدناه حسب السجلات الحالية.') }}
                </div>
            @endif
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach(['booked' => __('مجمل الربح المثبت'), 'forecast' => __('مجمل الربح المتوقع عند بيع كل الوحدات')] as $key => $title)
                    @php $result = $profitability[$key]; @endphp
                    <div class="rounded-lg border p-4">
                        <h3 class="text-sm font-semibold">{{ $title }}</h3>
                        @if($result)
                            <div class="flex items-center gap-3 my-2">
                                <bdi dir="ltr" class="text-2xl font-bold {{ $result['profit'] < 0 ? 'text-danger' : 'tone-text' }}">{{ $fmt($result['profit']) }}</bdi>
                                @if($result['margin'] !== null)<span class="tone-soft rounded px-2 py-1 text-sm">{{ __('الهامش') }} <bdi dir="ltr">{{ $fmt($result['margin']) }}%</bdi></span>@endif
                            </div>
                            <div class="text-sm tone-muted">{{ $key === 'booked' ? __('الإيراد المثبت') : __('قيمة البيع المتوقعة') }} <bdi>{{ $fmt($result['revenue']) }}</bdi>
                                · {{ $key === 'booked' ? __('تكلفة المبيعات المثبتة') : __('تكلفة المشروع') }} <bdi>{{ $fmt($result['cost']) }}</bdi></div>
                        @else
                            <p class="text-sm tone-muted mt-2">{{ __('يلزم توفر أسعار الوحدات وتكلفة المشروع وأساس توزيعها لحساب التوقع.') }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="text-xs tone-muted mt-3">{{ __('الربح المثبت يستبعد الحجوزات والعقود الملغاة ولا يعتمد على التحصيل. التوقع يستخدم سعر العقد أو الحجز، وسعر العرض للمتاح، قبل المصاريف العامة.') }}
                {{ $project->status === 'completed' ? __('التكلفة من سجل المشروع المكتمل.') : __('التكلفة هي الأعلى بين التقديرية والمسجلة حتى الآن.') }}</p>
        </section>
    @endif

    {{-- Descriptive fields: attributes of the project product --}}
    <details class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <summary class="font-bold cursor-pointer">{{ __('بيانات المشروع') }} <span class="text-xs tone-muted">({{ __('خصائص المنتج') }})</span></summary>
        @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.update', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end mt-3">
            @csrf @method('PUT')
            <div class="col-span-2 md:col-span-4">
                @include('components.translations-repeater', [
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'items' => $project->product ? \App\Support\Translations::items($project->product, ['title', 'description']) : [['locale' => 'ar', 'title' => $project->name]],
                    'fields' => [
                        ['key' => 'title', 'label' => __('اسم المشروع'), 'requiredFirst' => true],
                        ['key' => 'description', 'label' => __('وصف المشروع'), 'type' => 'textarea', 'rows' => 3],
                    ],
                ])
            </div>
            @foreach(\App\Services\RealEstateCatalog::PROJECT_ATTRIBUTES as $key => [$type, $ar, $en])
                <div><label>{{ __($ar) }}</label><input name="{{ $key }}" value="{{ old($key, $projectAttributes[$key] ?? '') }}" @if($type === 'number') type="number" step="0.01" min="0" @elseif(str_ends_with($key, '_date') || $key === 'expected_completion') type="date" @endif @if($key === 'escrow_iban') dir="ltr" placeholder="SA..." @endif class="w-full"></div>
            @endforeach
            <div><button class="btn btn-primary w-full">{{ __('حفظ') }}</button></div>
        </form>@endif
    </details>

    {{-- Stage actions --}}
    @if($seeFin)
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('مرحلة المشروع') }}</h2>
        @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.stage', $project) }}" class="flex flex-wrap gap-2 items-end">
            @csrf
            <div><label class="text-xs">{{ __('التاريخ') }}</label><input type="date" name="date" value="{{ now()->toDateString() }}" required></div>
            <div><label class="text-xs">{{ __('نسبة الإنجاز (اختياري)') }}</label><input type="number" step="0.01" min="0" max="100" name="percent" placeholder="{{ $balances['measured'] }}" class="w-28"></div>
            @if($project->status === 'planning')<button name="action" value="start" class="btn btn-outline-primary btn-sm">{{ __('بدء الإنشاء (تحويل الأرض للتطوير)') }}</button>@endif
            @if($project->status !== 'completed')
                <button name="action" value="progress" class="btn btn-outline-primary btn-sm">{{ __('إثبات الإيراد حسب الإنجاز') }}</button>
                <button name="action" value="complete" class="btn btn-primary btn-sm" onclick="return confirm('{{ __('إكمال المشروع ينقل تكلفته إلى الوحدات الجاهزة. متابعة؟') }}')">{{ __('إكمال المشروع') }}</button>
            @endif
            <button name="action" value="allocate" class="btn btn-outline-secondary btn-sm">{{ __('إعادة توزيع التكلفة على الوحدات') }}</button>
        </form>@endif
    </div>
    @endif

    <div class="grid md:grid-cols-2 gap-6 mb-6">
        {{-- Costs --}}
        @if($seeFin)
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold mb-3">{{ __('رسملة تكلفة') }}</h2>
            @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.costs', $project) }}" class="grid grid-cols-2 gap-3 items-end mb-4">
                @csrf
                <div><label>{{ __('النوع') }}</label><select name="cost_type" class="w-full"><option value="development">{{ __('تطوير وإنشاء') }}</option><option value="land">{{ __('أرض') }}</option><option value="other">{{ __('أخرى') }}</option></select></div>
                <div><label>{{ __('المبلغ') }}</label><input type="number" step="0.01" min="0.01" name="amount" required class="w-full"></div>
                <div><label>{{ __('التاريخ') }}</label><input type="date" name="entry_date" value="{{ now()->toDateString() }}" required class="w-full"></div>
                <div><label>{{ __('الحساب الدائن') }}</label><select name="credit_account" class="w-full"><option value="2100">{{ __('ذمم موردين/مقاولين') }}</option><option value="1200">{{ __('البنك') }}</option><option value="1100">{{ __('الصندوق') }}</option><option value="3100">{{ __('حصة عينية من الشركاء') }}</option></select></div>
                <div class="col-span-2"><label>{{ __('البيان') }}</label><input name="description" class="w-full"></div>
                <div><button class="btn btn-primary w-full">{{ __('رسملة') }}</button></div>
            </form>@endif
            <table class="w-full text-sm">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('النوع') }}</th><th>{{ __('البيان') }}</th><th>{{ __('المبلغ') }}</th></tr></thead>
                <tbody>
                @forelse($costs as $c)
                    <tr><td>{{ $c->entry_date->toDateString() }}</td><td>{{ $costTypes[$c->cost_type] ?? $c->cost_type }}</td><td class="text-xs">{{ \App\Support\GeneratedText::show($c->description) }}</td><td>{{ $fmt($c->amount) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center tone-muted">{{ __('لا توجد تكاليف') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @endif

        {{-- Units --}}
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="font-bold mb-3">{{ __('الوحدات') }} ({{ $units->count() }})</h2>
            <div class="overflow-x-auto">
            <table class="w-full text-sm mb-4">
                <thead><tr><th>{{ __('الوحدة') }}</th><th>{{ __('المساحة م²') }}</th><th>{{ __('السعر') }}</th>
                    @if($profitability)<th>{{ __('تكلفة الوحدة') }}</th><th>{{ __('الربح المثبت') }}</th><th>{{ __('الربح المتوقع') }}</th>@endif
                    <th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse($units as $u)
                    @php $row = $profitability['units'][$u->unit_product_id] ?? null; @endphp
                    <tr>
                        <td>{{ $u->label }} @if($u->path)<span class="text-xs tone-muted">{{ $u->path }}</span>@endif</td>
                        <td>{{ (float) $u->area }}</td><td>{{ $fmt($row['price'] ?? $u->price) }}</td>
                        @if($row)
                            <td>{{ $row['forecast'] ? $fmt($row['forecast']['cost']) : ($u->allocated_cost > 0 ? $fmt($u->allocated_cost) : '—') }}</td>
                            @foreach(['booked', 'forecast'] as $key)
                                <td class="whitespace-nowrap">
                                    @if($row[$key])
                                        <bdi dir="ltr" class="{{ $row[$key]['profit'] < 0 ? 'text-danger' : 'font-semibold' }}">{{ $fmt($row[$key]['profit']) }}</bdi>
                                        @if($row[$key]['margin'] !== null)<div class="text-xs tone-muted"><bdi dir="ltr">{{ $fmt($row[$key]['margin']) }}%</bdi></div>@endif
                                    @else — @endif
                                </td>
                            @endforeach
                        @endif
                        <td>{{ $unitStatuses[$u->status] ?? $u->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $profitability ? 7 : 4 }}" class="text-center tone-muted">{{ __('لا توجد وحدات') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
            @if($canSell && $units->where('status', 'available')->isNotEmpty())<form method="POST" action="{{ route('facility.accounting.real-estate.prices', $project) }}" class="flex flex-wrap items-end gap-2 mb-4 text-sm border rounded p-2">
                @csrf
                <span class="font-semibold w-full">{{ __('تسعير الوحدات المتاحة دفعة واحدة') }}</span>
                <label class="flex flex-col"><span>{{ __('الطريقة') }}</span><select name="method"><option value="per_m2">{{ __('سعر المتر المربع') }}</option><option value="percent">{{ __('زيادة أو خفض بنسبة %') }}</option></select></label>
                <label class="flex flex-col"><span>{{ __('القيمة') }}</span><input type="number" step="0.01" name="value" required class="w-32"></label>
                <label class="flex flex-col"><span>{{ __('الوحدات') }}</span><select name="parent_id" class="min-w-[12rem]">@foreach($placements as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                <button class="btn btn-outline-primary btn-sm" onclick="return confirm(@js(__('سيتغير سعر كل وحدة متاحة في المكان المختار. الوحدات المحجوزة والمباعة لا تتغير. متابعة؟')))">{{ __('تطبيق') }}</button>
            </form>@endif
            @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.units', $project) }}">
                @csrf
                <div class="flex flex-wrap items-end gap-2 mb-2 text-sm">
                    <label class="flex flex-col">
                        <span>{{ __('مكانها في المشروع') }}</span>
                        <select name="parent_id" class="min-w-[16rem]">
                            @foreach($placements as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if(\Illuminate\Support\Facades\Route::has('facility.project-tree.show'))
                        <a href="{{ route('facility.project-tree.show', $project->product_id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-sitemap me-1"></i>{{ __('شجرة المشروع') }}</a>
                    @endif
                </div>
                <table class="w-full text-sm" id="unit-rows" data-grid="units">
                    <thead><tr><th>{{ __('رقم') }}</th><th>{{ __('المساحة') }}</th><th>{{ __('السعر') }}</th></tr></thead>
                    <tbody>
                    @for($i = 0; $i < 3; $i++)
                        <tr>
                            <td><input name="units[{{ $i }}][unit_number]" class="w-16"></td>
                            <td><input type="number" step="0.01" min="0" name="units[{{ $i }}][area]" class="w-20"></td>
                            <td><input type="number" step="0.01" min="0" name="units[{{ $i }}][price]" class="w-28"></td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
                <div class="flex gap-2 mt-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="(function(){var b=document.querySelector('#unit-rows tbody');var n=b.rows.length;var r=b.rows[0].cloneNode(true);r.querySelectorAll('input').forEach(function(x){x.value='';x.name=x.name.replace(/units\[\d+\]/,'units['+n+']');});b.appendChild(r);})()">{{ __('سطر آخر') }}</button>
                    <button class="btn btn-primary btn-sm">{{ __('إضافة الوحدات') }}</button>
                </div>
            </form>@endif
        </div>
    </div>

    {{-- Sales --}}
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('عقود البيع') }}</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-sm mb-4">
            <thead><tr><th>{{ __('العقد') }}</th><th>{{ __('الوحدة') }}</th><th>{{ __('المشتري') }}</th><th>{{ __('السعر') }}</th><th>{{ __('المحصل') }}</th><th>{{ __('الإيراد المثبت') }}</th><th>{{ __('ضريبة التصرفات') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('إجراءات') }}</th></tr></thead>
            <tbody>
            @forelse($sales as $s)
                <tr>
                    <td class="whitespace-nowrap">{{ $s->contract_number }}<div class="text-xs tone-muted">{{ $s->sale_date->toDateString() }}</div></td>
                    <td>{{ $s->unit?->label }}</td>
                    <td>{{ $s->buyer_name }}@if($s->buyer) <span class="text-xs tone-muted">({{ $s->buyer->phone ?? $s->buyer->email }})</span>@endif @if($s->first_home) <span class="badge bg-success">{{ __('مسكن أول') }}</span>@endif</td>
                    <td>{{ $fmt($s->price) }}</td>
                    <td>{{ $fmt($s->collected) }}<div class="text-xs tone-muted">{{ __('المتبقي') }} {{ $fmt($s->outstanding) }}</div>
                        @if($s->installments->isNotEmpty())
                            <details class="text-xs mt-1"><summary class="cursor-pointer">{{ __('جدول الدفعات') }} ({{ $s->installments->count() }})</summary>
                                <table class="text-xs mt-1">
                                    @foreach($s->installments->sortBy('seq') as $in)
                                        <tr>
                                            <td class="pe-2">{{ $in->due_date->toDateString() }}</td>
                                            <td class="pe-2">{{ $fmt($in->amount) }}</td>
                                            <td class="pe-2">@if((float) $in->paid_amount >= (float) $in->amount){{ __('مدفوعة') }}@elseif((float) $in->paid_amount > 0){{ __('مدفوع') }} {{ $fmt($in->paid_amount) }}@endif</td>
                                            <td>@if($in->due_at_percent !== null){{ __('عند إنجاز') }} {{ (float) $in->due_at_percent }}% — @if($in->stage_reached_at)<span class="tone-text">{{ __('تحققت') }} {{ $in->stage_reached_at->toDateString() }}</span>@else{{ __('لم تتحقق بعد') }}@endif @endif</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </details>
                        @endif
                    </td>
                    <td>{{ $fmt($s->revenue_recognized) }}</td>
                    <td>{{ $fmt($s->rett_amount) }}<div class="text-xs tone-muted">{{ $s->rett_borne_by === 'seller' ? __('على البائع') : __('على المشتري') }} · {{ (float) $s->rett_amount <= 0 ? __('معفاة') : ($s->rett_paid_at ? __('مسددة') : __('غير مسددة')) }}</div></td>
                    <td>{{ $saleStatuses[$s->status] ?? $s->status }}@if($s->status === 'cancelled')<div class="text-xs tone-muted">{{ __('رُد') }} {{ $fmt($s->refunded_amount) }} · {{ __('احتفظ') }} {{ $fmt($s->forfeited_amount) }}<br>{{ $s->cancellation_reason }}</div>@endif</td>
                    <td class="text-xs">
                        @if($s->status === 'reserved')
                            @if($canSell)<form method="POST" action="{{ route('facility.accounting.real-estate.confirm', $s) }}">@csrf<button class="btn btn-outline-primary btn-sm">{{ __('توقيع العقد') }}</button></form>@endif
                        @endif
                        @if(in_array($s->status, ['reserved', 'contracted', 'handed_over']) && ($s->outstanding > 0 || ($s->rett_borne_by === 'buyer' && $s->rett_amount > 0)))
                            @if($canSell)<form method="POST" action="{{ route('facility.accounting.real-estate.collect', $s) }}" class="flex gap-1 mb-1">
                                @csrf
                                <select name="kind"><option value="price">{{ __('ثمن') }}</option><option value="rett">{{ __('ضريبة تصرفات') }}</option></select>
                                <input type="number" step="0.01" min="0.01" name="amount" placeholder="{{ __('المبلغ') }}" class="w-24" required>
                                <input type="date" name="date" value="{{ now()->toDateString() }}" required>
                                <input type="hidden" name="account" value="">
                                <button class="btn btn-outline-secondary btn-sm">{{ __('تحصيل') }}</button>
                            </form>@endif
                        @endif
                        @if($s->status === 'contracted' && $s->rett_amount > 0 && !$s->rett_paid_at)
                            @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.pay-rett', $s) }}" class="inline">@csrf<input type="hidden" name="date" value="{{ now()->toDateString() }}"><button class="btn btn-outline-warning btn-sm">{{ __('سداد الضريبة للهيئة') }}</button></form>@endif
                        @endif
                        @if($canAcc && in_array($s->status, ['reserved', 'contracted']))
                            <details class="mt-1"><summary class="cursor-pointer text-red-600">{{ __('إلغاء العقد') }}</summary>
                                @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.cancel', $s) }}" class="flex flex-wrap gap-1 mt-1" onsubmit="return confirm('{{ __('إلغاء العقد يعكس الإيراد ويرد المبلغ للمشتري. متابعة؟') }}')">@csrf
                                    <input name="reason" required placeholder="{{ __('سبب الإلغاء') }}" class="w-40">
                                    <input type="number" step="0.01" min="0" max="{{ (float) $s->collected }}" name="forfeit" placeholder="{{ __('المحتفظ به حسب العقد') }}" class="w-32">
                                    <input type="date" name="date" value="{{ now()->toDateString() }}" required>
                                    <button class="btn btn-outline-danger btn-sm">{{ __('إلغاء ورد') }}</button>
                                </form>@endif
                            </details>
                        @endif
                        @if($s->status === 'contracted')
                            @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.handover', $s) }}" class="inline">@csrf<input type="hidden" name="date" value="{{ now()->toDateString() }}"><button class="btn btn-outline-success btn-sm">{{ __('تسليم وإفراغ') }}</button></form>@endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center tone-muted">{{ __('لا توجد عقود بيع') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>

        @if($available->isNotEmpty() && $canSell)
        <h3 id="sale" class="font-bold mb-2">{{ __('بيع أو حجز وحدة') }}@if($lead ?? null) <span class="text-sm font-normal tone-muted">— {{ __('للعميل المحتمل') }} {{ $lead->name }}</span>@endif</h3>
        @if($canSell)<form method="POST" action="{{ route('facility.accounting.real-estate.sales.store', $project) }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            @csrf
            @if($lead ?? null)<input type="hidden" name="lead_id" value="{{ $lead->id }}">@endif
            <div><label>{{ __('الوحدة') }}</label><select name="unit_id" required class="w-full">@foreach($available as $u)<option value="{{ $u->unit_product_id }}" @selected((int) old('unit_id', $preselectUnit ?? 0) === (int) $u->unit_product_id)>{{ $u->label }} — {{ $fmt($u->price) }}</option>@endforeach</select></div>
            <div><label>{{ __('اسم المشتري') }}</label><input name="buyer_name" required class="w-full" value="{{ old('buyer_name', $lead?->name) }}"></div>
            <div><label>{{ __('رقم الهوية/الإقامة') }}</label><input name="buyer_id_number" maxlength="10" inputmode="numeric" class="w-full"></div>
            <div><label>{{ __('الجوال') }}</label><input name="buyer_phone" inputmode="tel" class="w-full" value="{{ old('buyer_phone', $lead?->phone) }}"></div>
            <div><label>{{ __('تاريخ العقد') }}</label><input type="date" name="sale_date" value="{{ now()->toDateString() }}" required class="w-full"></div>
            <div><label>{{ __('السعر (اتركه لسعر الوحدة)') }}</label><input type="number" step="0.01" min="1" name="price" class="w-full"></div>
            <div><label>{{ __('الدفعة المقدمة') }}</label><input type="number" step="0.01" min="0" name="down_payment" value="0" class="w-full"></div>
            <div><label>{{ __('خطة الدفع') }}</label><select name="plan_type" class="w-full" data-plan-type><option value="monthly">{{ __('أقساط متساوية') }}</option><option value="milestones" @selected(old('plan_type', $project->is_off_plan ? 'milestones' : 'monthly') === 'milestones')>{{ __('دفعات حسب مراحل البناء') }}</option></select></div>
            <div class="flex gap-2" data-plan="monthly"><div><label>{{ __('عدد الأقساط') }}</label><input type="number" min="1" name="installments_count" value="1" class="w-full"></div><div><label>{{ __('كل (شهر)') }}</label><input type="number" min="1" name="every_months" value="1" class="w-full"></div></div>
            <div class="col-span-2 md:col-span-4" data-plan="milestones">
                <p class="text-xs tone-muted mb-2">{{ __('كل دفعة نسبة من المبلغ المتبقي بعد الدفعة المقدمة، والمجموع 100%. التاريخ هو الموعد المتوقع لبلوغ المرحلة.') }} {{ __('إن حددت «عند إنجاز %» لا تستحق الدفعة إلا عند اعتماد تلك النسبة.') }}</p>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2" data-milestones>
                    @php $msDefaults = old('milestones', [['percent' => 25, 'at_percent' => 25], ['percent' => 25, 'at_percent' => 50], ['percent' => 25, 'at_percent' => 75], ['percent' => 25, 'at_percent' => 100]]); @endphp
                    @foreach($msDefaults as $mi => $ms)
                        <div class="flex gap-1 items-end" data-milestone>
                            <div><label class="text-xs">{{ __('النسبة %') }}</label><input type="number" step="0.01" min="0" max="100" name="milestones[{{ $mi }}][percent]" value="{{ $ms['percent'] ?? '' }}" class="w-full"></div>
                            <div><label class="text-xs">{{ __('عند إنجاز %') }}</label><input type="number" step="0.01" min="0" max="100" name="milestones[{{ $mi }}][at_percent]" value="{{ $ms['at_percent'] ?? '' }}" class="w-full" title="{{ __('تستحق الدفعة عند اعتماد هذه النسبة من الإنجاز؛ اتركه فارغا لتستحق بالتاريخ') }}"></div>
                            <div><label class="text-xs">{{ __('تاريخ الاستحقاق') }}</label><input type="date" name="milestones[{{ $mi }}][due_date]" value="{{ $ms['due_date'] ?? now()->addMonthsNoOverflow(($mi + 1) * 6)->toDateString() }}" class="w-full"></div>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-milestone-add>{{ __('إضافة دفعة') }}</button>
                <span class="text-xs ms-2" data-milestone-total></span>
            </div>
            <div><label>{{ __('ضريبة التصرفات على') }}</label><select name="rett_borne_by" class="w-full"><option value="buyer">{{ __('المشتري') }}</option><option value="seller">{{ __('البائع (المطور)') }}</option></select></div>
            <div class="col-span-2 flex flex-wrap gap-4 items-center">
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="buyer_is_citizen" value="1" checked> {{ __('مواطن سعودي') }}</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="first_home" value="1"> {{ __('مسكن أول (إعفاء حتى مليون ريال)') }}</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="reserve_only" value="1"> {{ __('حجز فقط') }}</label>
            </div>
            <div><button class="btn btn-primary w-full">{{ __('تسجيل') }}</button></div>
        <div class="col-span-2 md:col-span-4"><x-custom-fields entity="re_sale" :facility-id="$project->facility_id" /></div></form>@endif
        @if($project->is_off_plan)<p class="text-xs tone-muted mt-2">{{ __('متحصلات هذا المشروع تودع تلقائيا في حساب الضمان') }} {{ $project->escrow_account_code }}.</p>@endif
        @endif
    </div>

    @if($escrow && $seeFin)
    {{-- Wafi escrow --}}
    @php $pos = $escrow['position']; @endphp
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <h2 class="font-bold mb-3">{{ __('حساب الضمان (وافي)') }}</h2>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4 text-sm">
            <div>{{ __('الإيداعات') }}<div class="font-bold">{{ $fmt($pos['deposits']) }}</div></div>
            <div>{{ __('المسحوب') }}<div class="font-bold">{{ $fmt($pos['withdrawn']) }}</div></div>
            <div>{{ __('الرصيد') }}<div class="font-bold">{{ $fmt($pos['balance']) }}</div></div>
            <div>{{ __('المحتجز حتى الإنجاز') }}<div class="font-bold">{{ $fmt($pos['retention']) }}</div></div>
            <div>{{ __('المتاح للسحب الآن') }} ({{ (float) $pos['certified'] }}%)<div class="font-bold">{{ $fmt($pos['available']) }}</div></div>
        </div>
        @if($canAcc)<form method="POST" action="{{ route('facility.accounting.real-estate.escrow.withdraw', $project) }}" class="grid grid-cols-2 md:grid-cols-6 gap-3 items-end mb-4">
            @csrf
            <div><label>{{ __('المبلغ') }}</label><input type="number" step="0.01" min="0.01" name="amount" required class="w-full"></div>
            <div><label>{{ __('التاريخ') }}</label><input type="date" name="date" value="{{ now()->toDateString() }}" required class="w-full"></div>
            <div><label>{{ __('نسبة الإنجاز المعتمدة %') }}</label><input type="number" step="0.01" min="0.01" max="100" name="certified_percent" value="{{ (float) $project->certified_percent ?: '' }}" required class="w-full"></div>
            <div><label>{{ __('رقم شهادة الاستشاري') }}</label><input name="certificate_number" required class="w-full"></div>
            <div><label>{{ __('الغرض') }}</label><input name="purpose" class="w-full"></div>
            <div><button class="btn btn-primary w-full">{{ __('سحب') }}</button></div>
        </form>@endif
        <table class="w-full text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('البيان') }}</th><th>{{ __('إيداع') }}</th><th>{{ __('سحب') }}</th><th>{{ __('الرصيد') }}</th></tr></thead>
            <tbody>
            @forelse($escrow['rows'] as $r)
                <tr><td>{{ $r['date'] }}</td><td>{{ \App\Support\GeneratedText::show($r['description']) }}</td><td>{{ $r['in'] ? $fmt($r['in']) : '' }}</td><td>{{ $r['out'] ? $fmt($r['out']) : '' }}</td><td>{{ $fmt($r['balance']) }}</td></tr>
            @empty
                <tr><td colspan="5" class="text-center tone-muted">{{ __('لا توجد حركات') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const type = document.querySelector('[data-plan-type]');
    if (!type) return;
    const wrap = document.querySelector('[data-milestones]');
    const total = document.querySelector('[data-milestone-total]');
    const totalLabel = @json(__('المجموع'));
    const sync = () => {
        document.querySelectorAll('[data-plan]').forEach(el => {
            const on = el.dataset.plan === type.value;
            el.style.display = on ? '' : 'none';
            el.querySelectorAll('input').forEach(i => i.disabled = !on);
        });
        const sum = [...wrap.querySelectorAll('input[name$="[percent]"]')].reduce((s, i) => s + (parseFloat(i.value) || 0), 0);
        total.textContent = totalLabel + ': ' + (Math.round(sum * 100) / 100) + '%';
        total.className = 'text-xs ms-2 ' + (Math.abs(sum - 100) < 0.01 ? 'text-success' : 'text-danger');
    };
    type.addEventListener('change', sync);
    wrap.addEventListener('input', sync);
    document.querySelector('[data-milestone-add]').addEventListener('click', () => {
        const rows = wrap.querySelectorAll('[data-milestone]');
        const row = rows[rows.length - 1].cloneNode(true);
        row.querySelectorAll('input').forEach(i => { i.name = i.name.replace(/\[\d+\]/, '[' + rows.length + ']'); if (i.type === 'number') i.value = ''; });
        wrap.appendChild(row);
        sync();
    });
    sync();
})();
</script>
@endpush
