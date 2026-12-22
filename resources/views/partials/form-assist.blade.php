{{-- One voice panel per form, AI writing and translation inside forms (public/js/form-assist.js). Every text goes through __(). --}}
@php
    $faAi = \App\Http\Controllers\FormAssistController::allowed();
    $faConfig = [
        'csrf' => csrf_token(),
        'write' => $faAi ? route('form-assist.write') : null,
        'translate' => $faAi ? route('form-assist.translate') : null,
        'fill' => $faAi ? route('form-assist.fill') : null,
        't' => [
            'voiceTitle' => __('الإملاء الصوتي'),
            'voiceHint' => __('تحدث بالبيانات وتملأ الحقول تلقائيا'),
            'start' => __('ابدأ التحدث'),
            'stop' => __('إيقاف'),
            'listening' => __('جار الاستماع…'),
            'transcript' => __('النص الناتج'),
            'transcriptPh' => __('تحدث هنا ليتم تحويل كلامك إلى نص…'),
            'analyze' => __('تحليل وملء الحقول'),
            'analyzing' => __('جاري تحليل النص…'),
            'clear' => __('مسح النص'),
            'undo' => __('تراجع عن آخر تعبئة'),
            'filled' => __('تم ملء :count حقل، راجعها قبل الحفظ'),
            'nothing' => __('لم يعثر في الكلام على بيانات لحقول هذا النموذج'),
            'needText' => __('تحدث أو اكتب النص أولا'),
            'micError' => __('تعذر تشغيل المايكروفون، تأكد من السماح للمتصفح باستخدامه'),
            'write' => __('اكتب بالذكاء الاصطناعي'),
            'writeHint' => __('يكتب النص من الحقول المعبأة في النموذج، ويمكنك تعديله بعدها'),
            'translate' => __('ترجم من العربي'),
            'translateHint' => __('يملأ هذه اللغة بترجمة ما كتبته بالعربية'),
            'needArabic' => __('اكتب النص بالعربي أولا'),
            'working' => __('جاري العمل...'),
            'failed' => __('تعذرت المساعدة بالذكاء الاصطناعي الآن، حاول بعد قليل'),
        ],
    ];
@endphp
<style>
    .fa-assist .fa-assist-btn { font-size: .8rem; } .fa-assist:empty { display: none; }
    .fa-voice { border: 1px solid #e5e7eb; border-radius: .6rem; margin-bottom: 1rem; background: #fff; }
    .fa-voice > summary { cursor: pointer; padding: .55rem .85rem; font-weight: 600; font-size: .9rem; list-style: none; display: flex; align-items: center; gap: .45rem; }
    .fa-voice > summary::-webkit-details-marker { display: none; }
    .fa-voice > summary small { font-weight: 400; color: #6b7280; font-size: .78rem; }
    .fa-voice > summary i { color: #059669; }
    .fa-voice-body { padding: 0 .85rem .85rem; }
    .fa-voice .fa-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin: .5rem 0; }
    .fa-voice .fa-btn { background: transparent; border: 1px solid #d1d5db; color: #374151; border-radius: .45rem; padding: .35rem .8rem; font-size: .85rem; }
    .fa-voice .fa-btn:hover:not(:disabled) { background: #f9fafb; } .fa-voice .fa-btn:disabled { opacity: .55; }
    .fa-voice .fa-start, .fa-voice .fa-primary { border-color: #059669; color: #047857; }
    .fa-voice .fa-label { display: block; font-size: .82rem; color: #4b5563; margin-bottom: .25rem; }
    .fa-voice .fa-transcript { width: 100%; border: 1px solid #d1d5db; border-radius: .45rem; padding: .45rem .6rem; font-size: .9rem; }
    .fa-voice .fa-status { font-size: .8rem; color: #6b7280; } .fa-voice .fa-status.fa-bad { color: #b91c1c; }
    .fa-filled { box-shadow: 0 0 0 3px rgba(5, 150, 105, .25) !important; transition: box-shadow .3s; }
    [data-bs-theme="dark"] .fa-voice, .dark .fa-voice { background: transparent; border-color: #374151; }
</style>
<script>window.FormAssist = {!! json_encode($faConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};</script>
<script src="{{ asset('js/form-assist.js') }}?v={{ @filemtime(public_path('js/form-assist.js')) }}" defer></script>
