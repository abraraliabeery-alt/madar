<?php

namespace App\Support;

use App\Models\Facility;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what inside a facility dashboard, on top of the existing
 * roles / permissions / permission_role / user_facility_role tables.
 *
 *  - Platform admins, the facility owner and holders of the global "facility"
 *    role have full access.
 *  - Team members get exactly the permissions of their job role in that
 *    facility (roles.facility_id = the facility), as set in the admin pages.
 *  - Every facility route maps to a "view" permission (GET) and an "edit"
 *    permission (anything that changes data). Unmapped routes are owner-only.
 */
class FacilityAccess
{
    /** Permissions this dashboard checks: name => [ar, en, ur, zh]. */
    public const CATALOG = [
        'contracting.projects.view' => ['عرض مشاريع التنفيذ', 'View projects', 'منصوبے دیکھیں', '查看项目'],
        'contracting.projects.manage' => ['إدارة مشاريع التنفيذ', 'Manage projects', 'منصوبوں کا انتظام', '管理项目'],
        'contracting.visits.view' => ['عرض الزيارات', 'View site visits', 'دورے دیکھیں', '查看现场走访'],
        'contracting.visits.manage' => ['إدارة الزيارات', 'Manage site visits', 'دوروں کا انتظام', '管理现场走访'],
        'contracting.approvals.decide' => ['البت في طلبات الموافقة', 'Decide approvals', 'منظوری کے فیصلے', '审批'],
        'contracting.commercial.view' => ['عرض جدول الكميات والمستخلصات', 'View BOQ & payment certificates', 'مقداروں کا جدول اور سرٹیفکیٹس دیکھیں', '查看工程量清单与进度款'],
        'contracting.commercial.manage' => ['إدارة جدول الكميات والمستخلصات وأوامر التغيير ومقاولي الباطن', 'Manage BOQ, certificates, variations & subcontracts', 'مقداروں، سرٹیفکیٹس، تبدیلیوں اور ذیلی ٹھیکوں کا انتظام', '管理清单、进度款、变更与分包'],
        'clients.view' => ['عرض سجل العملاء وكشوفهم', 'View client registry & statements', 'گاہک رجسٹر اور بیانات دیکھیں', '查看客户档案与对账单'],
        'clients.manage' => ['إدارة بيانات العملاء', 'Manage client records', 'گاہک ریکارڈ کا انتظام', '管理客户资料'],
        'contracting.schedule.manage' => ['تحديث الجدول الزمني ونسب الإنجاز', 'Update schedule & progress', 'شیڈول اور پیش رفت اپ ڈیٹ کریں', '更新进度计划与完成率'],
        'tasks.view' => ['عرض المهام', 'View tasks', 'کام دیکھیں', '查看任务'],
        'tasks.edit' => ['إدارة المهام', 'Manage tasks', 'کاموں کا انتظام', '管理任务'],
        'procurement.view' => ['عرض المشتريات', 'View procurement', 'خریداری دیکھیں', '查看采购'],
        'procurement.edit' => ['إدارة المشتريات والمخزون', 'Manage procurement & stock', 'خریداری اور اسٹاک کا انتظام', '管理采购与库存'],
        'quotes.view' => ['عرض عروض الأسعار', 'View quotations', 'کوٹیشنز دیکھیں', '查看报价'],
        'quotes.edit' => ['إدارة عروض الأسعار', 'Manage quotations', 'کوٹیشنز کا انتظام', '管理报价'],
        'tenders.view' => ['عرض المنافسات وطلبات التنفيذ', 'View tenders & execution requests', 'ٹینڈرز دیکھیں', '查看招标'],
        'tenders.edit' => ['إدارة المنافسات وطلبات التنفيذ', 'Manage tenders & execution requests', 'ٹینڈرز کا انتظام', '管理招标'],
        'leads.view' => ['عرض العملاء المحتملين', 'View leads', 'ممکنہ گاہک دیکھیں', '查看潜在客户'],
        'leads.edit' => ['إدارة العملاء المحتملين وتحويلهم لعروض ومناقصات', 'Manage leads and convert them to quotes & tenders', 'ممکنہ گاہکوں کا انتظام', '管理潜在客户并转为报价/投标'],
        'contracts.view' => ['عرض العقود', 'View contracts', 'معاہدے دیکھیں', '查看合同'],
        'contracts.edit' => ['تعديل العقود', 'Edit contracts', 'معاہدوں میں ترمیم', '编辑合同'],
        'invoices.view' => ['عرض الفواتير', 'View invoices', 'انوائسز دیکھیں', '查看发票'],
        'invoices.edit' => ['إدارة الفواتير', 'Manage invoices', 'انوائسز کا انتظام', '管理发票'],
        'payments.view' => ['عرض المدفوعات', 'View payments', 'ادائیگیاں دیکھیں', '查看付款'],
        'payments.edit' => ['إدارة المدفوعات', 'Manage payments', 'ادائیگیوں کا انتظام', '管理付款'],
        'samples.view' => ['عرض طلبات العينات', 'View sample requests', 'نمونوں کی درخواستیں دیکھیں', '查看样品申请'],
        'samples.edit' => ['إدارة طلبات العينات (إنشاء وتسليم ومتابعة العميل)', 'Manage sample requests (create, hand over, client follow-up)', 'نمونوں کی درخواستوں کا انتظام', '管理样品申请（创建、移交、客户跟进）'],
        'samples.factory' => ['تنفيذ العينات في المصنع', 'Make samples in the factory', 'فیکٹری میں نمونے تیار کریں', '在工厂制作样品'],
        'samples.finance' => ['اعتماد تكلفة العينات', 'Approve sample costs', 'نمونوں کی لاگت منظور کریں', '批准样品费用'],
        'workorders.view' => ['عرض أوامر العمل', 'View work orders', 'ورک آرڈرز دیکھیں', '查看工单'],
        'workorders.edit' => ['إدارة أوامر العمل (إنشاء وإصدار وتسليم)', 'Manage work orders (create, release, deliver)', 'ورک آرڈرز کا انتظام', '管理工单（创建、下达、交付）'],
        'workorders.factory' => ['تنفيذ الإنتاج وتسجيل الكميات', 'Run production and report quantities', 'پیداوار چلائیں اور مقدار درج کریں', '执行生产并登记产量'],
        'workorders.quality' => ['فحص واعتماد الجودة', 'Inspect and approve quality', 'معیار کی جانچ اور منظوری', '质量检验与批准'],
        'deliveries.view' => ['عرض إذونات التسليم', 'View delivery notes', 'ڈیلیوری نوٹ دیکھیں', '查看交货单'],
        'deliveries.manage' => ['إدارة إذونات التسليم', 'Manage delivery notes', 'ڈیلیوری نوٹ کا انتظام', '管理交货单'],
        'install.view' => ['عرض أوامر التركيب', 'View installation orders', 'تنصیب آرڈرز دیکھیں', '查看安装单'],
        'install.manage' => ['إدارة أوامر التركيب', 'Manage installation orders', 'تنصیب آرڈرز کا انتظام', '管理安装单'],
        'guarantees.view' => ['عرض الضمانات البنكية', 'View bank guarantees', 'بینک گارنٹیاں دیکھیں', '查看银行保函'],
        'guarantees.edit' => ['إدارة الضمانات البنكية (إصدار، تمديد، إفراج، تسييل)', 'Manage bank guarantees (issue, extend, release, claim)', 'بینک گارنٹیوں کا انتظام', '管理银行保函（开立、展期、释放、索赔）'],
        'accounting.view' => ['عرض المحاسبة والقيود', 'View accounting', 'اکاؤنٹنگ دیکھیں', '查看会计'],
        'accounting.edit' => ['إدارة المحاسبة (قيود، سندات، تسوية، ضريبة، فترات)', 'Manage accounting (entries, vouchers, reconciliation, VAT, periods)', 'اکاؤنٹنگ کا انتظام', '管理会计（分录、凭证、对账、增值税、期间）'],
        'reports.view' => ['عرض التقارير', 'View reports', 'رپورٹس دیکھیں', '查看报表'],
        'hr.attendance' => ['تسجيل حضور الموقع', 'Record site attendance', 'سائٹ حاضری درج کریں', '记录现场考勤'],
        'hr.view' => ['عرض الموظفين والحضور', 'View employees & attendance', 'ملازمین اور حاضری دیکھیں', '查看员工与考勤'],
        'hr.edit' => ['إدارة الموظفين والحضور', 'Manage employees & attendance', 'ملازمین اور حاضری کا انتظام', '管理员工与考勤'],
        'payroll.view' => ['عرض مسير الرواتب', 'View payroll', 'تنخواہیں دیکھیں', '查看工资单'],
        'payroll.edit' => ['إعداد واعتماد الرواتب', 'Run & approve payroll', 'تنخواہیں تیار اور منظور کریں', '编制与批准工资'],
        'users.view' => ['عرض فريق العمل', 'View team', 'ٹیم دیکھیں', '查看团队'],
        'users.edit' => ['إدارة فريق العمل وأدوارهم', 'Manage team & roles', 'ٹیم اور کرداروں کا انتظام', '管理团队与角色'],
        'products.view' => ['عرض العقارات والوحدات', 'View properties & units', 'جائیدادیں دیکھیں', '查看房产'],
        'products.edit' => ['إدارة العقارات والوحدات', 'Manage properties & units', 'جائیدادوں کا انتظام', '管理房产'],
        'bookings.view' => ['عرض الحجوزات والعملاء', 'View bookings & leads', 'بکنگز دیکھیں', '查看预订与客户'],
        'bookings.edit' => ['إدارة الحجوزات والعملاء', 'Manage bookings & leads', 'بکنگز کا انتظام', '管理预订与客户'],
        'units.sales.view' => ['عرض مشاريع التطوير ومبيعات الوحدات', 'View development projects & unit sales', 'ترقیاتی منصوبے اور یونٹ فروخت دیکھیں', '查看开发项目与单元销售'],
        'units.sales.edit' => ['بيع وحجز الوحدات وتسعيرها وتحصيل دفعاتها', 'Sell, reserve and price units and collect their payments', 'یونٹس فروخت، ریزرو اور ان کی قیمت مقرر کریں اور ادائیگیاں وصول کریں', '销售、预订单元并定价，收取款项'],
        'settings.view' => ['عرض الإعدادات', 'View settings', 'ترتیبات دیکھیں', '查看设置'],
        'settings.edit' => ['تعديل الإعدادات وتخصيص الموقع', 'Edit settings & site', 'ترتیبات میں ترمیم', '编辑设置与网站'],
        'integrations.manage' => ['إدارة الربط البرمجي والتكاملات', 'Manage API and integrations', 'API اور انٹیگریشنز کا انتظام', '管理API与集成'],
        'site.daily.view' => ['عرض التقارير اليومية للموقع', 'View daily site reports', 'روزانہ سائٹ رپورٹس دیکھیں', '查看现场日报'],
        'site.daily.edit' => ['كتابة التقرير اليومي للموقع', 'Write daily site reports', 'روزانہ سائٹ رپورٹ لکھیں', '填写现场日报'],
        'site.daily.approve' => ['اعتماد التقارير اليومية (تنزل تكلفة العمالة والمعدات)', 'Approve daily reports (posts labour & equipment cost)', 'روزانہ رپورٹس منظور کریں', '批准现场日报（计入人工与设备成本）'],
        'equipment.view' => ['عرض المعدات والآليات', 'View equipment', 'سامان دیکھیں', '查看设备'],
        'equipment.edit' => ['إدارة المعدات وساعات التشغيل والصيانة', 'Manage equipment, hours & maintenance', 'سامان، اوقات کار اور دیکھ بھال کا انتظام', '管理设备、工时与维修'],
        'pettycash.view' => ['عرض العهد النقدية', 'View petty cash', 'پیٹی کیش دیکھیں', '查看备用金'],
        'pettycash.edit' => ['تسجيل مصروفات العهدة', 'Record petty cash expenses', 'پیٹی کیش اخراجات درج کریں', '登记备用金支出'],
        'pettycash.approve' => ['اعتماد مصروفات العهد وتعزيزها', 'Approve & top up petty cash', 'پیٹی کیش منظور اور بھریں', '审批与补充备用金'],
        'hse.view' => ['عرض الجودة والسلامة', 'View quality & safety', 'معیار اور حفاظت دیکھیں', '查看质量与安全'],
        'hse.edit' => ['تسجيل الحوادث والفحوصات وعدم المطابقة', 'Record incidents, inspections & NCRs', 'حادثات، معائنے اور عدم مطابقت درج کریں', '记录事故、检查与不合格项'],
        'submittals.view' => ['عرض طلبات اعتماد المواد', 'View material submittals', 'میٹریل سبمٹلز دیکھیں', '查看材料报审'],
        'submittals.edit' => ['تقديم طلبات اعتماد المواد وإعادة تقديمها', 'Prepare and resubmit material submittals', 'میٹریل سبمٹلز تیار اور دوبارہ جمع کریں', '编制与重新提交材料报审'],
        'submittals.review' => ['مراجعة واعتماد المواد (اعتماد / بملاحظات / رفض)', 'Review material submittals (approve / as noted / reject)', 'میٹریل سبمٹلز کا جائزہ اور منظوری', '审核材料报审（批准/附意见批准/驳回）'],
        'audit.view' => ['عرض سجل التدقيق (مين عدل وش ومتى)', 'View audit trail (who changed what, when)', 'آڈٹ ٹریل دیکھیں', '查看审计日志'],
    ];

    /** Groups for the roles screen: Arabic label (translated with __()) => permission names. */
    public const GROUPS = [
        'المشاريع والتنفيذ' => ['contracting.projects.view', 'contracting.projects.manage', 'contracting.schedule.manage', 'contracting.visits.view', 'contracting.visits.manage', 'contracting.approvals.decide', 'tasks.view', 'tasks.edit'],
        'التجاري' => ['contracting.commercial.view', 'contracting.commercial.manage', 'clients.view', 'clients.manage', 'quotes.view', 'quotes.edit', 'tenders.view', 'tenders.edit', 'leads.view', 'leads.edit', 'procurement.view', 'procurement.edit'],
        'المالية' => ['contracts.view', 'contracts.edit', 'invoices.view', 'invoices.edit', 'payments.view', 'payments.edit', 'guarantees.view', 'guarantees.edit'],
        'التصنيع' => ['samples.view', 'samples.edit', 'samples.factory', 'samples.finance', 'workorders.view', 'workorders.edit', 'workorders.factory', 'workorders.quality', 'deliveries.view', 'deliveries.manage', 'install.view', 'install.manage'],
        'المحاسبة والتقارير' => ['accounting.view', 'accounting.edit', 'reports.view'],
        'الموقع' => ['site.daily.view', 'site.daily.edit', 'site.daily.approve', 'equipment.view', 'equipment.edit', 'pettycash.view', 'pettycash.edit', 'pettycash.approve', 'hse.view', 'hse.edit', 'submittals.view', 'submittals.edit', 'submittals.review'],
        'الموارد البشرية' => ['hr.attendance', 'hr.view', 'hr.edit', 'payroll.view', 'payroll.edit'],
        'العقارات والحجوزات' => ['products.view', 'products.edit', 'bookings.view', 'bookings.edit', 'units.sales.view', 'units.sales.edit'],
        'الإدارة' => ['users.view', 'users.edit', 'settings.view', 'settings.edit', 'audit.view', 'integrations.manage'],
    ];

    /**
     * Optional starting points when the owner creates a role. Roles are NOT created
     * automatically: each company names its own roles (a small company may have no accountant).
     */
    public const TEMPLATES = [
        'مدير عام' => ['*'],
        'مدير مشروع' => [
            'contracting.projects.view', 'contracting.projects.manage', 'contracting.visits.view', 'contracting.visits.manage',
            'contracting.approvals.decide', 'contracting.commercial.view', 'contracting.commercial.manage', 'contracting.schedule.manage',
            'tasks.view', 'tasks.edit', 'procurement.view', 'procurement.edit', 'quotes.view', 'tenders.view', 'contracts.view',
            'invoices.view', 'reports.view', 'hr.view', 'guarantees.view',
            'site.daily.view', 'site.daily.edit', 'site.daily.approve', 'equipment.view', 'equipment.edit', 'pettycash.view', 'pettycash.edit', 'pettycash.approve', 'hse.view', 'hse.edit',
            'submittals.view', 'submittals.edit', 'submittals.review',
        ],
        'مهندس موقع' => [
            'contracting.projects.view', 'contracting.visits.view', 'contracting.visits.manage', 'contracting.schedule.manage',
            'tasks.view', 'tasks.edit', 'procurement.view', 'hr.attendance',
            'site.daily.view', 'site.daily.edit', 'equipment.view', 'pettycash.view', 'pettycash.edit', 'hse.view', 'hse.edit',
            'submittals.view', 'submittals.edit',
        ],
        // Developer sales team: unit sales without the rest of accounting (costs, tax, handover and escrow stay with accounting)
        'مدير مبيعات' => [
            'units.sales.view', 'units.sales.edit', 'leads.view', 'leads.edit', 'bookings.view', 'bookings.edit', 'products.view',
            'clients.view', 'clients.manage', 'contracts.view', 'payments.view', 'reports.view', 'tasks.view', 'tasks.edit',
            'contracting.visits.view', 'contracting.visits.manage',
        ],
        'مندوب مبيعات' => [
            'units.sales.view', 'leads.view', 'leads.edit', 'bookings.view', 'bookings.edit', 'products.view', 'clients.view',
            'tasks.view', 'tasks.edit', 'contracting.visits.view', 'contracting.visits.manage',
        ],
        // Purchasing: orders, suppliers, RFQs and warehouses; paying suppliers stays with finance
        'مسؤول مشتريات' => ['contracting.projects.view', 'procurement.view', 'procurement.edit'],
        'مندوب' => ['contracting.projects.view', 'contracting.visits.view', 'contracting.visits.manage', 'tasks.view', 'tasks.edit'],
        'محاسب' => [
            'contracting.projects.view', 'contracting.commercial.view', 'contracts.view', 'invoices.view', 'invoices.edit',
            'payments.view', 'payments.edit', 'accounting.view', 'accounting.edit', 'reports.view', 'procurement.view', 'guarantees.view', 'guarantees.edit',
            'payroll.view', 'payroll.edit', 'hr.view', 'pettycash.view', 'pettycash.approve', 'equipment.view',
        ],
    ];

    /** Pages every team member may open (their own space, profile, notifications). */
    private const ALWAYS = [
        'dashboard', 'profile', 'profile.update', 'change-password', 'change-password.update', 'notifications', 'notifications.mark-read',
        'notifications.mark-all-read', 'notifications.feed', 'notifications.device', 'notifications.device.remove',
        'search', 'field', 'users.employee-dashboard', 'visits.mine', 'visits.check-in', 'visits.check-out', 'site.home',
        // AI assistant: who sees it is controlled per facility from the admin panel
        'ai-assistant.ask',
        // Group companies: switching between the companies the user belongs to
        'switch-company',
        // Approval requests: everyone sees their own; who may decide is checked by ApprovalChain
        'approval-requests.index', 'approval-requests.decide',
    ];

    /** route-name prefix (after "facility.") => [view permission(s), edit permission(s)]. First match wins. */
    private const RULES = [
        // shared project workspace with subcontractors: what each company sees there is limited again by ProjectWorkspaceService
        'workspace.' => ['contracting.projects.view', 'contracting.projects.manage'],
        'projects.phases.' => ['contracting.schedule.manage', 'contracting.schedule.manage'],
        'projects.commercial' => [['contracting.commercial.view', 'contracting.schedule.manage'], 'contracting.commercial.manage'],
        'projects.boq.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.certificates.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.retention.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.variations.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.subcontracts.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.budgets.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.costs.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.claims.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.delay.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects.retention-plans.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        // Posting revenue recognition is an accounting action
        'projects.recognition.' => ['accounting.view', 'accounting.edit'],
        // Issuing the advance-payment invoice is a billing action
        'projects.advance-invoice' => ['contracting.commercial.view', 'invoices.edit'],
        // Site operations of a project
        'projects.site.daily.approve' => ['site.daily.approve', 'site.daily.approve'],
        'projects.site.daily.' => ['site.daily.view', 'site.daily.edit'],
        'projects.site.equipment.' => ['equipment.view', ['equipment.edit', 'site.daily.edit']],
        'projects.site.petty.approve' => ['pettycash.approve', 'pettycash.approve'],
        'projects.site.petty.' => ['pettycash.view', 'pettycash.edit'],
        'projects.site.hse.' => ['hse.view', 'hse.edit'],
        'projects.site' => [['site.daily.view', 'equipment.view', 'pettycash.view', 'hse.view'], 'site.daily.edit'],
        'projects.visits.' => ['contracting.visits.view', 'contracting.visits.manage'],
        'projects.approvals.' => ['contracting.projects.view', 'contracting.projects.manage'],
        // contract values, margins and costs are commercial data, not something every project viewer sees
        'projects.financial' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'projects' => ['contracting.projects.view', 'contracting.projects.manage'],
        'approvals.' => ['contracting.approvals.decide', 'contracting.approvals.decide'],
        'visits.' => ['contracting.visits.view', 'contracting.visits.manage'],
        'tasks.' => ['tasks.view', 'tasks.edit'],
        // Paying a supplier is a finance action, not a purchasing one
        'subcontractors.' => ['contracting.commercial.view', 'contracting.commercial.manage'],
        'equipment.' => ['equipment.view', 'equipment.edit'],
        'petty-cash.expense' => ['pettycash.view', 'pettycash.edit'],
        'petty-cash.' => ['pettycash.view', 'pettycash.approve'],
        'hse.' => ['hse.view', 'hse.edit'],
        'warehouses.' => ['procurement.view', 'procurement.edit'],
        'procurement.pay' => ['payments.edit', 'payments.edit'],
        'procurement.' => ['procurement.view', 'procurement.edit'],
        'suppliers.' => ['procurement.view', 'procurement.edit'],
        // reviewing is its own permission; preparing / resubmitting is "edit"
        'submittals.review' => ['submittals.view', 'submittals.review'],
        'submittals.' => ['submittals.view', 'submittals.edit'],
        'rfqs.' => ['procurement.view', 'procurement.edit'],
        'clients.' => ['clients.view', 'clients.manage'],
        'quotes.' => ['quotes.view', 'quotes.edit'],
        'tenders.' => ['tenders.view', 'tenders.edit'],
        'execution-requests.' => ['tenders.view', 'tenders.edit'],
        'contracts.' => ['contracts.view', 'contracts.edit'],
        'invoices.' => ['invoices.view', 'invoices.edit'],
        'payments.' => ['payments.view', 'payments.edit'],
        'guarantees.' => ['guarantees.view', 'guarantees.edit'],
        'financial.' => ['invoices.view', 'invoices.edit'],
        // Development projects: sales staff see them and sell, reserve and collect; everything else is accounting
        'accounting.real-estate.index' => [['accounting.view', 'units.sales.view'], 'accounting.edit'],
        'accounting.real-estate.show' => [['accounting.view', 'units.sales.view'], 'accounting.edit'],
        'accounting.real-estate.sales.' => [['accounting.view', 'units.sales.view'], ['accounting.edit', 'units.sales.edit']],
        'accounting.real-estate.confirm' => [['accounting.view', 'units.sales.view'], ['accounting.edit', 'units.sales.edit']],
        'accounting.real-estate.collect' => [['accounting.view', 'units.sales.view'], ['accounting.edit', 'units.sales.edit']],
        'accounting.real-estate.prices' => [['accounting.view', 'units.sales.view'], ['accounting.edit', 'units.sales.edit']],
        'accounting.reports.' => ['reports.view', 'reports.view'],
        'accounting.' => ['accounting.view', 'accounting.edit'],
        'reports' => ['reports.view', 'reports.view'],
        'statistics' => ['reports.view', 'reports.view'],
        'hr.payroll' => ['payroll.view', 'payroll.edit'],
        // Site engineers record attendance without seeing or editing salaries
        'hr.attendance' => [['hr.view', 'hr.attendance'], ['hr.edit', 'hr.attendance']],
        'hr.' => ['hr.view', 'hr.edit'],
        'users.' => ['users.view', 'users.edit'],
        'roles.' => ['users.view', 'users.edit'],
        'audit.' => ['audit.view', 'audit.view'],
        'customization.' => ['settings.view', 'settings.edit'],
        'activities.' => ['settings.view', 'settings.edit'],
        // Each step is checked against its own permission (edit / factory / finance) by SampleOrderService
        'samples.transition' => ['samples.view', ['samples.edit', 'samples.factory', 'samples.finance']],
        // Work orders: each step is checked against its own permission (edit / factory / quality)
        'workorders.transition' => ['workorders.view', ['workorders.edit', 'workorders.factory', 'workorders.quality']],
        'workorders.production' => ['workorders.view', 'workorders.factory'],
        'workorders.materials' => ['workorders.view', 'workorders.factory'],
        'deliveries.transition' => ['deliveries.view', 'deliveries.manage'],
        'deliveries.create' => ['deliveries.manage', 'deliveries.manage'],
        'deliveries' => ['deliveries.view', 'deliveries.manage'],
        'installations.transition' => ['install.view', 'install.manage'],
        'installations.create' => ['install.manage', 'install.manage'],
        'installations.edit' => ['install.manage', 'install.manage'],
        'installations' => ['install.view', 'install.manage'],
        'workorders.issue-recipe' => ['workorders.view', 'workorders.factory'],
        'workorders.log' => ['workorders.view', 'workorders.view'],
        'workorders.create' => ['workorders.edit', 'workorders.edit'],
        'workorders.edit' => ['workorders.edit', 'workorders.edit'],
        'workorders' => ['workorders.view', 'workorders.edit'],
        // Production recipes (BOM): read for viewers, edit for the factory floor
        'recipes' => ['workorders.view', 'workorders.factory'],
        // External orders shared with a partner factory: requester edits, partner runs production
        'external-orders.respond' => ['workorders.view', 'workorders.factory'],
        'external-orders.advance' => ['workorders.view', 'workorders.factory'],
        'external-orders' => ['workorders.view', 'workorders.edit'],
        // The forms themselves are for people who may save them, not just view
        'samples.create' => ['samples.edit', 'samples.edit'],
        'samples.edit' => ['samples.edit', 'samples.edit'],
        'samples' => ['samples.view', 'samples.edit'],
        'integrations.' => ['integrations.manage', 'integrations.manage'],
        'security.' => ['settings.edit', 'settings.edit'],
        'data-import.' => ['settings.edit', 'settings.edit'],
        'wathq.' => [['procurement.edit', 'products.edit'], ['procurement.edit', 'products.edit']],
        'settings' => ['settings.view', 'settings.edit'],
        'smart-broker.' => ['products.view', 'products.view'],
        'products.' => ['products.view', 'products.edit'],
        // quote requests customers send on the facility's building-material products
        'material-quotes.' => [['products.view', 'leads.view'], ['products.edit', 'leads.edit']],
        'categories.' => ['products.view', 'products.edit'],
        'attributes.by-category' => ['products.view', 'products.view'],
        'attributes.' => ['settings.view', 'settings.edit'],
        // the shape of the company's project tree is a setting; the tree of one project is project work
        'node-levels.' => ['settings.view', 'settings.edit'],
        'project-tree.' => [['contracting.projects.view', 'products.view'], ['contracting.projects.manage', 'products.edit']],
        'owners.' => ['products.view', 'products.edit'],
        'tenants.' => ['products.view', 'products.edit'],
        'maintenance.' => ['products.view', 'products.edit'],
        'rentals.' => ['products.view', 'products.edit'],
        'bookings.' => ['bookings.view', 'bookings.edit'],
        'offers.' => ['bookings.view', 'bookings.edit'],
        // real-estate roles keep reaching leads through bookings; contracting roles get leads.*
        'leads.' => [['bookings.view', 'leads.view'], ['bookings.edit', 'leads.edit']],
        'appointments.' => ['bookings.view', 'bookings.edit'],
    ];

    private static array $cache = [];

    // ================================================================= catalog

    /** Insert any missing catalog permission (+ its translations) into the existing tables. */
    public static function ensureCatalog(): void
    {
        $locales = ['ar', 'en', 'ur', 'zh'];
        foreach (self::CATALOG as $name => $labels) {
            $id = DB::table('permissions')->where('name', $name)->value('id');
            if (!$id) {
                $id = DB::table('permissions')->insertGetId(['name' => $name, 'is_active' => true, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
            $arabic = DB::table('permission_translations')->where('permission_id', $id)->where('locale', 'ar')->value('display_name');
            foreach ($locales as $i => $locale) {
                $row = DB::table('permission_translations')->where('permission_id', $id)->where('locale', $locale)->first();
                // Fill a non-Arabic label that was saved as a copy of the Arabic one (older seed data); never touch edited labels
                if ($row && $locale !== 'ar' && in_array($row->display_name, [$labels[0], $arabic], true) && $labels[$i] !== $labels[0]) {
                    DB::table('permission_translations')->where('id', $row->id)->update(['display_name' => $labels[$i], 'updated_at' => now()]);
                }
                if (!$row) {
                    DB::table('permission_translations')->insert([
                        'permission_id' => $id, 'locale' => $locale, 'name' => $name, 'display_name' => $labels[$i],
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /** Permission names of a template ('*' = everything in the catalog). */
    public static function templatePermissions(string $template): array
    {
        $names = self::TEMPLATES[$template] ?? [];

        return $names === ['*'] ? array_keys(self::CATALOG) : $names;
    }

    /** Role names a company may not use: they are the platform's own account roles. */
    public const RESERVED_ROLE_NAMES = ['admin', 'facility', 'client', 'moderator', 'facility_user'];

    // ================================================================= checks

    public static function facilityFor(User $user): ?Facility
    {
        return self::$cache['facility'][$user->id] ??= $user->facilities()->first();
    }

    /** Full access: platform admin, the global "facility" account role, or the facility owner. */
    public static function isOwnerLevel(User $user, ?Facility $facility = null): bool
    {
        $facility ??= self::facilityFor($user);

        return self::$cache['owner'][$user->id] ??= (
            $user->hasRole('admin')
            || $user->hasRole('facility')
            || ($facility && (int) $facility->owner_user_id === (int) $user->id)
        );
    }

    /** Is this user part of a facility through a job role (a team member)? */
    public static function isTeamMember(User $user): bool
    {
        $facility = self::facilityFor($user);

        return $facility !== null && DB::table('user_facility_role')
            ->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
            ->where('user_facility_role.user_id', $user->id)
            ->where('roles.facility_id', $facility->id)
            ->exists();
    }

    /** Permission names a team member holds in their facility (via their job roles). */
    public static function permissions(User $user): array
    {
        if (isset(self::$cache['perms'][$user->id])) {
            return self::$cache['perms'][$user->id];
        }
        $facility = self::facilityFor($user);
        if (!$facility) {
            return self::$cache['perms'][$user->id] = [];
        }

        return self::$cache['perms'][$user->id] = DB::table('user_facility_role')
            ->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
            ->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('user_facility_role.user_id', $user->id)
            ->where('roles.facility_id', $facility->id)
            ->where('permissions.is_active', true)
            ->distinct()->pluck('permissions.name')->all();
    }

    /** can($user, 'invoices.view') or any of several: can($user, ['a', 'b']). */
    public static function can(?User $user, string|array $permission): bool
    {
        if (!$user) {
            return false;
        }
        if (self::isOwnerLevel($user)) {
            return true;
        }
        $mine = self::permissions($user);
        foreach ((array) $permission as $p) {
            if (in_array($p, $mine, true)) {
                return true;
            }
            // "manage/edit" implies "view"
            if (str_ends_with($p, '.view')) {
                $base = substr($p, 0, -5);
                if (in_array($base . '.edit', $mine, true) || in_array($base . '.manage', $mine, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The permission(s) a facility route needs, or null when every member may open it; false = owner only. */
    public static function required(string $routeName, string $method): array|string|false|null
    {
        $name = str_starts_with($routeName, 'facility.') ? substr($routeName, 9) : $routeName;
        if (in_array($name, self::ALWAYS, true)) {
            return null;
        }
        $write = !in_array(strtoupper($method), ['GET', 'HEAD'], true);
        // a create or edit form is for people who may save it, not for viewers
        $form = !$write && preg_match('/\.(create|edit)$/', $name);
        foreach (self::RULES as $prefix => [$view, $edit]) {
            if ($name === rtrim($prefix, '.') || str_starts_with($name, $prefix)) {
                return $write || $form ? $edit : $view;
            }
        }

        return false;
    }

    public static function allows(User $user, string $routeName, string $method): bool
    {
        if (self::isOwnerLevel($user)) {
            return true;
        }
        $need = self::required($routeName, $method);
        if ($need === null) {
            return true;
        }
        if ($need === false) {
            return false;
        }

        return self::can($user, $need);
    }

    /** For the sidebar: may the current user open this route (GET)? */
    public static function canOpen(string $routeName): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        // The company dashboard is the owner's page; team members start from their own space
        if ($routeName === 'facility.dashboard' && !self::isOwnerLevel($user)) {
            return false;
        }

        return self::allows($user, $routeName, 'GET');
    }

    // ================================================================= project scope

    /** product_user_relations.relation_type for a member of a project's team. */
    public const PROJECT_MEMBER = 'project_member';

    /**
     * Is this member limited to the projects they are on? Only when every one of their
     * job roles is set to "assigned projects"; owners and any "all projects" role see everything.
     */
    public static function projectScoped(?User $user): bool
    {
        if (!$user || self::isOwnerLevel($user)) {
            return false;
        }
        if (isset(self::$cache['scoped'][$user->id])) {
            return self::$cache['scoped'][$user->id];
        }
        $facility = self::facilityFor($user);
        $scopes = $facility ? DB::table('user_facility_role')
            ->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
            ->where('user_facility_role.user_id', $user->id)
            ->where('roles.facility_id', $facility->id)
            ->pluck('roles.project_scope') : collect();

        return self::$cache['scoped'][$user->id] = $scopes->isNotEmpty() && $scopes->every(fn ($s) => $s === 'assigned');
    }

    /** Project ids a scoped member may see; null = no restriction. */
    public static function visibleProjectIds(?User $user): ?array
    {
        if (!self::projectScoped($user)) {
            return null;
        }

        return self::$cache['projects'][$user->id] ??= DB::table('product_user_relations')
            ->where('user_id', $user->id)->where('relation_type', self::PROJECT_MEMBER)
            ->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function canSeeProject(?User $user, $productId): bool
    {
        $ids = self::visibleProjectIds($user);

        return $ids === null || in_array((int) $productId, $ids, true);
    }

    /** Limit a query to the current member's projects (no-op for everyone else). */
    public static function scopeProjects($query, string $column = 'id', ?User $user = null)
    {
        $ids = self::visibleProjectIds($user ?? auth()->user());
        if ($ids !== null) {
            $query->whereIn($column, $ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /** Same for documents tied to a project through their contract (invoices, payments). */
    public static function scopeByContract($query, string $column = 'contract_id', ?User $user = null)
    {
        $ids = self::visibleProjectIds($user ?? auth()->user());
        if ($ids !== null) {
            $query->whereIn($column, DB::table('contracts')->whereIn('product_id', $ids === [] ? [0] : $ids)->select('id'));
        }

        return $query;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
