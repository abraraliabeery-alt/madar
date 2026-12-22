@extends('facility.layouts.app')

@section('title', __('سجل التدقيق'))

@php use App\Support\AuditTrail; @endphp

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('سجل التدقيق') }}</h1>
        <p class="text-sm tone-muted">{{ __('كل إنشاء وتعديل وحذف على المستندات المالية والتشغيلية: من قام به، ومتى، ومن أين، وما القيمة قبل وبعد. السجل للقراءة فقط ولا يحذف.') }}</p>
    </div>

    <form method="GET" class="bg-white rounded-lg shadow-sm p-4 mb-4 grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
        <div>
            <label>{{ __('المستخدم') }}</label>
            <select name="user_id" class="w-full">
                <option value="">{{ __('الكل') }}</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label>{{ __('نوع المستند') }}</label>
            <select name="type" class="w-full">
                <option value="">{{ __('الكل') }}</option>
                @foreach($types as $key => $t)
                    <option value="{{ $key }}" @selected(request('type') === $key)>{{ $t['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label>{{ __('العملية') }}</label>
            <select name="event" class="w-full">
                <option value="">{{ __('الكل') }}</option>
                @foreach(AuditTrail::EVENTS as $key => $label)
                    <option value="{{ $key }}" @selected(request('event') === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
        <div><label>{{ __('من تاريخ') }}</label><input type="date" name="from" value="{{ request('from') }}" class="w-full"></div>
        <div><label>{{ __('إلى تاريخ') }}</label><input type="date" name="to" value="{{ request('to') }}" class="w-full"></div>
        <div class="flex gap-2">
            @if(request('id'))<input type="hidden" name="id" value="{{ request('id') }}">@endif
            <button class="btn btn-primary flex-1"><i class="fas fa-filter me-1"></i>{{ __('تصفية') }}</button>
            <a href="{{ route('facility.audit.index') }}" class="btn btn-outline-secondary" title="{{ __('مسح') }}"><i class="fas fa-xmark"></i></a>
        </div>
    </form>

    @if(request('id') && request('type') && isset($types[request('type')]))
        <div class="rounded-lg tone-soft p-3 text-sm mb-4"><i class="fas fa-clock-rotate-left ml-1"></i>{{ __('تاريخ التغييرات على') }} {{ $types[request('type')]['label'] }} #{{ request('id') }}</div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr>
                    <th>{{ __('الوقت') }}</th>
                    <th>{{ __('المستخدم') }}</th>
                    <th>{{ __('العملية') }}</th>
                    <th>{{ __('المستند') }}</th>
                    <th>{{ __('التغييرات') }}</th>
                    <th>{{ __('من وين') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    @php
                        $old = $log->old_values ?? [];
                        $new = $log->new_values ?? [];
                        $fields = array_unique(array_merge(array_keys($old), array_keys($new)));
                        $typeKey = class_basename($log->auditable_type);
                    @endphp
                    <tr class="align-top">
                        <td class="whitespace-nowrap" dir="ltr">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                        <td class="whitespace-nowrap">{{ $log->user?->name ?? __('النظام') }}</td>
                        <td class="whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $log->event === 'deleted' || $log->event === 'rejected' ? 'tone-outline' : 'tone-soft' }}">{{ __(AuditTrail::EVENTS[$log->event] ?? $log->event) }}</span>
                        </td>
                        <td class="whitespace-nowrap">
                            <a href="{{ route('facility.audit.index', ['type' => $typeKey, 'id' => $log->auditable_id]) }}" title="{{ __('كل تغييرات هذا المستند') }}">{{ AuditTrail::label($log->auditable_type) }} #{{ $log->auditable_id }}</a>
                        </td>
                        <td>
                            @if($fields)
                                <details @if(count($fields) <= 3) open @endif>
                                    <summary class="cursor-pointer text-xs tone-muted">{{ count($fields) }} {{ __('حقل') }}</summary>
                                    <dl class="text-xs mt-1 space-y-0.5">
                                        @foreach(array_slice($fields, 0, 25) as $f)
                                            <div>
                                                <dt class="inline font-semibold">{{ AuditTrail::fieldLabel($f) }}:</dt>
                                                @if($log->event === 'updated' || $log->event === 'permissions' || $log->event === 'members')
                                                    <dd class="inline"><span class="line-through tone-muted">{{ \Illuminate\Support\Str::limit(AuditTrail::display($f, $old[$f] ?? null), 80) }}</span> ← <span>{{ \Illuminate\Support\Str::limit(AuditTrail::display($f, $new[$f] ?? null), 80) }}</span></dd>
                                                @else
                                                    <dd class="inline">{{ \Illuminate\Support\Str::limit(AuditTrail::display($f, $new[$f] ?? $old[$f] ?? null), 80) }}</dd>
                                                @endif
                                            </div>
                                        @endforeach
                                    </dl>
                                </details>
                            @else
                                <span class="tone-muted">—</span>
                            @endif
                        </td>
                        <td class="text-xs tone-muted whitespace-nowrap" dir="ltr">{{ $log->ip_address ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center tone-muted py-6">{{ __('لا توجد سجلات مطابقة') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</div>
@endsection
