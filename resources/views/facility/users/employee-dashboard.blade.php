@extends('facility.layouts.app')

@section('title', __('لوحة الموظف'))

@section('content')
<div class="fd-work">
    <h1>{{ __('لوحة الموظف') }}</h1>

    @php
        $canTasks = \App\Support\FacilityAccess::can(auth()->user(), 'tasks.view');
        $taskStatus = ['open' => __('مفتوحة'), 'assigned' => __('مسندة'), 'in_progress' => __('قيد التنفيذ')];
        $priorityLabel = ['high' => __('عالية'), 'medium' => __('متوسطة'), 'low' => __('منخفضة')];
    @endphp
    <div class="fd-metrics my-3">
        @foreach([
            ['overdue', __('مهام متأخرة'), 'fa-triangle-exclamation', null],
            ['due_today', __('مستحقة اليوم'), 'fa-calendar-day', null],
            ['high', __('أولوية عالية'), 'fa-flag', null],
            ['open', __('مهامي المفتوحة'), 'fa-list-check', null],
            ['to_decide', __('بانتظار قراري'), 'fa-stamp', route('facility.approval-requests.index')],
        ] as [$key, $label, $icon, $href])
            @continue($key === 'to_decide' && !$today_kpis['to_decide'])
            <{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif @class(['fd-late' => in_array($key, ['overdue', 'to_decide'], true) && $today_kpis[$key] > 0])>
                <i class="fas {{ $icon }}"></i>{{ $label }}
                <strong>{{ number_format($today_kpis[$key]) }}</strong>
            </{{ $href ? 'a' : 'div' }}>
        @endforeach
    </div>
    <div class="fd-panel my-3">
        <div class="fd-line mb-3">
            <h2 class="text-lg font-semibold">{{ __('مهامي') }}</h2>
            @if($canTasks)<a href="{{ route('facility.tasks.index') }}" class="text-sm tone-link">{{ __('كل المهام') }}</a>@endif
        </div>
        @forelse($myTasks as $t)
            <{{ $canTasks ? 'a' : 'div' }} @if($canTasks) href="{{ route('facility.tasks.show', $t) }}" @endif class="flex justify-between items-center py-2 border-b last:border-0 text-sm">
                <span>
                    <span class="font-semibold">{{ $t->getTranslatedName() ?: (__('enums.task_type.' . $t->type) !== 'enums.task_type.' . $t->type ? __('enums.task_type.' . $t->type) : $t->type) }}</span>
                    @if($t->project)<span class="tone-muted"> · {{ $t->project->title }}</span>@endif
                </span>
                <span class="text-xs {{ $t->deadline && $t->deadline->lt(today()) ? 'text-red-700 font-semibold' : 'tone-muted' }}">
                    {{ $taskStatus[$t->status] ?? $t->status }} · {{ __('أولوية') }} {{ $priorityLabel[$t->priority] ?? $t->priority }}@if($t->deadline) · {{ $t->deadline->isToday() ? __('اليوم') : $t->deadline->format('Y-m-d') }}@endif
                </span>
            </{{ $canTasks ? 'a' : 'div' }}>
        @empty
            <p class="text-sm tone-muted">{{ __('لا توجد مهام مفتوحة مسندة إليك.') }}</p>
        @endforelse
    </div>

    @if($myPendingApprovals->count())
        <div class="fd-panel my-3">
            <div class="fd-line mb-3">
                <h2 class="text-lg font-semibold">{{ __('طلباتي بانتظار الموافقة') }}</h2>
                <a href="{{ route('facility.approval-requests.index') }}" class="text-sm tone-link">{{ __('طلبات الموافقة') }}</a>
            </div>
            @foreach($myPendingApprovals as $a)
                <div class="flex justify-between py-2 border-b last:border-0 text-sm">
                    <span>{{ __(\App\Support\ApprovalChain::TYPES[$a->type][0] ?? $a->type) }} — {{ $a->payload['summary'] ?? '' }}</span>
                    <span class="tone-muted">{{ number_format((float) $a->amount, 2) }} {{ __('ر.س') }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if($stats['total_products'] ?? 0)
    <div class="fd-metrics my-3">
        @foreach([
            ['total_products', __('مشاريعي'), 'fa-building'],
            ['needs_attention', __('مشاريع تحتاج تحسين'), 'fa-triangle-exclamation'],
            ['total_bookings', __('الحجوزات'), 'fa-calendar-check'],
            ['total_views', __('المشاهدات'), 'fa-eye'],
        ] as [$key, $label, $icon])
            <div @class(['fd-late' => $key === 'needs_attention' && !empty($stats[$key])])>
                <i class="fas {{ $icon }}"></i>{{ $label }}
                <strong>{{ number_format($stats[$key] ?? 0) }}</strong>
            </div>
        @endforeach
    </div>
    <div class="fd-panel">
        <div class="fd-line mb-3">
            <h2 class="text-lg font-semibold text-gray-800">{{ __('مشاريعي') }}</h2>
            <a href="{{ route('facility.products.index', ['seller_user_id' => $user->id]) }}" class="text-sm text-blue-600 hover:text-blue-800">{{ __('مشاهدة في قائمة العقارات') }}</a>
        </div>

        @if($products->count())
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المشروع') }}</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المالك') }}</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحالة') }}</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('الحجوزات') }}</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('المشاهدات') }}</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('تحتاج تحسين؟') }}</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200 text-xs">
                        @foreach($products as $product)
                            @php
                                // يحتاج تحسين إذا لم تكن هناك صورة رئيسية أو لا توجد إحداثيات موقع
                                $needsAttention = !$product->main_image || !$product->latitude || !$product->longitude;
                            @endphp
                            <tr>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    <div class="font-medium text-gray-800">{{ $product->title ?? $product->address }}</div>
                                    <div class="text-gray-500">{{ $product->category ? $product->category->getTranslatedName(app()->getLocale()) : __('بدون تصنيف') }}</div>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    {{ $product->propertyOwner?->name ?? $product->owner?->name ?? __('غير محدد') }}
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    {{ $product->status ? $product->status->getTranslatedName(app()->getLocale()) : __('غير محدد') }}
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap text-center">
                                    {{ (int) $product->bookings_count }}
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap text-center">
                                    {{ (int) $product->views_count }}
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    @if($needsAttention)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-red-50 text-red-700 border border-red-200 text-[11px]">
                                            {{ __('تحتاج تحسين') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-green-50 text-green-700 border border-green-200 text-[11px]">
                                            {{ __('جيدة') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap text-left">
                                    <a href="{{ route('facility.products.edit', $product) }}" class="text-blue-600 hover:text-blue-800 text-xs">{{ __('تعديل') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $products->links() }}
            </div>
        @else
            <p class="text-sm text-gray-500">{{ __('لا توجد مشاريع مرتبطة بك كمسوق مسؤول حتى الآن.') }}</p>
        @endif
    </div>
    @endif
</div>
@endsection
