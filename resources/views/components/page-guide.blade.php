{{-- الشرح الصوتي الحي للصفحة. يعمل وحده في أول زيارة، وبالعربية فقط لأن الصوت مسجل بالعربية.
     ملف التنسيق هنا لا في @push لأن الـ layout يطبع الـ styles قبل أن يصل إلى هذا المكون.
     الغلاف aside وليس div حتى لا يغير ترتيب عناصر الصفحة التي يشير إليها الشرح (nth-of-type) --}}
<link rel="stylesheet" href="{{ asset('css/page-guide.css') }}?v={{ @filemtime(public_path('css/page-guide.css')) }}">
<aside class="page-guide" data-page-guide data-key="{{ $storageKey() }}" data-audio="{{ $fileUrl('mp3') }}" data-autoplay="{{ app()->getLocale() === 'ar' ? 1 : 0 }}">
    <button type="button" class="page-guide-open" data-guide-open>
        <i class="fas fa-circle-play" aria-hidden="true"></i> {{ __('شرح الصفحة') }}
    </button>
    <script type="application/json" data-guide-steps>@json($guide['steps'])</script>

    <div class="page-guide-ring" data-guide-ring aria-hidden="true" hidden></div>
    <div class="page-guide-cursor" data-guide-cursor aria-hidden="true" hidden><svg viewBox="0 0 24 30" width="30" height="38"><path d="M2 2v22l5.5-5 4 9 4-1.8-4-8.7H19z" fill="#141414" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/></svg></div>
    <div class="page-guide-bar" data-guide-bar role="region" aria-label="{{ __($guide['title']) }}" hidden>
        <p data-guide-text lang="ar" dir="rtl"></p>
        <div class="page-guide-actions">
            <button type="button" data-guide-sound hidden><i class="fas fa-volume-high" aria-hidden="true"></i> {{ __('شغل الصوت') }}</button>
            <button type="button" data-guide-pause data-pause="{{ __('إيقاف مؤقت') }}" data-resume="{{ __('متابعة') }}">{{ __('إيقاف مؤقت') }}</button>
            <button type="button" data-guide-close>{{ __('إنهاء الشرح') }}</button>
        </div>
    </div>
</aside>

@push('scripts')
    <script src="{{ asset('js/page-guide.js') }}?v={{ @filemtime(public_path('js/page-guide.js')) }}" defer></script>
@endpush
