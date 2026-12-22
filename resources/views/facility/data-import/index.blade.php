@extends('facility.layouts.app')

@section('title', __('ترحيل البيانات'))

@section('content')
<div class="container mx-auto px-4 my-8 max-w-6xl space-y-6">
    <div>
        <h1 class="text-xl font-bold text-gray-800">{{ __('ترحيل البيانات من نظامك السابق') }}</h1>
        <p class="text-sm text-gray-500">{{ __('نزل القالب، املأه أو صدر بياناتك من النظام القديم إلى Excel/CSV، ثم ارفعه واربط الأعمدة. لا يحفظ شيء حتى تنجح كل الأسطر، وتستطيع التراجع عن أي دفعة كاملة لاحقا.') }}</p>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3">{{ $errors->first() }}</div>@endif

    <div class="bg-white rounded-lg shadow p-5">
        <h2 class="font-semibold text-gray-800 mb-1">{{ __('الترتيب المقترح') }}</h2>
        <p class="text-xs text-gray-500 mb-4">{{ __('دليل الحسابات أولا ثم الأرصدة الافتتاحية، ثم العملاء والموردون والموظفون، ثم الفواتير المفتوحة والمشاريع.') }}</p>
        <div class="grid md:grid-cols-2 gap-3">
            @foreach($entities as $key => $e)
            <div class="border rounded-lg p-3 flex justify-between items-start gap-3">
                <div>
                    <div class="font-medium text-gray-800">{{ $loop->iteration }}. {{ $e->label() }}</div>
                    <div class="text-xs text-gray-500 mt-1">{{ $e->notes() }}</div>
                </div>
                <a href="{{ route('facility.data-import.template', $key) }}" class="shrink-0 text-xs bg-gray-100 hover:bg-gray-200 rounded px-3 py-1.5"><i class="fas fa-download"></i> {{ __('القالب') }}</a>
            </div>
            @endforeach
        </div>
    </div>

    <form method="POST" action="{{ route('facility.data-import.store') }}" enctype="multipart/form-data" class="bg-white rounded-lg shadow p-5 flex flex-wrap items-end gap-4">
        @csrf
        <label class="text-sm">{{ __('نوع البيانات') }}
            <select name="entity" class="block mt-1 border rounded px-3 py-2" required>
                @foreach($entities as $key => $e)<option value="{{ $key }}" @selected(old('entity') === $key)>{{ $e->label() }}</option>@endforeach
            </select>
        </label>
        <label class="text-sm">{{ __('الملف (xlsx أو xls أو csv)') }}
            <input type="file" name="file" accept=".xlsx,.xls,.csv,.ods" class="block mt-1 text-sm" required>
        </label>
        <button class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-5 py-2 text-sm">{{ __('رفع ومتابعة') }}</button>
    </form>

    <div class="bg-white rounded-lg shadow p-5">
        <h2 class="font-semibold text-gray-800 mb-3">{{ __('دفعات الاستيراد') }}</h2>
        @if($batches->isEmpty())
            <p class="text-sm text-gray-500">{{ __('لا توجد دفعات بعد.') }}</p>
        @else
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-gray-500 text-xs"><tr class="border-b">
                <th class="text-start py-2">#</th><th class="text-start">{{ __('النوع') }}</th><th class="text-start">{{ __('الملف') }}</th>
                <th class="text-start">{{ __('الأسطر') }}</th><th class="text-start">{{ __('بواسطة') }}</th><th class="text-start">{{ __('التاريخ') }}</th><th class="text-start">{{ __('الحالة') }}</th><th></th>
            </tr></thead>
            <tbody>
            @foreach($batches as $b)
            <tr class="border-b last:border-0">
                <td class="py-2">{{ $b->id }}</td>
                <td>{{ isset($entities[$b->entity]) ? $entities[$b->entity]->label() : $b->entity }}</td>
                <td class="text-xs text-gray-600">{{ $b->file_name }}</td>
                <td>{{ number_format($b->row_count) }}</td>
                <td class="text-xs">{{ $b->user_name }}</td>
                <td class="text-xs">{{ \Illuminate\Support\Carbon::parse($b->created_at)->format('Y-m-d H:i') }}</td>
                <td>
                    @if($b->status === 'committed')<span class="text-xs bg-green-100 text-green-800 rounded px-2 py-0.5">{{ __('مستورد') }}</span>
                    @else<span class="text-xs bg-gray-100 text-gray-600 rounded px-2 py-0.5">{{ __('تم التراجع') }}</span>@endif
                </td>
                <td class="text-end">
                    @if($b->status === 'committed')
                    <form method="POST" action="{{ route('facility.data-import.rollback', $b->id) }}" onsubmit="return confirm('{{ __('سيحذف كل ما أنشأته هذه الدفعة. متابعة؟') }}')">
                        @csrf
                        <button class="text-xs text-red-600 hover:underline">{{ __('تراجع عن الدفعة') }}</button>
                    </form>
                    @endif
                </td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
</div>
@endsection
