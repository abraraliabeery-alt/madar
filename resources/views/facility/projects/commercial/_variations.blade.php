{{-- أوامر التغيير: بنود إضافة (موجبة) أو حذف (كمية سالبة بسعر البند)، وتنضاف لقيمة العقد بعد الاعتماد --}}
@if($canEdit)
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-4"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('أمر تغيير جديد') }}</h2>
    <form method="POST" action="{{ route('facility.projects.variations.store', $project) }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        @csrf
        <div class="md:col-span-4">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('العنوان'), 'requiredFirst' => true, 'placeholder' => __('مثال: إضافة غرفة حارس')], ['key' => 'reason', 'label' => __('السبب'), 'type' => 'textarea', 'rows' => 2]]])</div>
        <div><label>{{ __('أثره على المدة (أيام)') }}</label><input type="number" min="0" name="time_impact_days" value="0" class="w-full"></div>
        <div><button class="btn btn-primary w-full"><i class="fas fa-plus me-1"></i>{{ __('إنشاء') }}</button></div>
    </form>
</div>
@endif

@forelse($variations as $vo)
    <div class="bg-white rounded-lg shadow-sm p-5 mb-4">
        <div class="flex items-start justify-between flex-wrap gap-3 mb-3">
            <div>
                <h3 class="font-semibold">{{ __('أمر تغيير') }} #{{ $vo->number }} — {{ $vo->tr('title') }}</h3>
                <p class="text-xs tone-muted">{{ $vo->tr('reason') }}@if($vo->time_impact_days) · {{ __('يضيف') }} {{ $vo->time_impact_days }} {{ __('يوم للمدة') }}@endif</p>
            </div>
            <div class="flex items-center gap-2" data-no-unify>
                <span class="text-lg font-bold {{ (float) $vo->amount < 0 ? 'tone-muted' : 'tone-text' }}">{{ (float) $vo->amount > 0 ? '+' : '' }}{{ $fmt($vo->amount, 2) }}</span>
                <span class="px-2 py-0.5 rounded-full text-xs {{ $vo->status === 'approved' ? 'tone-solid' : ($vo->status === 'rejected' ? 'tone-outline' : 'tone-soft') }}">{{ $statusLabels[$vo->status] ?? $vo->status }}</span>
            </div>
        </div>

        @if($vo->items->isNotEmpty())
            <div class="overflow-x-auto mb-3"><table class="w-full text-sm">
                <thead><tr><th>{{ __('البند') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('سعر الوحدة') }}</th><th>{{ __('الإجمالي') }}</th></tr></thead>
                <tbody>
                    @foreach($vo->items as $line)
                        <tr><td>{{ $line->tr('description') }}</td><td>{{ (float) $line->quantity }} {{ $unitLabels[$line->unit] ?? $line->unit }}</td><td>{{ $fmt($line->unit_rate, 2) }}</td><td>{{ $fmt($line->total, 2) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif

        @if($vo->status === 'draft' && $canEdit)
            <form method="POST" action="{{ route('facility.projects.boq.store', $project) }}" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end mb-3">
                @csrf
                <input type="hidden" name="variation_order_id" value="{{ $vo->id }}">
                <div class="col-span-2 md:col-span-6">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'description', 'label' => __('بند جديد'), 'requiredFirst' => true]]])</div>
                <div><label>{{ __('الوحدة') }}</label><select name="unit" class="w-full">@foreach($unitLabels as $u => $l)<option value="{{ $u }}">{{ $l }}</option>@endforeach</select></div>
                <div><label>{{ __('الكمية') }}</label><input type="number" step="0.001" name="quantity" required class="w-full" title="{{ __('رقم سالب = حذف أو تخفيض كمية (أمر تغيير بالنقص)') }}" placeholder="{{ __('سالب = تخفيض') }}"></div>
                <div><label>{{ __('سعر الوحدة') }}</label><input type="number" step="0.01" min="0" name="unit_rate" required class="w-full"></div>
                <div><button class="btn btn-outline-secondary w-full">{{ __('إضافة بند') }}</button></div>
            </form>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('facility.projects.variations.decide', [$project, $vo]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('اعتماد أمر التغيير؟ بتنضاف قيمته للعقد وبنوده لجدول الكميات.')) }})">
                    @csrf <input type="hidden" name="decision" value="approved"><button class="btn btn-primary btn-sm">{{ __('اعتماد') }}</button>
                </form>
                <form method="POST" action="{{ route('facility.projects.variations.decide', [$project, $vo]) }}">
                    @csrf <input type="hidden" name="decision" value="rejected"><button class="btn btn-outline-secondary btn-sm">{{ __('رفض') }}</button>
                </form>
            </div>
        @endif
    </div>
@empty
    <p class="text-sm tone-muted text-center py-6">{{ __('لا توجد أوامر تغيير على هذا المشروع.') }}</p>
@endforelse
