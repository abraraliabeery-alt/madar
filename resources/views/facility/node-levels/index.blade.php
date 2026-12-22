@extends('facility.layouts.app')

@section('title', __('مستويات المشاريع'))

@section('content')
<div class="container mx-auto px-4 py-6">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مستويات المشاريع') }}</h1>
            <p class="text-sm" style="max-width:70ch">{{ __('سم مستويات مشاريعك بأسماء شركتك (مثلا: أرض، مشروع، عمارة، شقة، غرفة — أو: مشروع، مرحلة، مبنى، طابق، بند) وحدد أي مستوى يأتي تحت أي مستوى. الاسم لك؛ وما يفعله المستوى تحدده الخيارات: هل هو المشروع، هل يباع، هل له مساحة.') }}</p>
        </div>
        <a href="{{ route('facility.node-levels.create') }}" class="btn btn-primary"><i class="fas fa-plus me-1"></i>{{ __('إضافة مستوى') }}</a>
    </div>

    @if($errors->any())
        <div class="bg-red-50 text-red-700 rounded-lg p-3 mb-4 text-sm">{{ $errors->first() }}</div>
    @endif

    <div class="bg-white rounded-lg shadow-sm overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-right">
                    <th class="p-3">{{ __('المستوى') }}</th>
                    <th class="p-3">{{ __('يأتي تحته') }}</th>
                    <th class="p-3">{{ __('الخيارات') }}</th>
                    <th class="p-3">{{ __('العناصر') }}</th>
                    <th class="p-3">{{ __('الحقول') }}</th>
                    <th class="p-3"></th>
                </tr>
            </thead>
            <tbody>
            @forelse($levels as $l)
                <tr class="border-t">
                    <td class="p-3">
                        <i class="{{ $l->icon ?: 'fas fa-cube' }} ml-1 tone-text"></i>
                        <span class="font-semibold">{{ $l->getTranslatedName() }}</span>
                        <span class="text-xs tone-muted">/ {{ $l->getTranslatedPluralName() }}</span>
                        @unless($l->is_active)<span class="px-2 py-0.5 rounded-full tone-outline text-xs">{{ __('معطل') }}</span>@endunless
                    </td>
                    <td class="p-3">
                        @forelse($l->children as $c)
                            <span class="px-2 py-0.5 rounded-full tone-soft text-xs">{{ $levels->firstWhere('id', $c->id)?->getTranslatedName() ?? $c->getTranslatedName() }}</span>
                        @empty
                            <span class="tone-muted text-xs">{{ __('لا شيء (آخر مستوى)') }}</span>
                        @endforelse
                    </td>
                    <td class="p-3 text-xs">
                        @if($l->is_project_root)<span class="px-2 py-0.5 rounded-full tone-soft">{{ __('هو المشروع') }}</span>@endif
                        @if($l->is_sellable)<span class="px-2 py-0.5 rounded-full tone-soft">{{ __('يباع / يؤجر') }}</span>@endif
                        @if($l->has_area)<span class="px-2 py-0.5 rounded-full tone-outline">{{ __('له مساحة') }}</span>@endif
                    </td>
                    <td class="p-3">{{ $l->products_count }}</td>
                    <td class="p-3"><a href="{{ route('facility.attributes.index', ['level_id' => $l->id]) }}">{{ $l->fields_count }} <i class="fas fa-sliders text-xs"></i></a></td>
                    <td class="p-3 whitespace-nowrap">
                        <a href="{{ route('facility.node-levels.edit', $l) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-pen"></i></a>
                        <form method="POST" action="{{ route('facility.node-levels.destroy', $l) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('حذف المستوى؟')) }})">
                            @csrf @method('DELETE')
                            <button class="btn btn-outline-secondary btn-sm" @disabled($l->products_count > 0) title="{{ $l->products_count > 0 ? __('عليه عناصر: عطله بدل الحذف') : '' }}"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-4 text-center tone-muted">{{ __('لا توجد مستويات بعد. أضف مستوى أو طبق قالبا.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('facility.node-levels.template') }}" class="bg-white rounded-lg shadow-sm p-5 flex flex-wrap items-end gap-3">
        @csrf
        <div>
            <h2 class="text-sm font-semibold mb-1"><i class="fas fa-wand-magic-sparkles ml-1 tone-text"></i>{{ __('تطبيق قالب جاهز') }}</h2>
            <p class="text-xs tone-muted mb-2">{{ __('يضيف المستويات الناقصة فقط؛ ما عدلته من أسماء يبقى كما هو.') }}</p>
            <select name="template">
                @foreach($templates as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-outline-primary"><i class="fas fa-check me-1"></i>{{ __('تطبيق القالب') }}</button>
    </form>
</div>
@endsection
