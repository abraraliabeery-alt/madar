{{-- تنقل قسم الموارد البشرية --}}
@php
    $hrTabs = [
        ['route' => 'facility.hr.employees.index', 'match' => 'facility.hr.employees.*', 'icon' => 'fa-id-card', 'label' => __('الموظفون')],
        ['route' => 'facility.hr.attendance', 'match' => 'facility.hr.attendance*', 'icon' => 'fa-calendar-check', 'label' => __('الحضور اليومي')],
        ['route' => 'facility.hr.payroll.index', 'match' => 'facility.hr.payroll.*', 'icon' => 'fa-money-check-dollar', 'label' => __('مسير الرواتب')],
    ];
@endphp
<div class="flex flex-wrap gap-2 mb-6" data-no-unify>
    @foreach($hrTabs as $tab)
        @php $on = request()->routeIs($tab['match']); @endphp
        <a href="{{ route($tab['route']) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold {{ $on ? 'tone-solid' : 'tone-outline' }}" style="text-decoration:none">
            <i class="fas {{ $tab['icon'] }}"></i>{{ $tab['label'] }}
        </a>
    @endforeach
</div>
