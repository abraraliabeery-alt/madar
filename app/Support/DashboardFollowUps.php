<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Follow-up lines for the company dashboard, built in one place so a holding company sees a single
 * "needs your attention" list instead of one list per section.
 * Each line: icon, alert (bool), text, url.
 */
class DashboardFollowUps
{
    /** Development (off-plan sales) follow-ups from RealEstateService::developerDashboard(). */
    public static function developer(?array $d): Collection
    {
        $out = collect();
        if (!$d) {
            return $out;
        }
        $money = fn ($v) => number_format((float) $v, 0);
        $url = route('facility.accounting.real-estate.index');

        if ($d['overdue_count'] > 0) {
            $out->push(['icon' => 'fa-triangle-exclamation', 'alert' => true, 'text' => __('أقساط مشترين متأخرة') . ' (' . $d['overdue_count'] . ') — ' . $money($d['overdue_amount']) . ' ' . __('ر.س'), 'url' => $url]);
        }
        if ($d['awaiting_signature'] > 0) {
            $out->push(['icon' => 'fa-pen-nib', 'alert' => false, 'text' => __('حجوزات بانتظار توقيع العقد') . ' (' . $d['awaiting_signature'] . ')', 'url' => $url]);
        }
        if ($d['rett_unpaid'] > 0) {
            $out->push(['icon' => 'fa-landmark', 'alert' => true, 'text' => __('ضريبة تصرفات عقارية لم تسدد للهيئة') . ' — ' . $money($d['rett_unpaid']) . ' ' . __('ر.س'), 'url' => $url]);
        }
        if ($d['ready_to_hand_over'] > 0) {
            $out->push(['icon' => 'fa-key', 'alert' => false, 'text' => __('وحدات جاهزة للتسليم والإفراغ') . ' (' . $d['ready_to_hand_over'] . ')', 'url' => $url]);
        }
        if ($d['escrow_available'] > 0) {
            $out->push(['icon' => 'fa-vault', 'alert' => false, 'text' => __('مبلغ متاح للسحب من حساب الضمان') . ' — ' . $money($d['escrow_available']) . ' ' . __('ر.س'), 'url' => $url]);
        }
        if ($d['upcoming_amount'] > 0) {
            $out->push(['icon' => 'fa-calendar-day', 'alert' => false, 'text' => __('أقساط تستحق خلال 30 يوما') . ' — ' . $money($d['upcoming_amount']) . ' ' . __('ر.س'), 'url' => $url]);
        }

        return $out;
    }
}
