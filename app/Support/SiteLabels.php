<?php

namespace App\Support;

/** Display labels (Arabic keys, translated with __()) for the site-operations enums. */
class SiteLabels
{
    public const TRADES = [
        'labourer' => 'عامل', 'mason' => 'بناء', 'carpenter' => 'نجار', 'steel_fixer' => 'حداد مسلح', 'electrician' => 'كهربائي',
        'plumber' => 'سباك', 'painter' => 'دهان', 'welder' => 'لحام', 'operator' => 'مشغل معدات', 'driver' => 'سائق',
        'surveyor' => 'مساح', 'foreman' => 'مراقب عمال', 'other' => 'أخرى',
    ];

    public const WEATHER = ['clear' => 'صحو', 'cloudy' => 'غائم', 'hot' => 'حار', 'rain' => 'ممطر', 'wind' => 'رياح', 'dust' => 'غبار'];

    public const EQUIPMENT_CATEGORIES = [
        'excavator' => 'حفار', 'loader' => 'شيول', 'crane' => 'رافعة', 'truck' => 'شاحنة', 'mixer' => 'خلاطة', 'pump' => 'مضخة',
        'generator' => 'مولد', 'compactor' => 'دكاكة', 'scaffold' => 'سقالات', 'other' => 'أخرى',
    ];

    public const EQUIPMENT_STATUSES = ['available' => 'متاحة', 'in_use' => 'تعمل', 'maintenance' => 'في الصيانة', 'out_of_service' => 'خارج الخدمة'];

    public const INCIDENT_TYPES = [
        'near_miss' => 'حادث وشيك', 'first_aid' => 'إسعاف أولي', 'medical' => 'علاج طبي', 'lost_time' => 'إصابة مع انقطاع عن العمل',
        'property_damage' => 'أضرار بالممتلكات', 'environmental' => 'بيئي', 'fatality' => 'وفاة',
    ];

    public const SEVERITIES = ['low' => 'منخفضة', 'medium' => 'متوسطة', 'high' => 'عالية', 'critical' => 'حرجة'];

    public const TX_TYPES = ['top_up' => 'تعزيز', 'expense' => 'مصروف', 'return' => 'إرجاع'];

    public const STATUSES = [
        'draft' => 'مسودة', 'submitted' => 'مرفوع للاعتماد', 'approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض',
        'open' => 'مفتوح', 'action_taken' => 'تم الإجراء', 'closed' => 'مغلق', 'posted' => 'مرحل', 'pass' => 'مطابق', 'fail' => 'غير مطابق',
    ];

    public static function map(array $map): array
    {
        return array_map(fn ($v) => __($v), $map);
    }

    public static function trade(?string $key): string
    {
        return self::TRADES[$key] ?? (string) $key;
    }

    public static function status(?string $key): string
    {
        return __(self::STATUSES[$key] ?? (string) $key);
    }
}
