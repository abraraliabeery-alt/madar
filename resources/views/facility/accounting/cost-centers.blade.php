@extends('facility.layouts.app')

@section('title', __('مراكز التكلفة والفروع'))

<?php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $canEdit = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.edit');
    $branchName = fn ($id) => $id ? ($branches->firstWhere('id', $id)?->tr('name') ?? '—') : __('بدون فرع');
?>

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('مراكز التكلفة والفروع') }}</h1>
        <p class="text-sm">{{ __('كل مشروع مركز تكلفة لحاله تلقائيا، وتضيف أنت الأقسام (الإدارة، الورشة، ساحة المعدات) وتربطها بالفروع. القيود الآلية تعرف مشروعها من العقد أو الفاتورة أو المستخلص أو أمر الشراء.') }}</p>
    </div>

    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">{{ $errors->first() }}</div>@endif

    {{-- Profit & loss by cost centre --}}
    <div class="bg-white rounded-lg shadow-sm p-5 mb-6">
        <form method="GET" class="grid grid-cols-2 md:grid-cols-5 gap-3 items-end mb-4">
            <div><label>{{ __('من') }}</label><input type="date" name="from" value="{{ $from }}" class="w-full"></div>
            <div><label>{{ __('إلى') }}</label><input type="date" name="to" value="{{ $to }}" class="w-full"></div>
            <div><label>{{ __('الفرع') }}</label>
                <select name="branch_id" class="w-full">
                    <option value="">{{ __('كل الفروع') }}</option>
                    @foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->code }} — {{ $b->tr('name') }}</option>@endforeach
                </select>
            </div>
            <div><button class="btn btn-outline-secondary w-full">{{ __('عرض') }}</button></div>
        </form>

        <h2 class="text-sm font-semibold mb-3"><i class="fas fa-sitemap ml-1 tone-text"></i>{{ __('الأرباح والخسائر حسب مركز التكلفة') }}</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr>
                <th>{{ __('مركز التكلفة') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الإيرادات') }}</th><th>{{ __('التكاليف المباشرة') }}</th>
                <th>{{ __('مجمل الربح') }}</th><th>{{ __('مصروفات أخرى') }}</th><th>{{ __('صافي النتيجة') }}</th>
            </tr></thead>
            <tbody>
                @forelse($report['rows'] as $r)
                    <tr>
                        <td>{{ $r['center'] ? $r['center']->label : __('عام على الشركة (غير موزع)') }}</td>
                        <td>{{ $branchName($r['branch_id']) }}</td>
                        <td>{{ $fmt($r['revenue']) }}</td>
                        <td>{{ $fmt($r['direct_cost']) }}</td>
                        <td>{{ $fmt($r['gross']) }}</td>
                        <td>{{ $fmt($r['expenses']) }}</td>
                        <td class="font-semibold {{ $r['net'] < 0 ? 'tone-text' : '' }}">{{ $fmt($r['net']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center tone-muted py-6">{{ __('لا توجد حركة في هذه الفترة') }}</td></tr>
                @endforelse
            </tbody>
            @if($report['rows']->isNotEmpty())
            <tfoot><tr class="font-bold">
                <td colspan="2">{{ __('الإجمالي') }}</td>
                <td>{{ $fmt($report['totals']['revenue']) }}</td><td>{{ $fmt($report['totals']['direct_cost']) }}</td>
                <td>{{ $fmt($report['totals']['revenue'] - $report['totals']['direct_cost']) }}</td>
                <td>{{ $fmt($report['totals']['expenses']) }}</td><td>{{ $fmt($report['totals']['net']) }}</td>
            </tr></tfoot>
            @endif
        </table>
        </div>

        @if($branches->isNotEmpty() && $report['by_branch']->count() > 0)
            <h3 class="text-sm font-semibold mt-6 mb-2">{{ __('حسب الفرع') }}</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                @foreach($report['by_branch'] as $bid => $b)
                    <div class="p-3 rounded-xl border" style="border-color:var(--brand-border)">
                        <p class="font-semibold">{{ $branchName($bid) }}</p>
                        <p class="text-xs tone-muted">{{ __('إيرادات') }} {{ $fmt($b['revenue']) }} · {{ __('تكاليف') }} {{ $fmt($b['direct_cost'] + $b['expenses']) }}</p>
                        <p class="font-bold {{ $b['net'] < 0 ? 'tone-text' : '' }}">{{ __('الصافي') }} {{ $fmt($b['net']) }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Branches --}}
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="text-sm font-semibold mb-3"><i class="fas fa-code-branch ml-1 tone-text"></i>{{ __('الفروع') }}</h2>
            @if($canEdit)
            <form method="POST" action="{{ route('facility.accounting.cost-centers.branches.store') }}" class="mb-4">
                @csrf
                @include('components.translations-repeater', [
                    'id' => 'tr_branch_new',
                    'locales' => config('locales.available', []),
                    'namePrefix' => 'translations',
                    'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم الفرع'), 'requiredFirst' => true, 'placeholder' => __('مثال: فرع جدة')]],
                    'items' => [],
                    'maxItems' => count(config('locales.available', [])) ?: null,
                ])
                <button class="btn btn-primary mt-2"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button>
            </form>
            @endif
            @forelse($branches as $b)
                <form method="POST" action="{{ route('facility.accounting.cost-centers.branches.update', $b) }}" class="flex flex-wrap gap-2 items-center border-t py-2">
                    @csrf @method('PUT')
                    <span class="text-xs tone-muted w-10">{{ $b->code }}</span>
                    @if($canEdit)
                        <details class="flex-1"><summary class="cursor-pointer text-sm">{{ $b->tr('name') }}</summary>
                            @include('components.translations-repeater', [
                                'id' => 'tr_branch_'.$b->id,
                                'locales' => config('locales.available', []),
                                'namePrefix' => 'translations',
                                'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم الفرع'), 'requiredFirst' => true]],
                                'items' => $b->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all(),
                                'maxItems' => count(config('locales.available', [])) ?: null,
                            ])
                        </details>
                    @else
                        <span class="flex-1 text-sm">{{ $b->tr('name') }}</span>
                    @endif
                    <label class="text-xs inline-flex items-center gap-1"><input type="checkbox" name="is_active" value="1" @checked($b->is_active) @disabled(!$canEdit)> {{ __('نشط') }}</label>
                    @if($canEdit)<button class="btn btn-sm btn-outline-secondary" title="{{ __('حفظ') }}"><i class="fas fa-save"></i></button>@endif
                </form>
            @empty
                <p class="text-sm tone-muted">{{ __('لا توجد فروع بعد. الشركة ذات الفرع الواحد لا تحتاجها.') }}</p>
            @endforelse
        </div>

        {{-- Cost centres --}}
        <div class="bg-white rounded-lg shadow-sm p-5">
            <h2 class="text-sm font-semibold mb-3"><i class="fas fa-sitemap ml-1 tone-text"></i>{{ __('مراكز التكلفة') }}</h2>
            @if($canEdit)
            <form method="POST" action="{{ route('facility.accounting.cost-centers.store') }}" class="grid grid-cols-3 gap-2 items-end mb-4">
                @csrf
                <div class="col-span-2">
                    @include('components.translations-repeater', [
                        'id' => 'tr_cc_new',
                        'locales' => config('locales.available', []),
                        'namePrefix' => 'translations',
                        'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم القسم'), 'requiredFirst' => true, 'placeholder' => __('مثال: الإدارة العامة')]],
                        'items' => [],
                        'maxItems' => count(config('locales.available', [])) ?: null,
                    ])
                </div>
                <div><label>{{ __('الفرع') }}</label>
                    <select name="branch_id" class="w-full"><option value="">—</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->tr('name') }}</option>@endforeach</select>
                </div>
                <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button></div>
            </form>
            @endif
            @foreach($centers as $c)
                <form method="POST" action="{{ route('facility.accounting.cost-centers.update', $c) }}" class="flex flex-wrap gap-2 items-center border-t py-2">
                    @csrf @method('PUT')
                    <span class="text-xs tone-muted" style="min-width:3.5rem">{{ $c->code }}</span>
                    @if($c->type === 'project')
                        <span class="flex-1 text-sm"><i class="fas fa-hard-hat ml-1 tone-muted"></i>{{ $c->project?->title ?: $c->tr('name') }}</span>
                    @elseif($canEdit)
                        <details class="flex-1"><summary class="cursor-pointer text-sm">{{ $c->tr('name') }}</summary>
                            @include('components.translations-repeater', [
                                'id' => 'tr_cc_'.$c->id,
                                'locales' => config('locales.available', []),
                                'namePrefix' => 'translations',
                                'fields' => [['type' => 'input', 'key' => 'name', 'label' => __('اسم القسم'), 'requiredFirst' => true]],
                                'items' => $c->translations->map(fn ($t) => ['locale' => $t->locale, 'name' => $t->name])->values()->all(),
                                'maxItems' => count(config('locales.available', [])) ?: null,
                            ])
                        </details>
                    @else
                        <span class="flex-1 text-sm">{{ $c->tr('name') }}</span>
                    @endif
                    <select name="branch_id" @disabled(!$canEdit)><option value="">{{ __('بدون فرع') }}</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($c->branch_id == $b->id)>{{ $b->tr('name') }}</option>@endforeach</select>
                    <label class="text-xs inline-flex items-center gap-1"><input type="checkbox" name="is_active" value="1" @checked($c->is_active) @disabled(!$canEdit)> {{ __('نشط') }}</label>
                    @if($canEdit)<button class="btn btn-sm btn-outline-secondary" title="{{ __('حفظ') }}"><i class="fas fa-save"></i></button>@endif
                </form>
            @endforeach
        </div>
    </div>
</div>
@endsection
