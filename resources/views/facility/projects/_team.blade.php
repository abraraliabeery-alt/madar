{{-- فريق الموقع: العمالة المسندة لهذا المشروع وحضور اليوم --}}
@php
    $monthly = $siteTeam->sum(fn ($e) => $e->monthly_total);
    // salaries are payroll data
    $seePay = \App\Support\FacilityAccess::can(auth()->user(), ['payroll.view', 'hr.edit']);
@endphp
<div class="bg-white rounded-lg shadow-sm p-5 mb-6">
    <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
        <h2 class="text-sm font-semibold"><i class="fas fa-people-group ml-1 tone-text"></i>{{ __('فريق الموقع') }}
            <span class="tone-muted text-xs font-normal">— {{ $siteTeam->count() }} {{ __('موظف') }} · {{ __('حاضر اليوم') }} {{ $todayAttendance }}@if($seePay) · {{ number_format($monthly) }} {{ __('ر.س شهريا') }}@endif</span>
        </h2>
        <div class="flex gap-2">
            <a href="{{ route('facility.hr.attendance', ['product_id' => $project->id]) }}" class="text-xs px-3 py-1.5 rounded-lg bg-indigo-600 text-white"><i class="fas fa-calendar-check ml-1"></i>{{ __('سجل حضور اليوم') }}</a>
            <a href="{{ route('facility.hr.employees.index', ['product_id' => $project->id]) }}" class="text-xs px-3 py-1.5 rounded-lg">{{ __('الكل') }}</a>
        </div>
    </div>
    @if($siteTeam->isEmpty())
        <p class="text-sm tone-muted">{{ __('لا توجد عمالة مسندة لهذا المشروع.') }} <a href="{{ route('facility.hr.employees.create') }}" class="tone-text">{{ __('أضف موظف') }}</a></p>
    @else
        <div class="flex flex-wrap gap-2">
            @foreach($siteTeam->take(12) as $e)
                @php $warn = count($e->expiringDocuments(30)) > 0; @endphp
                <a href="{{ route('facility.hr.employees.show', $e) }}" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs {{ $warn ? 'tone-alert' : 'tone-outline' }}" style="text-decoration:none" title="{{ $e->job_title }}">
                    @if($warn)<i class="fas fa-passport"></i>@endif{{ $e->name }}
                </a>
            @endforeach
            @if($siteTeam->count() > 12)<span class="text-xs tone-muted self-center">+{{ $siteTeam->count() - 12 }}</span>@endif
        </div>
    @endif
</div>
