{{-- ربحية المشروع: قيمة العقد، المفوتر، المحصل، التكلفة، والربح المتوقع --}}
@php
    $pf = $profitability;
    $fmt = fn ($v) => number_format((float) $v, 0);
    $profitColor = $pf['profit'] < 0 ? 'tone-text' : 'tone-text';
@endphp
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
        <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-sack-dollar ml-1 tone-text"></i>{{ __('ربحية المشروع') }}</h2>
        @if($pf['margin'] !== null)
            <span class="text-xs px-3 py-1 rounded-full {{ $pf['profit'] < 0 ? 'tone-alert' : 'tone-soft' }}">{{ __('الهامش حسب التكاليف والالتزامات المسجلة') }} {{ $pf['margin'] }}%</span>
        @elseif($pf['contract_value'] > 0)
            <span class="text-xs px-3 py-1 rounded-full tone-faint tone-muted">{{ __('الهامش غير متاح: لا توجد تكاليف مسجلة بعد') }}</span>
        @endif
    </div>

    @if($pf['contract_value'] <= 0)
        <p class="text-sm text-gray-500">
            {{ __('لا يوجد عقد موقع على هذا المشروع بعد، لذا لا يمكن حساب الربح.') }}
            @if($pf['draft_value'] > 0)
                {{ __('عندك عقود مسودة بقيمة') }} {{ $fmt($pf['draft_value']) }} {{ __('ر.س') }} — {{ __('فعلها لتظهر هنا.') }}
            @endif
        </p>
        @if($pf['cost'] > 0)
            <p class="text-sm tone-text font-semibold mt-2">{{ __('التكاليف الملتزم بها حتى الآن') }}: {{ $fmt($pf['cost']) }} {{ __('ر.س') }}</p>
        @endif
    @else
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-center">
            <div class="tone-faint rounded-lg p-3">
                <p class="text-[11px] tone-muted">{{ __('قيمة العقد') }}</p>
                <p class="font-bold tone-fg">{{ $fmt($pf['contract_value']) }}</p>
                @if(!empty($pf['value_from_boq']))<p class="text-[10px] tone-muted mt-1">{{ __('من جدول الكميات') }}@if(!empty($pf['draft_value'])) — {{ __('العقد (:v) مسودة لم يعتمد بعد', ['v' => $fmt($pf['draft_value'])]) }}@endif</p>@endif
                @if(!empty($pf['variations']))<p class="text-[10px] tone-muted mt-1">{{ __('شامل أوامر تغيير') }} {{ $pf['variations'] > 0 ? '+' : '' }}{{ $fmt($pf['variations']) }}</p>@endif
            </div>
            <div class="tone-faint rounded-lg p-3">
                <p class="text-[11px] tone-muted">{{ __('المفوتر (قبل الضريبة)') }}</p>
                <p class="font-bold tone-fg">{{ $fmt($pf['invoiced']) }}</p>
            </div>
            <div class="tone-faint rounded-lg p-3">
                <p class="text-[11px] tone-muted">{{ __('المحصل') }}</p>
                <p class="font-bold tone-text">{{ $fmt($pf['collected']) }}</p>
            </div>
            <div class="tone-faint rounded-lg p-3">
                <p class="text-[11px] tone-muted">{{ __('التكاليف') }}</p>
                <p class="font-bold tone-muted">{{ $fmt($pf['cost']) }}</p>
                <p class="text-[10px] tone-muted mt-1">{{ __('مواد') }} {{ $fmt($pf['materials'] ?? 0) }} · {{ __('عمالة') }} {{ $fmt($pf['labor'] ?? 0) }}@if(!empty($pf['subcontract'])) · {{ __('باطن') }} {{ $fmt($pf['subcontract']) }}@endif</p>
            </div>
            <div class="tone-soft rounded-lg p-3 col-span-2 md:col-span-1">
                <p class="text-[11px] tone-muted">{{ __('قيمة العقد بعد التكاليف والالتزامات المسجلة') }}</p>
                <p class="font-bold {{ $profitColor }}">@if($pf['profit'] < 0)<i class="fas fa-triangle-exclamation ml-1"></i>@endif{{ $fmt($pf['profit']) }}</p>
                @if(!empty($pf['sub_remaining']))<p class="text-[10px] tone-muted mt-1">{{ __('بعد خصم المتبقي من عقود الباطن') }} {{ $fmt($pf['sub_remaining']) }}</p>@endif
                @if(!empty($pf['certified']))<p class="text-[10px] tone-muted">{{ __('الربح حتى الآن (المعتمد − التكاليف)') }} {{ $fmt($pf['earned_profit']) }}</p>@endif
            </div>
        </div>

        <div class="mt-4 space-y-2">
            <div>
                <div class="flex justify-between text-xs text-gray-500 mb-1"><span>{{ __('نسبة المفوتر من العقد') }}</span><span>{{ $pf['billed_pct'] }}%</span></div>
                <div class="h-2 tone-track rounded-full overflow-hidden"><div class="h-2 tone-bar-soft rounded-full" style="width: {{ $pf['billed_pct'] }}%"></div></div>
            </div>
            <div>
                <div class="flex justify-between text-xs text-gray-500 mb-1"><span>{{ __('نسبة المحصل من العقد') }}</span><span>{{ $pf['collected_pct'] }}%</span></div>
                <div class="h-2 tone-track rounded-full overflow-hidden"><div class="h-2 tone-bar rounded-full" style="width: {{ $pf['collected_pct'] }}%"></div></div>
            </div>
        </div>
        <p class="text-[11px] text-gray-400 mt-3">{{ __('الأرقام بالريال وتستثني المسودات والملغي. المبالغ بانتظار التحصيل:') }} {{ $fmt($pf['outstanding'] ?? 0) }} {{ __('ر.س') }}</p>
        <p class="text-[11px] text-gray-400">{{ __('تكلفة العمالة من الحضور اليومي:') }} {{ $pf['labor_days'] ?? 0 }} {{ __('يوم عمل') }} · <a href="{{ route('facility.hr.attendance', ['product_id' => $project->id]) }}" class="tone-text">{{ __('سجل حضور الموقع') }}</a></p>
    @endif
    @php $sc = $pf['schedule'] ?? null; @endphp
    @if(($sc && $sc['actual'] !== null) || !empty($pf['retention']) || !empty($pf['certified']))
        <div class="flex flex-wrap gap-2 mt-4" data-no-unify>
            @if($sc && $sc['actual'] !== null)
                <a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'schedule']) }}" class="inline-flex items-center gap-2 text-xs px-3 py-1.5 rounded-full {{ $sc['late'] ? 'tone-alert' : 'tone-soft' }}" style="text-decoration:none">
                    <i class="fas {{ $sc['late'] ? 'fa-triangle-exclamation' : 'fa-bars-progress' }}"></i>
                    {{ __('الإنجاز التنفيذي') }} {{ $sc['actual'] }}% {{ __('مقابل مخطط') }} {{ $sc['planned'] }}%@if($sc['late']) — {{ __('متأخر عن الخطة') }}@endif
                </a>
            @endif
            {{-- money certified is not work done: the schedule's progress comes from the phases, this from approved certificates --}}
            @if(!empty($pf['certified']) && $pf['contract_value'] > 0)
                <a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'certificates']) }}" class="inline-flex items-center gap-2 text-xs px-3 py-1.5 rounded-full tone-outline" style="text-decoration:none" title="{{ __('الإنجاز التنفيذي يحسب من نسب إنجاز المراحل في الجدول الزمني، والإنجاز المالي من المستخلصات المعتمدة. حدث إنجاز المراحل ليتطابقا.') }}"><i class="fas fa-file-invoice-dollar"></i>{{ __('الإنجاز المالي (المستخلصات)') }} {{ rtrim(rtrim(number_format($pf['certified'] / $pf['contract_value'] * 100, 1, '.', ''), '0'), '.') }}%</a>
            @endif
            @if(!empty($pf['retention']))
                <a href="{{ route('facility.projects.commercial', [$project, 'tab' => 'certificates']) }}" class="inline-flex items-center gap-2 text-xs px-3 py-1.5 rounded-full tone-outline" style="text-decoration:none"><i class="fas fa-lock"></i>{{ __('ضمان محتجز لدى العميل') }} {{ $fmt($pf['retention']) }}</a>
            @endif
        </div>
    @endif
</div>

