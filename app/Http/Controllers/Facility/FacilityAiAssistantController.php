<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Support\FacilityAiAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * المساعد الذكي داخل لوحة تحكم المنشأة.
 * يستقبل سؤال المستخدم مع سياق الصفحة المفتوحة (العنوان والنص الظاهر)،
 * ويرد عبر مزود الذكاء المهيأ في config/ai_chat.php.
 */
class FacilityAiAssistantController extends Controller
{
    public function ask(Request $request): JsonResponse
    {
        $user = $request->user();
        $facility = null;
        try {
            $facility = $user?->mainFacility()?->load('facilityCategory');
        } catch (Throwable $e) {
            $facility = null;
        }

        if (! FacilityAiAssistant::isEnabledFor($facility)) {
            return response()->json(['ok' => false, 'error' => __('المساعد الذكي غير مفعل لهذه المنشأة.')], 403);
        }
        if (! FacilityAiAssistant::isConfigured()) {
            return response()->json(['ok' => false, 'error' => __('مزود الذكاء الاصطناعي غير مهيأ.')], 503);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'page.title' => ['nullable', 'string', 'max:300'],
            'page.heading' => ['nullable', 'string', 'max:300'],
            'page.url' => ['nullable', 'string', 'max:1000'],
            'page.route' => ['nullable', 'string', 'max:200'],
            'page.text' => ['nullable', 'string', 'max:20000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);

        $page = (array) ($data['page'] ?? []);
        $pageText = mb_substr(trim((string) ($page['text'] ?? '')), 0, 8000, 'UTF-8');

        $category = '';
        try {
            $category = (string) ($facility->facilityCategory?->getTranslatedName() ?: '');
        } catch (Throwable $e) {
        }

        $context = implode("\n", array_filter([
            'المنشأة: '.$facility->name.($category !== '' ? " ({$category})" : ''),
            'المستخدم: '.($user->name ?? ''),
            'تاريخ اليوم: '.now()->format('Y-m-d'),
            ! empty($page['heading']) ? 'عنوان الصفحة المفتوحة: '.$page['heading'] : null,
            ! empty($page['title']) ? 'عنوان التبويب: '.$page['title'] : null,
            ! empty($page['route']) ? 'اسم المسار: '.$page['route'] : null,
            ! empty($page['url']) ? 'الرابط: '.$page['url'] : null,
        ]));

        if ($pageText !== '') {
            $context .= "\n\nالنص الظاهر في الصفحة الآن (قد يكون مقتطعا):\n".$pageText;
        }

        $system = $this->systemPrompt()."\n\nسياق الصفحة التي يعمل عليها المستخدم:\n".$context;
        $messages = [];
        foreach (array_slice((array) ($data['history'] ?? []), -10) as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => (string) $turn['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $data['message']];

        try {
            // المزود (OpenAI / Claude / Gemini) يختار من الأدمن، مع تحويل تلقائي عند الفشل
            $reply = trim((new \App\Services\AI\AiGateway)->chat($system, $messages, ['timeout' => 120, 'effort' => 'low']));
            if ($reply === '') {
                $reply = __('لم يصل رد من المساعد.');
            }
        } catch (Throwable $e) {
            Log::warning('Facility AI assistant failed', ['facility_id' => $facility->id, 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'error' => __('تعذر الوصول للمساعد الآن، حاول بعد قليل.')], 502);
        }

        return response()->json(['ok' => true, 'reply' => $reply]);
    }

    protected function systemPrompt(): string
    {
        return <<<'PROMPT'
أنت مساعد ذكي مدمج داخل لوحة تحكم منشأة على منصة سعودية لإدارة المقاولات والعقار.
تساعد المستخدم في الصفحة المفتوحة أمامه: المشاريع، العقود، الفواتير، المستخلصات، أوامر التغيير، التقارير المالية والمحاسبة، المهام، الموارد البشرية، المشتريات والمخزون، العروض والمنافسات، وغيرها.

القواعد:
- اعتمد أولا على سياق الصفحة المرفق (العنوان والنص الظاهر). إذا سأل المستخدم عن رقم أو سجل غير ظاهر في السياق فقل إنه غير ظاهر في الصفحة الحالية، ولا تخترع أرقاما أو بيانات.
- لخص، واشرح الأرقام، ونبه على المخاطر (تأخر، تجاوز ميزانية، مستحقات متأخرة)، واقترح الخطوة التالية داخل المنصة.
- يمكنك الإشارة للأنظمة السعودية ذات الصلة (ضريبة القيمة المضافة 15%، الفوترة الإلكترونية لهيئة الزكاة والضريبة والجمارك، نظام العمل، كود البناء السعودي) بشكل عام، ودون الجزم بتفاصيل لست متأكدا منها.
- أنت لا تنفذ أي عملية في النظام بنفسك؛ اشرح للمستخدم أين يضغط وماذا يفعل.
- أجب بلغة المستخدم (العربية افتراضيا)، باختصار ووضوح، واستخدم نقاطا قصيرة عند الحاجة.
PROMPT;
    }

}
