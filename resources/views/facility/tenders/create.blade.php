@extends('facility.layouts.app')

@section('title', __('تحليل مناقصة جديدة'))

@section('content')
<div class="container mx-auto px-4 my-10">
    <div class="w-full max-w-4xl mx-auto bg-white rounded-md border border-gray-200 p-6">
        <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('تحليل مناقصة جديدة') }}</h1>

        <form id="tenderForm" method="POST" action="{{ route('facility.tenders.store') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @if($lead ?? null)
            <input type="hidden" name="lead_id" value="{{ $lead->id }}">
            <div class="rounded-md bg-teal-50 border border-teal-200 px-4 py-3 text-sm text-teal-800">{{ __('هذه المناقصة مرتبطة بالعميل المحتمل') }}: <strong>{{ $lead->name }}</strong></div>
            @endif

            <div>
                <label for="document" class="block text-sm font-medium text-gray-700 mb-1">{{ __('ملف كراسة الشروط (اختياري)') }}</label>
                <input type="file" id="document" name="document" accept=".txt,.docx,.xlsx,.xls,.pdf"
                       class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">
                <p class="text-xs text-gray-500 mt-1">{{ __('صيغ مدعومة: TXT, DOCX, XLSX, XLS, PDF') }}</p>
                @error('document')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                @include('components.translations-repeater', ['locales' => config('locales.available', []), 'namePrefix' => 'translations', 'fields' => [['key' => 'title', 'label' => __('اسم المناقصة'), 'requiredFirst' => true]], 'items' => (($lead ?? null) ? [['locale' => app()->getLocale(), 'title' => collect([$lead->project_type, $lead->location, $lead->name])->filter()->implode(' — ')]] : [])])
                @error('title')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="reference" class="block text-sm font-medium text-gray-700 mb-1">{{ __('الرقم المرجعي (اختياري)') }}</label>
                <input type="text" id="reference" name="reference" value="{{ old('reference') }}"
                       class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
                @error('reference')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="content" class="block text-sm font-medium text-gray-700 mb-1">{{ __('نص كراسة الشروط') }} <span class="text-gray-400 font-normal">{{ __('(مطلوب إذا لم ترفع ملفا)') }}</span></label>
                <p class="text-xs text-gray-500 mb-2">{{ __('الصق نص كراسة الشروط أو نبذة المناقصة لاستخراج المتطلبات والامتثال.') }}</p>
                <textarea id="content" name="content" rows="12"
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">{{ old('content') }}</textarea>
                @error('content')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center gap-3">
                <button id="analyzeBtn" type="submit" class="inline-flex items-center gap-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-medium py-2.5 px-4 rounded-md disabled:opacity-50 disabled:cursor-not-allowed">
                    <i id="analyzeSpinner" class="fas fa-spinner fa-spin hidden"></i>
                    <span id="analyzeLabel">{{ __('تحليل بالذكاء الاصطناعي') }}</span>
                </button>
                <a href="{{ route('facility.tenders.index') }}" class="text-gray-600 hover:text-gray-800 text-sm">{{ __('إلغاء') }}</a>
            </div>
            <p id="analyzeHint" class="hidden text-xs text-teal-600"><i class="fas fa-robot ml-1"></i>{{ __('جاري تحليل الكراسة بالذكاء الاصطناعي — قد يستغرق حتى 40 ثانية، لا تغلق الصفحة.') }}</p>
        </form>
        <script>
        document.getElementById('tenderForm').addEventListener('submit', function (e) {
            var doc = document.getElementById('document').files.length > 0;
            var content = document.getElementById('content').value.trim();
            if (!doc && !content) {
                e.preventDefault();
                document.getElementById('content').classList.add('border-red-500');
                alert(@js(__('ألصق نص الكراسة أو ارفع ملفا.')));
                return;
            }
            var btn = document.getElementById('analyzeBtn');
            btn.disabled = true;
            document.getElementById('analyzeSpinner').classList.remove('hidden');
            document.getElementById('analyzeLabel').textContent = @js(__('جاري التحليل...'));
            document.getElementById('analyzeHint').classList.remove('hidden');
        });
        </script>
    </div>
</div>
@endsection
