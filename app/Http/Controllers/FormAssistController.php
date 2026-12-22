<?php

namespace App\Http\Controllers;

use App\Services\AI\ProductAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** AI help inside any form: write a field from what is filled in, or translate the Arabic fields to another language. */
class FormAssistController extends Controller
{
    /** Staff of a company and platform admins; not client-only accounts or visitors. */
    public static function allowed(): bool
    {
        $user = auth()->user();
        if (!$user || !\App\Support\FacilityAiAssistant::isConfigured()) {
            return false;
        }

        return $user->hasRole('admin') || (bool) $user->mainFacility();
    }

    public function write(Request $request, ProductAiService $ai): JsonResponse
    {
        abort_unless(self::allowed(), 403);
        $data = $request->validate([
            'field' => 'required|string|max:120',
            'form' => 'nullable|string|max:200',
            'language' => 'required|in:ar,en,ur,zh',
            'values' => 'nullable|array|max:60',
            'values.*' => 'nullable|string|max:1000',
        ]);
        if (!collect($data['values'] ?? [])->filter(fn ($v) => trim((string) $v) !== '')->count()) {
            return response()->json(['success' => false, 'message' => __('عب بعض الحقول أولا ليكتب منها')], 422);
        }

        return $this->attempt(fn () => ['text' => $ai->writeFormField($data)]);
    }

    public function translate(Request $request, ProductAiService $ai): JsonResponse
    {
        abort_unless(self::allowed(), 403);
        $data = $request->validate([
            'language' => 'required|in:en,ur,zh',
            'fields' => 'required|array|max:20',
            'fields.*' => 'nullable|string|max:5000',
        ]);
        $data['fields'] = array_filter($data['fields'], fn ($v) => trim((string) $v) !== '');
        if (!$data['fields']) {
            return response()->json(['success' => false, 'message' => __('اكتب النص بالعربي أولا')], 422);
        }

        return $this->attempt(fn () => ['fields' => $ai->translateFormFields($data)]);
    }

    /** Voice panel: the transcript of what the user said fills the form's fields. */
    public function fill(Request $request, ProductAiService $ai): JsonResponse
    {
        abort_unless(self::allowed(), 403);
        $data = $request->validate([
            'transcript' => 'nullable|string|max:5000',
            'fields' => 'required|array|max:100',
            'fields.*.name' => 'required|string|max:200',
            'fields.*.label' => 'nullable|string|max:200',
            'fields.*.type' => 'nullable|string|max:30',
            'fields.*.options' => 'nullable|array|max:100',
            'fields.*.options.*.value' => 'nullable|string|max:200',
            'fields.*.options.*.label' => 'nullable|string|max:200',
        ]);
        if (trim((string) ($data['transcript'] ?? '')) === '') {
            return response()->json(['success' => false, 'message' => __('تكلم أو اكتب النص أولا')], 422);
        }
        $data['today'] = now()->toDateString();

        return $this->attempt(fn () => ['values' => $ai->fillFormFromSpeech($data)]);
    }

    private function attempt(\Closure $run): JsonResponse
    {
        try {
            return response()->json(['success' => true] + $run());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => __('تعذرت المساعدة بالذكاء الاصطناعي الآن، حاول بعد قليل')], 500);
        }
    }
}
