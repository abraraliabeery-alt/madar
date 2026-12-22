@extends('facility.layouts.app')

@section('title', __('الاعتراف بالإيراد حسب نسبة الإنجاز'))

<?php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $canPost = \App\Support\FacilityAccess::can(auth()->user(), 'accounting.edit');
?>

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('الاعتراف بالإيراد حسب نسبة الإنجاز') }}</h1>
        <p class="text-sm">{{ __('آخر كل فترة: الإيراد المكتسب = نسبة الإنجاز × قيمة العقد. الفرق عن المفوتر ينزل أصل عقود (أعمال منفذة لم تفوتر) أو التزام عقود (فواتير تتجاوز المنفذ)، والخسارة المتوقعة على أي عقد تحمل كاملة فورا.') }}</p>
    </div>

    @if($errors->any())<div class="mb-4 rounded-lg tone-alert px-4 py-3 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6">
        @foreach([
            [__('الإيراد المكتسب'), $totals['earned']],
            [__('المفوتر'), $totals['billed']],
            [__('أصول العقود (لم تفوتر)'), $totals['assets']],
            [__('التزامات العقود (فوترة زائدة)'), $totals['liabilities']],
            [__('مخصص خسائر متوقعة'), $totals['provision']],
        ] as [$l, $v])
            <div class="p-4 rounded-2xl border" style="border-color:var(--brand-border)"><p class="text-xs tone-muted">{{ $l }}</p><p class="text-xl font-bold">{{ $fmt($v) }}</p></div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('facility.accounting.revenue-recognition.post') }}">
        @csrf
        <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-4">
            <table class="w-full text-sm">
                <thead><tr>
                    @if($canPost)<th></th>@endif
                    <th>{{ __('المشروع') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('قيمة العقد') }}</th><th>{{ __('التكلفة المتوقعة') }}</th>
                    <th>{{ __('التكلفة حتى الآن') }}</th><th>{{ __('الإنجاز') }}</th><th>{{ __('المكتسب') }}</th><th>{{ __('المفوتر') }}</th>
                    <th>{{ __('الفرق') }}</th><th>{{ __('مخصص خسارة') }}</th><th>{{ __('آخر ترحيل') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($rows as $r)
                        @php $c = $r['calc']; @endphp
                        <tr>
                            @if($canPost)<td><input type="checkbox" name="projects[]" value="{{ $r['project']->id }}" checked></td>@endif
                            <td><a href="{{ route('facility.projects.commercial', [$r['project'], 'tab' => 'costs']) }}">{{ $r['project']->title ?: '#' . $r['project']->id }}</a></td>
                            <td>{{ $c['method'] === 'cost' ? __('التكلفة') : __('المستخلصات') }}</td>
                            <td>{{ $fmt($c['contract_value']) }}</td>
                            <td>{{ $c['estimated_cost'] > 0 ? $fmt($c['estimated_cost']) : '—' }}</td>
                            <td>{{ $fmt($c['cost_to_date']) }}</td>
                            <td>{{ number_format((float) $c['percent'], 1) }}%</td>
                            <td>{{ $fmt($c['earned_to_date']) }}</td>
                            <td>{{ $fmt($c['billed_to_date']) }}</td>
                            <td dir="ltr" style="text-align:start" class="{{ $c['position'] < 0 ? 'tone-text' : '' }}">{{ $fmt($c['position']) }}</td>
                            <td class="{{ $c['loss_provision'] > 0 ? 'tone-text font-semibold' : '' }}">{{ $c['loss_provision'] > 0 ? $fmt($c['loss_provision']) : '—' }}</td>
                            <td class="text-xs">{{ $r['latest'] ? $r['latest']->as_of_date->format('Y-m-d') . ' (' . number_format((float) $r['latest']->percent, 1) . '%)' : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="text-center tone-muted py-6">{{ __('لا توجد مشاريع لها قيمة عقد') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canPost && $rows->isNotEmpty())
        <div class="flex flex-wrap gap-3 items-end">
            <div><label>{{ __('حتى تاريخ') }}</label><input type="date" name="as_of_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"></div>
            <div><label>{{ __('طريقة قياس الإنجاز') }}</label>
                <select name="method">
                    <option value="">{{ __('التكلفة للمشاريع التي لها ميزانية') }}</option>
                    <option value="survey">{{ __('الأعمال المعتمدة في المستخلصات للكل') }}</option>
                </select>
            </div>
            <button class="btn btn-primary" onclick="return confirm(@js(__('ينزل قيد التسوية للمشاريع المختارة ويعكس قيدها السابق. تكمل؟')))"><i class="fas fa-file-signature me-1"></i>{{ __('ترحيل للمشاريع المختارة') }}</button>
        </div>
        @endif
    </form>
    <p class="text-xs tone-muted mt-4">{{ __('المشروع الذي له ميزانية تقديرية يحسب على أساس التكلفة (التكلفة الفعلية ÷ التكلفة المتوقعة عند الإنجاز)، وغيره على أساس الأعمال المعتمدة في المستخلصات. الأرقام المعروضة محسوبة لليوم.') }}</p>
</div>
@endsection
