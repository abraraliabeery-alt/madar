@extends('facility.layouts.app')
@section('title', __($title))
@section('content')
<div class="container py-4" dir="rtl">
    <h1 class="h3 mb-3">{{ __($title) }}</h1>
    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @if($mode === 'index')
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a class="btn btn-primary" href="{{ route($prefix.'.create') }}">{{ __('إضافة') }}</a>
            <form method="GET" class="d-flex gap-2">
                <input class="form-control" aria-label="{{ __('بحث بالاسم') }}" name="search" value="{{ request('search') }}" placeholder="{{ __('بحث بالاسم') }}">
                <button class="btn btn-outline-secondary">{{ __('بحث') }}</button>
            </form>
        </div>
        <table class="table"><thead><tr><th>{{ __('الاسم') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
        @forelse($records as $row)
            <tr><td><a href="{{ route($prefix.'.show',$row) }}">{{ $row->{$nameField} }}</a></td>
                <td>{{ $row->status ? __(($row instanceof \App\Models\Budget ? \App\Models\Budget::getStatuses() : \App\Models\AccountingPeriod::getStatuses())[$row->status] ?? $row->status) : ($row->is_active ? __('نشط') : __('غير نشط')) }}</td></tr>
        @empty
            <tr><td colspan="2">{{ __('لا توجد سجلات مطابقة') }}</td></tr>
        @endforelse
        </tbody></table>
        {{ $records->links() }}
    @else
        <a href="{{ route($prefix.'.index') }}">{{ __('العودة إلى القائمة') }}</a>
        @if($mode === 'show')
            <dl class="mt-3">
                @foreach($fields as $key => $field)
                    @php($value=$record->{$key})
                    <dt>{{ __($field[0]) }}</dt><dd>{{ is_array($field[1] ?? null) ? ($field[1][(string)(is_bool($value) ? (int)$value : $value)] ?? '—') : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ?? '—')) }}</dd>
                @endforeach
            </dl>
            <div class="d-flex gap-2 flex-wrap">
                @if($canEdit)<a href="{{ route($prefix.'.edit',$record) }}" class="btn btn-primary">{{ __('تعديل') }}</a>@endif
                @foreach($actions as $action => $label)
                    <form method="POST" action="{{ route($prefix.'.'.$action,$record) }}">@csrf<button class="btn btn-outline-primary">{{ __($label) }}</button></form>
                @endforeach
                @if($canDelete)
                    <form method="POST" action="{{ route($prefix.'.destroy',$record) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('تأكيد حذف السجل؟')) }})">@csrf @method('DELETE')<button class="btn btn-outline-danger">{{ __('حذف') }}</button></form>
                @endif
            </div>
        @else
            <form class="mt-3" method="POST" action="{{ $record->exists ? route($prefix.'.update',$record) : route($prefix.'.store') }}">
                @csrf
                @if($record->exists) @method('PUT') @endif
                @if(!empty($translated))
                    @include('components.translations-repeater', [
                        'locales' => config('locales.available', []),
                        'namePrefix' => 'translations',
                        'items' => \App\Support\Translations::items($record, $translated),
                        'fields' => collect($translated)->map(fn ($k, $i) => ['key' => $k, 'label' => __($fields[$k][0] ?? $k), 'requiredFirst' => $i === 0, 'type' => $i === 0 ? 'input' : 'textarea', 'rows' => 3])->all(),
                    ])
                @endif
                @foreach($fields as $key => $field)
                    @continue(in_array($key, $translated ?? [], true))
                    @php($value=$record->{$key})
                    @php($value=old($key,$value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (is_bool($value) ? (int)$value : $value)))
                    <div class="mb-3">
                        <label class="form-label" for="{{ $key }}">{{ __($field[0]) }}</label>
                        @if(is_array($field[1] ?? null))
                            <select class="form-select" id="{{ $key }}" name="{{ $key }}">@foreach($field[1] as $option => $label)<option value="{{ $option }}" @selected((string)$value === (string)$option)>{{ __($label) }}</option>@endforeach</select>
                        @else
                            <input class="form-control" id="{{ $key }}" name="{{ $key }}" type="{{ $field[1] ?? 'text' }}" value="{{ $value }}" @if(($field[1] ?? '') === 'number') step="any" min="0" @endif>
                        @endif
                    </div>
                @endforeach
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </form>
        @endif
    @endif
</div>
@endsection
