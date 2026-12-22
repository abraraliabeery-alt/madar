<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pages that existed but had no entry in the database-managed facility sidebar (reachable only by typing the address).
 * Each entry still shows only to members whose role may open it, and only in the company modes listed.
 * The executive and portfolio reports also open to contracting companies.
 */
return new class extends Migration
{
    public static function items(): array
    {
        $all = ['real_estate', 'contracting', 'lifecycle'];
        $build = ['contracting', 'lifecycle'];

        return [
            // Contracting: field work, sales, procurement and site quality
            ['field', 'الميدان', 'facility.field', 'fas fa-mobile-screen-button', 41, 'contracting', false, $build],
            ['leads_contracting', 'العملاء المحتملون', 'facility.leads.index', 'fas fa-user-plus', 42, 'contracting', false, ['contracting']],
            ['projects_financial', 'التقرير المالي للمشاريع', 'facility.projects.financial', 'fas fa-sack-dollar', 43, 'contracting', true, $build],
            ['projects_report', 'تقرير أداء المشاريع', 'facility.projects.report', 'fas fa-chart-column', 44, 'contracting', true, $build],
            ['workspace', 'مساحات المشاريع المشتركة', 'facility.workspace.index', 'fas fa-people-group', 46, 'contracting', false, $build],
            ['subcontractors', 'سجل مقاولي الباطن', 'facility.subcontractors.index', 'fas fa-people-carry-box', 56, 'contracting', false, $build],
            ['suppliers', 'سجل الموردين', 'facility.suppliers.index', 'fas fa-truck-field', 57, 'contracting', false, $build],
            ['rfqs', 'طلبات عروض الأسعار', 'facility.rfqs.index', 'fas fa-scale-balanced', 58, 'contracting', true, $build],
            ['warehouses', 'المستودعات', 'facility.warehouses.index', 'fas fa-warehouse', 59, 'contracting', false, $build],
            ['inventory', 'مخزون المواد', 'facility.procurement.inventory', 'fas fa-boxes-stacked', 59, 'contracting', true, $build],
            ['equipment', 'المعدات والآليات', 'facility.equipment.index', 'fas fa-truck-monster', 59, 'contracting', false, $build],
            ['my_visits', 'زياراتي', 'facility.visits.mine', 'fas fa-route', 61, 'contracting', true, $build],
            ['submittals', 'اعتماد المواد', 'facility.submittals.index', 'fas fa-file-circle-check', 61, 'contracting', false, $build],
            ['hse', 'الجودة والسلامة', 'facility.hse.index', 'fas fa-shield-heart', 61, 'contracting', false, $build],
            // Finance
            ['guarantees', 'الضمانات البنكية', 'facility.guarantees.index', 'fas fa-shield-halved', 94, 'financial', false, $all],
            ['petty_cash', 'العهد النقدية', 'facility.petty-cash.index', 'fas fa-wallet', 94, 'financial', false, $all],
            // Accounting
            ['real_estate_dev', 'التطوير العقاري', 'facility.accounting.real-estate.index', 'fas fa-city', 96, 'accounting', false, $all],
            ['journals', 'قيود اليومية', 'facility.accounting.journals.index', 'fas fa-book', 98, 'accounting', true, $all],
            ['fiscal_years', 'السنوات المالية والإقفال', 'facility.accounting.fiscal-years.index', 'fas fa-calendar-check', 102, 'accounting', true, $all],
            ['posting_accounts', 'ربط الحسابات وإعدادات المحاسبة', 'facility.accounting.posting-accounts.index', 'fas fa-link', 102, 'accounting', true, $all],
            ['cost_centers', 'مراكز التكلفة والفروع', 'facility.accounting.cost-centers.index', 'fas fa-sitemap', 104, 'accounting', true, $all],
            ['fixed_assets', 'سجل الأصول الثابتة', 'facility.accounting.fixed-assets.index', 'fas fa-building-columns', 104, 'accounting', true, $all],
            ['zakat', 'إقرار الزكاة', 'facility.accounting.zakat.index', 'fas fa-hand-holding-heart', 106, 'accounting', true, $all],
            ['revenue_recognition', 'الاعتراف بالإيراد', 'facility.accounting.revenue-recognition.index', 'fas fa-chart-line', 106, 'accounting', true, $all],
            ['foreign_payments', 'ضريبة الاستقطاع والاستيراد', 'facility.accounting.foreign-payments.index', 'fas fa-globe', 106, 'accounting', true, $all],
            // Administration
            ['approval_requests', 'طلبات الموافقة', 'facility.approval-requests.index', 'fas fa-scale-balanced', 126, 'administration', false, $all],
            ['integrations', 'الربط البرمجي (API)', 'facility.integrations.index', 'fas fa-plug', 140, 'administration', false, $all],
        ];
    }

    public function up(): void
    {
        if (!Schema::hasTable('menu_items') || !DB::table('menu_items')->where('panel', 'facility')->exists()) {
            return; // the built-in sidebar is in use and already lists these pages
        }
        foreach (self::items() as [$key, $label, $route, $icon, $sort, $group, $sub, $modes]) {
            if (DB::table('menu_items')->where('panel', 'facility')->where('key', $key)->exists()) {
                continue;
            }
            DB::table('menu_items')->insert([
                'panel' => 'facility', 'key' => $key, 'label_key' => $label, 'route_name' => $route, 'icon' => $icon,
                'sort_order' => $sort, 'enabled' => true,
                'visibility' => json_encode(['sub' => $sub, 'group' => $group, 'modes' => $modes]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (['facility.reports.executive', 'facility.reports.portfolio'] as $route) {
            foreach (DB::table('menu_items')->where('panel', 'facility')->where('route_name', $route)->get() as $item) {
                $v = json_decode($item->visibility ?? '{}', true) ?: [];
                if (!in_array('contracting', $v['modes'] ?? [], true)) {
                    $v['modes'][] = 'contracting';
                    DB::table('menu_items')->where('id', $item->id)->update(['visibility' => json_encode($v), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('menu_items')) {
            return;
        }
        DB::table('menu_items')->where('panel', 'facility')->whereIn('key', array_column(self::items(), 0))->delete();
        foreach (['facility.reports.executive', 'facility.reports.portfolio'] as $route) {
            foreach (DB::table('menu_items')->where('panel', 'facility')->where('route_name', $route)->get() as $item) {
                $v = json_decode($item->visibility ?? '{}', true) ?: [];
                $v['modes'] = array_values(array_diff($v['modes'] ?? [], ['contracting']));
                DB::table('menu_items')->where('id', $item->id)->update(['visibility' => json_encode($v)]);
            }
        }
    }
};
