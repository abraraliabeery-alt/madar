{{-- الجدول الزمني: مراحل بتواريخ ووزن، الإنجاز الفعلي مقابل المخطط حتى اليوم، والمتأخر يتميز --}}
@php
    $minDate = $phases->min('start_date');
    $maxDate = $phases->max('end_date');
    $span = $minDate && $maxDate ? max(1, $minDate->diffInDays($maxDate)) : 1;
    $todayPos = $minDate ? min(100, max(0, round($minDate->diffInDays(now(), false) / $span * 100))) : null;
@endphp
@if($canSchedule)
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-4"><i class="fas fa-plus ml-1 tone-text"></i>{{ __('مرحلة جديدة') }}</h2>
    <form method="POST" action="{{ route('facility.projects.phases.store', $project) }}" class="grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
        @csrf
        <div class="col-span-2 md:col-span-5">@include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'name', 'label' => __('اسم المرحلة'), 'requiredFirst' => true, 'placeholder' => __('مثال: الأعمال الإنشائية')]]])</div>
        <div><label>{{ __('البداية') }}</label><input type="date" name="start_date" required class="w-full"></div>
        <div><label>{{ __('النهاية') }}</label><input type="date" name="end_date" required class="w-full"></div>
        <div><label>{{ __('الوزن') }}</label><input type="number" min="1" max="100" name="weight" value="1" class="w-full" title="{{ __('حجم المرحلة من المشروع') }}"></div>
        <div class="col-span-2 md:col-span-5"><button class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('إضافة') }}</button></div>
    </form>
</div>
@endif

@if($canSchedule)
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <h2 class="text-sm font-semibold mb-3"><i class="fas fa-right-left ml-1 tone-text"></i>{{ __('تبادل الجدول مع MS Project وPrimavera') }}</h2>
    <div class="flex flex-wrap items-end gap-3">
        <form method="POST" action="{{ route('facility.projects.phases.schedule-import', $project) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
            @csrf
            <div><label>{{ __('ملف الجدول (.xml / .xer)') }}</label><input type="file" name="file" accept=".xml,.xer" required></div>
            <div><label>{{ __('ترميز XER') }}</label><select name="encoding"><option value="auto">{{ __('تلقائي') }}</option><option>UTF-8</option><option>Windows-1256</option><option>Windows-1252</option></select></div>
            <button class="btn btn-primary"><i class="fas fa-file-import me-1"></i>{{ __('معاينة الاستيراد') }}</button>
        </form>
        @if($phases->isNotEmpty())
        <div class="flex gap-2 ms-auto">
            <a class="btn" href="{{ route('facility.projects.phases.schedule-export', [$project, 'mspdi']) }}"><i class="fas fa-download me-1"></i>MS Project XML</a>
            <a class="btn" href="{{ route('facility.projects.phases.schedule-export', [$project, 'p6xml']) }}"><i class="fas fa-download me-1"></i>P6 XML</a>
            <a class="btn" href="{{ route('facility.projects.phases.schedule-export', [$project, 'xer']) }}"><i class="fas fa-download me-1"></i>XER</a>
        </div>
        @endif
    </div>
</div>
@endif

@if($phases->isEmpty())
    <p class="text-sm tone-muted text-center py-6">{{ __('أضف مراحل المشروع بتواريخها، وبيبان لك إذا المشروع ماشي حسب الخطة أو متأخر.') }}</p>
@else
    <div class="bg-white rounded-lg shadow-sm p-5">
        <div class="space-y-4">
            @foreach($phases as $ph)
                @php
                    $left = $minDate && $ph->start_date ? round($minDate->diffInDays($ph->start_date) / $span * 100) : 0;
                    $width = $ph->start_date && $ph->end_date ? max(2, round($ph->start_date->diffInDays($ph->end_date) / $span * 100)) : 100;
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                    <div class="md:col-span-3">
                        <p class="font-semibold text-sm">{{ $ph->tr('name') }} @if($ph->is_late)<span class="text-xs tone-text"><i class="fas fa-triangle-exclamation"></i> {{ __('متأخرة') }}</span>@endif</p>
                        <p class="text-xs tone-muted">{{ $ph->start_date?->format('Y-m-d') }} ← {{ $ph->end_date?->format('Y-m-d') }} · {{ __('المخطط اليوم') }} {{ $ph->planned_progress }}%</p>
                    </div>
                    <div class="md:col-span-6">
                        <div class="relative h-7 rounded-lg tone-faint">
                            @if($todayPos !== null)<div class="absolute top-0 bottom-0" style="inset-inline-start:{{ $todayPos }}%;border-inline-start:2px dashed var(--brand-brown);opacity:.5" title="{{ __('اليوم') }}"></div>@endif
                            <div class="absolute top-1 bottom-1 rounded-md tone-track" style="inset-inline-start:{{ $left }}%;width:{{ $width }}%">
                                <div class="h-full rounded-md tone-bar" style="width:{{ $ph->progress }}%"></div>
                            </div>
                        </div>
                    </div>
                    @if(!$canSchedule)
                    <div class="md:col-span-3 text-sm font-bold text-center">{{ $ph->progress }}%</div>
                    @else
                    <form method="POST" action="{{ route('facility.projects.phases.update', [$project, $ph]) }}" class="md:col-span-3 flex items-center gap-2" data-no-unify>
                        @csrf @method('PUT')
                        <input type="range" min="0" max="100" step="5" name="progress" value="{{ $ph->progress }}" class="flex-1" oninput="this.nextElementSibling.textContent=this.value+'%'" style="accent-color:var(--brand-brown)">
                        <span class="text-sm font-bold w-12 text-center">{{ $ph->progress }}%</span>
                        <button class="text-xs px-3 py-1.5 rounded-lg tone-solid" title="{{ __('حفظ الإنجاز') }}"><i class="fas fa-check"></i></button>
                    </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif
