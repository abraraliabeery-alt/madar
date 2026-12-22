@extends('facility.layouts.app')

@section('title', $tender->title)

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="w-full max-w-5xl mx-auto">
        <div class="flex justify-between items-start mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">{{ $tender->title }}</h1>
                @if($tender->reference)
                    <p class="text-sm text-gray-500 mt-1">{{ __('المرجع:') }} {{ $tender->reference }}</p>
                @endif
                @if($tender->data['file_path'] ?? false)
                    <p class="text-sm mt-1">
                        <a href="{{ asset('storage/' . $tender->data['file_path']) }}" target="_blank" class="text-teal-600 hover:text-teal-800 underline">{{ __('تحميل الملف المرفق') }}</a>
                    </p>
                @endif
            </div>
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $tender->status === 'analyzed' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                    {{ $tender->status === 'analyzed' ? __('تم التحليل') : __('مسودة') }}
                </span>
                <a href="{{ route('facility.tenders.index') }}" class="text-sm text-gray-600 hover:text-gray-800">{{ __('العودة للقائمة') }}</a>
                <a href="{{ route('facility.tenders.respond', $tender) }}" class="text-sm text-teal-600 hover:text-teal-800">{{ __('كتابة رد') }}</a>
                <form method="POST" action="{{ route('facility.tenders.destroy', $tender) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('هل أنت متأكد؟')) }})">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-red-600 hover:text-red-800">{{ __('حذف') }}</button>
                </form>
            </div>
        </div>

        @if($tender->data['extraction_error'] ?? false)
            <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-md p-4 mb-6">
                <p class="font-medium">{{ __('لم يكتمل التحليل الذكي') }}</p>
                <p class="text-sm">{{ $tender->data['extraction_error'] }}</p>
                <form method="POST" action="{{ route('facility.tenders.reanalyze', $tender) }}" class="mt-3">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 bg-yellow-600 hover:bg-yellow-700 text-white text-xs font-medium py-1.5 px-3 rounded-md">
                        <i class="fas fa-redo"></i> {{ __('إعادة التحليل') }}
                    </button>
                </form>
            </div>
        @endif

        @if(!empty($tender->data['summary']))
            <div class="bg-white rounded-md border border-gray-200 p-6 mb-6">
                <h2 class="text-lg font-semibold text-gray-800 mb-3">{{ __('ملخص المناقصة') }}</h2>
                <p class="text-gray-700 leading-relaxed">{{ $tender->data['summary'] }}</p>
            </div>
        @endif

        @if(!empty($tender->data['requirements']))
            <div class="bg-white rounded-md border border-gray-200 overflow-hidden">
                <h2 class="text-lg font-semibold text-gray-800 p-4 border-b border-gray-100">{{ __('مصفوفة الامتثال') }}</h2>
                <table class="w-full text-sm text-right">
                    <thead class="bg-gray-50 text-gray-700">
                        <tr>
                            <th class="px-4 py-3 w-16">#</th>
                            <th class="px-4 py-3">{{ __('المتطلب') }}</th>
                            <th class="px-4 py-3">{{ __('الوصف') }}</th>
                            <th class="px-4 py-3">{{ __('المصدر') }}</th>
                            <th class="px-4 py-3">{{ __('الأولوية') }}</th>
                            <th class="px-4 py-3">{{ __('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($tender->data['requirements'] as $index => $requirement)
                            <tr class="border-t border-gray-100">
                                <td class="px-4 py-3 text-gray-500">{{ $requirement['id'] ?? ($index + 1) }}</td>
                                <td class="px-4 py-3 font-medium">{{ $requirement['title'] ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $requirement['description'] ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-400 text-xs">{{ !empty($requirement['source_quote']) ? '«'.$requirement['source_quote'].'»' : '—' }}</td>
                                <td class="px-4 py-3">
                                    @php($prio = $requirement['priority'] ?? null)
                                    {{ match($prio) { 'high' => __('عالية'), 'medium' => __('متوسطة'), 'low' => __('منخفضة'), default => $prio ?? '—' } }}
                                </td>
                                <td class="px-4 py-3">
                                    @php($status = $requirement['compliance_status'] ?? 'unknown')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                        {{ match($status) {
                                            'compliant' => 'bg-green-100 text-green-800',
                                            'partial' => 'bg-yellow-100 text-yellow-800',
                                            'non_compliant' => 'bg-red-100 text-red-800',
                                            default => 'bg-gray-100 text-gray-800',
                                        } }}">
                                        {{ match($status) {
                                            'compliant' => __('متوافق'),
                                            'partial' => __('جزئي'),
                                            'non_compliant' => __('غير متوافق'),
                                            default => __('غير محدد'),
                                        } }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if(empty($tender->data['summary']) && empty($tender->data['requirements']))
            <div class="bg-gray-50 border border-gray-200 rounded-md p-6 text-center text-gray-600">
                <p class="mb-3">{{ __('لم يتم استخراج المتطلبات بعد. تأكد من نص المناقصة أو أعد المحاولة.') }}</p>
                <form method="POST" action="{{ route('facility.tenders.reanalyze', $tender) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-medium py-2 px-4 rounded-md">
                        <i class="fas fa-redo"></i> {{ __('إعادة التحليل') }}
                    </button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
