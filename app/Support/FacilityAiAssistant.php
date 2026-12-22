<?php

namespace App\Support;

use App\Models\Facility;
use Throwable;

/**
 * مفتاح المساعد الذكي لكل منشأة.
 *
 * الحالة محفوظة داخل عمود customization_settings الموجود أصلا (المفتاح ai_assistant_enabled)،
 * فلا يحتاج أي جدول أو migration جديد. أي خطأ في القراءة يعني "مطفأ"،
 * حتى لا يتعطل عرض أي صفحة بسبب المساعد.
 */
class FacilityAiAssistant
{
    public const SETTING_KEY = 'ai_assistant_enabled';

    /** هل فعل الأدمن المساعد لهذه المنشأة؟ (الافتراضي: مطفأ) */
    public static function isEnabledFor(?Facility $facility): bool
    {
        if (! $facility) {
            return false;
        }

        try {
            $settings = (array) ($facility->customization_settings ?? []);

            return filter_var($settings[self::SETTING_KEY] ?? false, FILTER_VALIDATE_BOOLEAN);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** هل مزود الذكاء مهيأ (المفتاح موجود)؟ */
    public static function isConfigured(): bool
    {
        try {
            return \App\Services\AI\AiGateway::available();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** يظهر المساعد فقط إذا كان مفعلا للمنشأة والمزود مهيأ. */
    public static function visibleFor(?Facility $facility): bool
    {
        return self::isEnabledFor($facility) && self::isConfigured();
    }

    public static function setEnabled(Facility $facility, bool $enabled): void
    {
        $settings = (array) ($facility->customization_settings ?? []);
        $settings[self::SETTING_KEY] = $enabled;
        $facility->customization_settings = $settings;
        $facility->save();
    }
}
