<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Append-only audit trail for a facility: who changed what, when, from where.
 * Written by the Auditable trait (model events) and by record()/event() for
 * actions that are not a single model save (role permissions, approvals...).
 */
class AuditTrail
{
    /** Model class => Arabic label (translated with __() when shown). */
    public const LABELS = [
        \App\Models\Contract::class => 'عقد',
        \App\Models\Invoice::class => 'فاتورة',
        \App\Models\Payment::class => 'دفعة',
        \App\Models\Voucher::class => 'سند',
        \App\Models\AccountingEntry::class => 'قيد محاسبي',
        \App\Models\AccountingPeriod::class => 'فترة محاسبية',
        \App\Models\ChartOfAccount::class => 'حساب في الدليل',
        \App\Models\PurchaseOrder::class => 'أمر شراء',
        \App\Models\PaymentCertificate::class => 'مستخلص',
        \App\Models\VariationOrder::class => 'أمر تغيير',
        \App\Models\Subcontract::class => 'عقد مقاول باطن',
        \App\Models\BoqItem::class => 'بند كميات',
        \App\Models\Quote::class => 'عرض سعر',
        \App\Models\Employee::class => 'موظف',
        \App\Models\PayrollRun::class => 'مسير رواتب',
        \App\Models\EmployeeAdvance::class => 'سلفة موظف',
        \App\Models\BankGuarantee::class => 'ضمان بنكي',
        \App\Models\Role::class => 'دور وظيفي',
        \App\Models\Approval::class => 'طلب موافقة',
        \App\Models\ApprovalLimit::class => 'حد اعتماد',
        \App\Models\Product::class => 'مشروع / عقار',
        \App\Models\AssetCategory::class => 'فئة أصول',
        \App\Models\BoqItemBudget::class => 'ميزانية بند كميات',
        \App\Models\Client::class => 'عميل',
        \App\Models\CostCenter::class => 'مركز تكلفة',
        \App\Models\DailyReport::class => 'تقرير يومي',
        \App\Models\DailyReportLabour::class => 'عمالة التقرير اليومي',
        \App\Models\DailyReportProgress::class => 'إنجاز التقرير اليومي',
        \App\Models\DeliveryNote::class => 'إذن تسليم',
        \App\Models\ExternalWorkOrder::class => 'أمر تصنيع خارجي',
        \App\Models\InspectionTemplate::class => 'نموذج فحص',
        \App\Models\InspectionTemplateItem::class => 'بند نموذج فحص',
        \App\Models\InstallationOrder::class => 'أمر تركيب',
        \App\Models\JournalEntry::class => 'قيد يومية',
        \App\Models\ProductionRecipe::class => 'وصفة إنتاج',
        \App\Models\ProjectCostEntry::class => 'تكلفة مشروع',
        \App\Models\ProjectMember::class => 'عضو فريق المشروع',
        \App\Models\ReCollection::class => 'تحصيل بيع عقاري',
        \App\Models\ReCost::class => 'تكلفة تطوير عقاري',
        \App\Models\ReEscrowWithdrawal::class => 'سحب من حساب الضمان',
        \App\Models\ReInstallment::class => 'قسط بيع عقاري',
        \App\Models\ReProject::class => 'مشروع تطوير عقاري',
        \App\Models\ReSale::class => 'بيع وحدة',
        \App\Models\ReUnit::class => 'وحدة تطوير',
        \App\Models\RetentionReleasePlan::class => 'خطة الإفراج عن المحتجزات',
        \App\Models\SafetyIncident::class => 'حادث سلامة',
        \App\Models\SampleOrder::class => 'طلب عينة',
        \App\Models\Supplier::class => 'مورد',
        \App\Models\WorkOrder::class => 'أمر تصنيع',
        \App\Models\WorkspaceCorrespondence::class => 'مراسلة مساحة المشروع',
        \App\Models\WorkspaceDocument::class => 'مستند مساحة المشروع',
        \App\Models\WorkspaceDocumentRevision::class => 'إصدار مستند',
        \App\Models\WorkspaceRfi::class => 'طلب استيضاح',
    ];

    public const EVENTS = [
        'created' => 'إنشاء',
        'updated' => 'تعديل',
        'deleted' => 'حذف',
        'permissions' => 'تغيير صلاحيات',
        'roles' => 'تغيير أدوار الموظف',
        'members' => 'تغيير فريق المشروع',
        'approval_requested' => 'طلب موافقة',
        'approval_step' => 'موافقة مرحلية',
        'approved' => 'اعتماد',
        'rejected' => 'رفض',
    ];

    /** Column => Arabic label for the audit page; other columns show their own name. */
    public const FIELDS = [
        'status' => 'الحالة', 'amount' => 'المبلغ', 'total' => 'الإجمالي', 'subtotal' => 'قبل الضريبة',
        'tax_amount' => 'الضريبة', 'tax_rate' => 'نسبة الضريبة', 'net_amount' => 'الصافي', 'paid_amount' => 'المدفوع',
        'remaining_amount' => 'المتبقي', 'value' => 'القيمة', 'total_amount' => 'الإجمالي', 'name' => 'الاسم',
        'title' => 'العنوان', 'number' => 'الرقم', 'reference' => 'المرجع', 'invoice_number' => 'رقم الفاتورة',
        'contract_number' => 'رقم العقد', 'payment_method' => 'طريقة الدفع', 'payment_date' => 'تاريخ الدفع',
        'due_date' => 'تاريخ الاستحقاق', 'start_date' => 'البداية', 'end_date' => 'النهاية', 'entry_date' => 'تاريخ القيد',
        'entry_type' => 'مدين/دائن', 'account_id' => 'الحساب', 'description' => 'الوصف', 'notes' => 'ملاحظات',
        'quantity' => 'الكمية', 'unit_rate' => 'سعر الوحدة', 'unit' => 'الوحدة', 'retention_rate' => 'نسبة الضمان',
        'retention_amount' => 'الضمان المحتجز', 'cumulative_percent' => 'نسبة الإنجاز', 'gross_this' => 'قيمة الفترة',
        'basic_salary' => 'الراتب الأساسي', 'total_net' => 'صافي الرواتب', 'total_gross' => 'إجمالي الرواتب',
        'max_amount' => 'الحد الأعلى', 'document_type' => 'نوع المستند', 'project_scope' => 'نطاق المشاريع',
        'permissions' => 'الصلاحيات', 'roles' => 'الأدوار', 'members' => 'الفريق', 'decided_by' => 'صاحب القرار', 'requested_by' => 'مقدم الطلب',
        'supplier_name' => 'المورد', 'client_name' => 'العميل', 'is_active' => 'نشط', 'approved_at' => 'تاريخ الاعتماد',
        'level' => 'المستوى', 'is_system' => 'حساب نظامي', 'created_by' => 'أنشأه', 'facility_id' => 'المنشأة',
        'account_code' => 'رمز الحساب', 'account_type' => 'نوع الحساب', 'account_category' => 'تصنيف الحساب',
        'account_name_ar' => 'اسم الحساب (عربي)', 'account_name_en' => 'اسم الحساب (إنجليزي)',
        'normal_balance' => 'طبيعة الحساب', 'credit' => 'دائن', 'debit' => 'مدين',
        'balance' => 'الرصيد', 'current_balance' => 'الرصيد الحالي', 'opening_balance' => 'الرصيد الافتتاحي',
        'parent_account_id' => 'الحساب الأب', 'year' => 'السنة', 'code' => 'الرمز', 'method' => 'الطريقة',
        'cost_account' => 'حساب التكلفة', 'expense_account' => 'حساب المصروف',
        'declining_factor' => 'معامل التناقص', 'residual_percent' => 'نسبة الخردة', 'useful_life_years' => 'العمر الإنتاجي',
        'useful_life_months' => 'العمر الإنتاجي (شهر)', 'accumulated_account' => 'حساب مجمع الإهلاك',
        'product_id' => 'المنتج/المشروع', 'asset_id' => 'الأصل', 'category_id' => 'التصنيف',
        'unit_product_id' => 'الوحدة', 'city_id' => 'المدينة', 'level_id' => 'المستوى',
        'parent_id' => 'العنصر الأب', 'owner_user_id' => 'المالك', 'user_id' => 'المستخدم',
        'neighborhood_id' => 'الحي',
        'id' => 'الرقم التعريفي', 'rate' => 'النسبة', 'type' => 'النوع', 'issue_date' => 'تاريخ الإصدار',
        'expiry_date' => 'تاريخ الانتهاء', 'contract_id' => 'العقد', 'invoice_id' => 'الفاتورة', 'payment_id' => 'الدفعة',
        'role_id' => 'الدور', 'steps' => 'مراحل الاعتماد', 'payload' => 'بيانات الطلب', 'approvable_id' => 'رقم
        المستند', 'approvable_type' => 'نوع المستند', 'reference_number' => 'الرقم المرجعي', 'period_id' => 'الفترة
        المحاسبية', 'reference_id' => 'المستند المرتبط', 'reference_type' => 'نوع المستند المرتبط', 'decided_at' =>
        'تاريخ القرار', 'priority' => 'الأولوية', 'address' => 'العنوان', 'price' => 'السعر', 'phone' => 'الجوال',
        'posted_at' => 'تاريخ الترحيل', 'total_debit' => 'إجمالي المدين', 'total_credit' => 'إجمالي الدائن',
        'journal_entry_id' => 'قيد اليومية', 'cost_center_id' => 'مركز التكلفة', 'client_id' => 'العميل', 'owner_id' =>
        'المالك', 'tenant_id' => 'المستأجر', 'supplier_id' => 'المورد', 'contract_type' => 'نوع العقد', 'deposit_amount' =>
        'العربون', 'payment_frequency' => 'تكرار الدفع', 'total_installments' => 'عدد الأقساط', 'paid_installments' =>
        'الأقساط المسددة', 'next_payment_date' => 'تاريخ الدفعة القادمة', 'invoice_type' => 'نوع الفاتورة',
        'installment_number' => 'رقم القسط', 'is_verified' => 'موثق', 'hire_date' => 'تاريخ التعيين', 'id_number' => 'رقم
        الهوية', 'nationality' => 'الجنسية', 'employee_number' => 'الرقم الوظيفي', 'housing_allowance' => 'بدل السكن',
        'transport_allowance' => 'بدل النقل', 'other_allowance' => 'بدلات أخرى', 'iban' => 'الآيبان', 'bank_name' => 'البنك',
        'period_name' => 'اسم الفترة', 'period_type' => 'نوع الفترة', 'role' => 'الدور', 'submitted_at' => 'تاريخ الإرسال',
        'reviewed_at' => 'تاريخ المراجعة', 'reviewed_by' => 'المراجع', 'approved_by' => 'المعتمِد', 'completed_at' =>
        'تاريخ الإنجاز', 'completion_percent' => 'نسبة الإنجاز', 'percent' => 'النسبة', 'cost' => 'التكلفة', 'category' =>
        'الفئة', 'subject' => 'الموضوع', 'body' => 'النص', 'note' => 'ملاحظة', 'revision' => 'الإصدار', 'report_date' =>
        'تاريخ التقرير', 'weather' => 'الطقس', 'workers' => 'العمال', 'severity' => 'الخطورة', 'occurred_at' => 'وقت
        الوقوع', 'items' => 'البنود', 'received_by' => 'المستلم', 'delivered_at' => 'تاريخ التسليم', 'scheduled_date' =>
        'التاريخ المجدول', 'started_at' => 'تاريخ البدء', 'assigned_to' => 'المسند إليه', 'sale_date' => 'تاريخ
        البيع', 'buyer_name' => 'المشتري', 'down_payment' => 'الدفعة الأولى', 'collection_date' => 'تاريخ التحصيل',
        'lifecycle_stage_id' => 'المرحلة', 'stage_entered_at' => 'تاريخ دخول المرحلة', 'invite_email' => 'بريد الدعوة',
        'message' => 'الرسالة', 'scope' => 'النطاق', 'kind' => 'النوع', 'source' => 'المصدر', 'source_type' => 'نوع المصدر',
        'source_id' => 'رقم المصدر', 'voucher_date' => 'تاريخ السند', 'cash_account_id' => 'حساب النقدية', 'counter_account_id'
        => 'الحساب المقابل', 'certificate_number' => 'رقم المستخلص', 'period_from' => 'من تاريخ', 'period_to' => 'إلى
        تاريخ', 'gross_to_date' => 'الإجمالي حتى تاريخه', 'advance_recovery' => 'استرداد الدفعة المقدمة',
        'guarantee_number' => 'رقم الضمان', 'commission_amount' => 'العمولة', 'agreed_total' => 'الإجمالي المتفق عليه',
        'question' => 'السؤال', 'answer' => 'الإجابة', 'answered_at' => 'تاريخ الإجابة', 'claimed_at' => 'تاريخ
        المطالبة', 'released_at' => 'تاريخ الإفراج',
        'supplier_phone' => 'جوال المورد', 'supplier_facility_id' => 'المورد على المنصة', 'total_deductions' => 'إجمالي
        الاستقطاعات', 'advance_deductions' => 'استقطاع السلف', 'id_type' => 'نوع الهوية', 'id_expiry' => 'انتهاء
        الهوية', 'passport_expiry' => 'انتهاء الجواز', 'passport_number' => 'رقم الجواز', 'contract_end_date' => 'نهاية عقد
        العمل', 'work_permit_expiry' => 'انتهاء رخصة العمل', 'work_permit_number' => 'رقم رخصة العمل',
        'gosi_registration_date' => 'تاريخ التسجيل في التأمينات', 'national_id' => 'رقم الهوية الوطنية', 'gosi_law' =>
        'نظام التأمينات', 'termination_date' => 'تاريخ انتهاء الخدمة', 'partner_facility_id' => 'المنشأة الشريكة',
        'requester_facility_id' => 'المنشأة الطالبة', 'vehicle_no' => 'رقم المركبة', 'driver_name' => 'اسم السائق',
        'client_phone' => 'جوال العميل', 'work_order_id' => 'أمر التصنيع', 'site_address' => 'عنوان الموقع', 're_project_id' =>
        'مشروع التطوير', 'sample_order_id' => 'طلب العينة', 'closed_at' => 'تاريخ الإغلاق', 'invoice_kind' => 'صنف
        الفاتورة', 'tax_category' => 'الفئة الضريبية', 'is_free' => 'مجانية', 'payment_certificate_id' => 'المستخلص',
        'subcontract_id' => 'عقد الباطن', 'additional_info' => 'معلومات إضافية', 'review_status' => 'حالة المراجعة',
        'counterpart_invoice_id' => 'فاتورة الطرف المقابل', 'counterpart_journal_id' => 'قيد الطرف المقابل',
        'counterpart_facility_id' => 'الطرف المقابل', 'review_note' => 'ملاحظة المراجعة', 'submitted_by_facility_id' =>
        'المنشأة المرسلة', 'previous_gross' => 'الإجمالي السابق', 'lost_days' => 'أيام العمل الضائعة',
        'injured_count' => 'عدد المصابين', 'work_hours' => 'ساعات العمل', 'work_stopped' => 'توقف العمل', 'responded_at' =>
        'تاريخ الرد', 'responded_by' => 'صاحب الرد', 'response_note' => 'ملاحظة الرد', 'acceptance_status' => 'حالة
        القبول', 'host_facility_id' => 'المنشأة المضيفة', 'member_facility_id' => 'المنشأة العضو', 'boq_item_id' => 'بند
        الكميات',
        'national_id' => 'رقم الهوية الوطنية', 'reported_by' => 'المُبلِّغ', 'submitted_by' => 'مقدم التقرير',
        'invited_by' => 'صاحب الدعوة', 'late_fee_rate' => 'نسبة غرامة التأخير', 'late_fee_amount' => 'غرامة التأخير',
        'execution_bid_id' => 'العرض المرسى', 'early_payment_discount' => 'خصم السداد المبكر', 'variation_order_id' => 'أمر
        التغيير', 'google_maps_url' => 'رابط الخريطة', 'available_from' => 'متاح من', 'check_number' => 'رقم الشيك',
        'late_fee_paid' => 'غرامة التأخير المدفوعة', 'processing_fee' => 'رسوم المعالجة', 'discount_applied' => 'الخصم
        المطبق', 'payment_reference' => 'مرجع الدفع', 'offer_id' => 'العرض', 'renewal_terms' => 'شروط التجديد',
        'commission_rate' => 'نسبة العمولة', 'property_owner_id' => 'مالك العقار', 'termination_terms' => 'شروط الإنهاء',
        'handed_over_at' => 'تاريخ التسليم', 'cost_recognized' => 'التكلفة المعترف بها', 'revenue_recognized' => 'الإيراد
        المعترف به',
        'commission' => 'العمولة', 'base_amount' => 'المبلغ الأساسي', 'cash_margin' => 'الغطاء النقدي', 'tender_reference' =>
        'مرجع المناقصة', 'history' => 'السجل', 'seq' => 'الترتيب', 'other' => 'أخرى', 'labour' => 'العمالة', 'equipment' =>
        'المعدات', 'materials' => 'المواد', 'subcontract' => 'مقاولو الباطن', 'cost_type' => 'نوع التكلفة', 'paid_from' =>
        'مدفوع من', 'latitude' => 'خط العرض', 'longitude' => 'خط الطول', 'is_off_plan' => 'بيع على الخارطة',
        'revenue_method' => 'طريقة الاعتراف بالإيراد', 'allocation_basis' => 'أساس التوزيع', 'estimated_total_cost' =>
        'التكلفة التقديرية', 'escrow_retention_percent' => 'نسبة الاحتجاز في حساب الضمان', 'rett_rate' => 'نسبة
        ضريبة التصرفات العقارية', 'first_home' => 'المسكن الأول', 'buyer_phone' => 'جوال المشتري', 'buyer_user_id'
        => 'حساب المشتري', 'rett_borne_by' => 'من يتحمل ضريبة التصرفات', 'buyer_id_number' => 'هوية المشتري',
        'buyer_is_citizen' => 'المشتري مواطن', 're_sale_id' => 'عملية البيع', 'rett_amount' => 'ضريبة التصرفات
        العقارية', 'rett_exemption' => 'إعفاء ضريبة التصرفات', 'collected' => 'المحصل', 'advance_cap' => 'سقف
        الدفعة المقدمة', 'advance_rate' => 'نسبة الدفعة المقدمة', 'advance_recovery_rate' => 'نسبة استرداد
        الدفعة المقدمة', 'contract_duration_months' => 'مدة العقد بالأشهر', 'sort' => 'الترتيب', 'party' => 'الطرف',
        'terms_conditions' => 'الشروط والأحكام', 'allocated_cost' => 'التكلفة الموزعة', 'credit_account' => 'الحساب
        الدائن', 'is_current' => 'الحالي', 'transferred_to_finished' => 'محول للمخزون الجاهز', 'rett_paid_at' => 'تاريخ
        سداد ضريبة التصرفات', 'escrow_account_code' => 'حساب الضمان', 'purpose' => 'الغرض', 'consultant_name' =>
        'المستشار', 'withdrawal_date' => 'تاريخ السحب', 'certified_percent' => 'النسبة المعتمدة', 'lead_id' => 'العميل
        المحتمل', 'payment_plan' => 'خطة الدفع', 'ejar_contract_number' => 'رقم عقد إيجار', 'due_at_percent' => 'يستحق عند
        نسبة', 'stage_reached_at' => 'تاريخ بلوغ المرحلة', 'vat_number' => 'الرقم الضريبي', 'inspection_template_id' =>
        'نموذج الفحص', 'client_email' => 'بريد العميل', 'quote_number' => 'رقم عرض السعر', 'discipline' => 'التخصص',
        'to_facility_id' => 'إلى المنشأة', 'from_facility_id' => 'من المنشأة', 'reply_to_id' => 'ردٌّ على', 'response_due' =>
        'موعد الرد', 'visibility' => 'الظهور', 'attachable_id' => 'رقم المرفق به', 'attachable_type' => 'نوع المرفق به',
        'owner_facility_id' => 'المنشأة المالكة', 'path' => 'الملف', 'mime_type' => 'نوع الملف', 'size_bytes' => 'حجم
        الملف', 'uploaded_by' => 'رفعه', 'original_name' => 'اسم الملف', 'workspace_document_id' => 'المستند',
        'uploaded_by_facility_id' => 'المنشأة الرافعة', 'current_revision' => 'الإصدار الحالي', 'hours' => 'الساعات',
        'trade' => 'المهنة', 'daily_rate' => 'الأجر اليومي', 'daily_report_id' => 'التقرير اليومي', 'answered_by' =>
        'المجيب', 'acknowledged_at' => 'تاريخ الإقرار', 'acknowledged_by' => 'المقر', 'milestone' => 'المرحلة
        الرئيسية', 'period' => 'الفترة',
    ];

    public static function fieldLabel(string $field): string
    {
        return isset(self::FIELDS[$field]) ? __(self::FIELDS[$field]) : $field;
    }

    private const STATUS = [
        'draft' => 'مسودة', 'pending' => 'بانتظار الاعتماد', 'approved' => 'معتمد', 'rejected' => 'مرفوض',
        'sent' => 'مرسل', 'accepted' => 'مقبول', 'invoiced' => 'مفوتر', 'paid' => 'مدفوع', 'completed' => 'مكتمل',
        'cancelled' => 'ملغي', 'confirmed' => 'مؤكد', 'active' => 'نشط', 'open' => 'مفتوح', 'closed' => 'مغلق',
        'all' => 'كل مشاريع الشركة', 'assigned' => 'المشاريع المسند لها فقط',
        'in_progress' => 'قيد التنفيذ', 'quality_check' => 'فحص الجودة', 'in_production' => 'قيد الإنتاج', 'handed_to_sales' =>
        'سلم للمبيعات', 'sent_to_factory' => 'أرسل للمصنع', 'pending_finance' => 'بانتظار المالية', 'for_review' =>
        'للمراجعة', 'provisional_handover' => 'استلام ابتدائي', 'near_miss' => 'حادث وشيك', 'delivered' => 'تم التسليم',
        'received' => 'مستلم', 'purchase_order' => 'أمر شراء', 'payment_certificate' => 'مستخلص', 'retention_release' => 'إفراج عن
        محتجزات', 'cost_of_sales' => 'تكلفة المبيعات', 'long_term_liability' => 'خصوم طويلة الأجل',
        'bank_transfer' => 'تحويل بنكي', 'out_of_scope' => 'خارج النطاق', 'invoice_cancel' => 'إلغاء فاتورة', 'handed_over' => 'تم التسليم', 'real_estate' => 'عقاري',
        'point_in_time' => 'عند نقطة زمنية', 'under_construction' => 'تحت الإنشاء',
        'national_id' => 'هوية وطنية', 'iqama' => 'إقامة', 'passport' => 'جواز سفر',
        'performance' => 'ضمان حسن تنفيذ', 'supplier_payment' => 'سداد مورد', 'payment' => 'دفعة', 'posted' => 'مرحل',
        'allocation' => 'توزيع', 'subcontract' => 'عقد باطن', 'project' => 'مشروع', 'normal' => 'عادي', 'operating_revenue' =>
        'إيرادات تشغيلية', 'planning' => 'تخطيط', 'area' => 'المساحة', 'reserved' => 'محجوز', 'buyer' => 'المشتري',
        'available' => 'متاح', 'contracted' => 'متعاقد عليه', 'sold' => 'مباع', 're_sale' => 'بيع وحدة', 'price' => 'السعر',
        'partial' => 'جزئي', 'execution' => 'تنفيذ / مقاولات', 'simplified' => 'مبسطة', 'down_payment' => 'دفعة أولى', 'system'
        => 'النظام', 'invoice' => 'فاتورة', 'receipt' => 'سند قبض', 'progress' => 'إنجاز', 'client' => 'العميل', 'progress_claim'
        => 'مستخلص', 'standard' => 'قياسية', 'limited' => 'محدود', 'custom' => 'مخصص', 'ls' => 'مقطوعية', 'inactive' => 'غير
        نشط', 'purchase' => 'مشتريات', 'land' => 'أرض', 're_cost' => 'تكلفة تطوير', 're_project' => 'مشروع تطوير',
        'development' => 'تطوير', 'administrative_expense' => 'مصروفات إدارية', 'monthly' => 'شهري', 'subcontractor' => 'مقاول
        باطن', 'invited' => 'مدعو', 'submitted' => 'مُرسل', 'workspace' => 'مساحة المشروع', 'voucher' => 'سند', 'rett' =>
        'ضريبة التصرفات العقارية', 'over_time' => 'على مدى زمني', 're_escrow_withdrawal' => 'سحب من حساب
        الضمان', 'sale' => 'بيع', 'quality' => 'الجودة', 'rent' => 'إيجار', 'quarterly' => 'ربعي', 'deposit' => 'عربون', 'exempt'
        => 'معفى', 'high' => 'عالية', 'letter' => 'خطاب', 'hot' => 'ساخن', 'mason' => 'بناء', 'labourer' => 'عامل', 'medium' =>
        'متوسطة', 'answered' => 'تمت الإجابة', 'acknowledged' => 'تم الإقرار', 'planned' => 'مجدولة', 'released' => 'مفرج
        عنه', 'retention' => 'محتجزات', 'ready' => 'جاهز', 'presented' => 'مقدّم', 'scheduled' => 'مجدول', 'installed' => 'تم
        التركيب', 'dispatched' => 'تم الشحن', 'payroll' => 'مسير رواتب',
    ];

    private const ACCOUNT_TYPES = [
        'asset' => 'أصول', 'liability' => 'خصوم', 'equity' => 'حقوق ملكية',
        'revenue' => 'إيرادات', 'income' => 'إيرادات', 'expense' => 'مصروفات', 'current_asset' => 'أصول متداولة',
        'fixed_asset' => 'أصول ثابتة', 'current_liability' => 'خصوم متداولة',
        'debit' => 'مدين', 'credit' => 'دائن', 'earnings' => 'أرباح', 'reserve' => 'احتياطي', 'summary' => 'تجميعي',
        'operating_expense' => 'مصروفات تشغيلية', 'other_revenue' => 'إيرادات أخرى',
        'straight_line' => 'قسط ثابت', 'declining' => 'رصيد متناقص', 'declining_balance' => 'رصيد متناقص',
        'units_of_production' => 'وحدات إنتاج',
    ];

    /** A value as people read it: user ids as names, statuses in words. */
    public static function display(string $field, $value): string
    {
        static $names = [];
        if (($field === 'user_id' || str_ends_with($field, '_by')) && is_numeric($value)) {
            return $names[$value] ??= (string) (\App\Models\User::whereKey($value)->value('name') ?? ('#' . $value));
        }
        if (in_array($field, ['status', 'project_scope'], true) && is_string($value) && isset(self::STATUS[$value])) {
            return __(self::STATUS[$value]);
        }
        if (in_array($field, ['account_type', 'account_category', 'normal_balance', 'entry_type', 'method'], true) && is_string($value) && isset(self::ACCOUNT_TYPES[$value])) {
            return __(self::ACCOUNT_TYPES[$value]);
        }
        if (is_string($value) && $value !== '') {
            // a model class (approvable_type, reference_type…) reads as the document's name
            if (str_starts_with($value, 'App\\Models\\')) {
                return self::label($value);
            }
            if (str_ends_with($field, '_type') && isset(self::LABELS['App\\Models\\' . \Illuminate\Support\Str::studly($value)])) {
                return __(self::LABELS['App\\Models\\' . \Illuminate\Support\Str::studly($value)]);
            }
            // other status-like codes, then the app's own enum labels for this column
            if (preg_match('/^[a-z]+(_[a-z]+)*$/', $value)) {
                if (isset(self::STATUS[$value])) {
                    return __(self::STATUS[$value]);
                }
                if (isset(self::ACCOUNT_TYPES[$value])) {
                    return __(self::ACCOUNT_TYPES[$value]);
                }
                $enum = 'enums.' . $field . '.' . $value;
                if (__($enum) !== $enum) {
                    return __($enum);
                }
            }
        }

        return self::show($value);
    }

    public static function show($value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? __('نعم') : __('لا');
        }
        if (is_array($value)) {
            return implode('، ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $value));
        }

        return (string) $value;
    }

    public static function record(Model $model, string $event): void
    {
        $exclude = method_exists($model, 'auditExclude') ? $model->auditExclude() : ['created_at', 'updated_at'];
        $old = null;
        $new = null;

        if ($event === 'updated') {
            $changes = array_diff_key($model->getChanges(), array_flip($exclude));
            if ($changes === []) {
                return;
            }
            $original = $model->getRawOriginal();
            $old = [];
            foreach ($changes as $k => $v) {
                $old[$k] = $original[$k] ?? null;
            }
            $new = $changes;
        } elseif ($event === 'created') {
            $new = array_diff_key($model->getAttributes(), array_flip($exclude));
        } else {
            $old = array_diff_key($model->getRawOriginal(), array_flip($exclude));
        }

        self::write(self::facilityOf($model), get_class($model), $model->getKey(), $event, $old, $new);
    }

    /** An action that is not a plain save, e.g. a role's permissions were replaced. */
    public static function event(?int $facilityId, Model|string $subject, $subjectId, string $event, ?array $old = null, ?array $new = null): void
    {
        $type = $subject instanceof Model ? get_class($subject) : $subject;
        $id = $subject instanceof Model ? $subject->getKey() : $subjectId;
        self::write($facilityId, $type, $id, $event, $old, $new);
    }

    public static function label(string $type): string
    {
        return __(self::LABELS[$type] ?? class_basename($type));
    }

    private static function facilityOf(Model $model): ?int
    {
        if (method_exists($model, 'auditFacilityId')) {
            return $model->auditFacilityId();
        }
        $id = $model->getAttribute('facility_id');
        if ($id) {
            return (int) $id;
        }
        $user = auth()->user();

        return $user ? FacilityAccess::facilityFor($user)?->id : null;
    }

    private static function write(?int $facilityId, string $type, $id, string $event, ?array $old, ?array $new): void
    {
        try {
            $request = app()->runningInConsole() ? null : request();
            DB::table('audit_logs')->insert([
                'facility_id' => $facilityId,
                'user_id' => auth()->id(),
                'auditable_type' => $type,
                'auditable_id' => $id,
                'event' => $event,
                'old_values' => $old === null ? null : json_encode(self::clean($old), JSON_UNESCAPED_UNICODE),
                'new_values' => $new === null ? null : json_encode(self::clean($new), JSON_UNESCAPED_UNICODE),
                'ip_address' => $request?->ip(),
                'url' => $request ? mb_substr($request->method() . ' ' . $request->path(), 0, 255) : 'console',
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // The audit trail must never block the business action itself
            report($e);
        }
    }

    /** Keep values small and JSON-safe. */
    private static function clean(array $values): array
    {
        foreach ($values as $k => $v) {
            if ($v instanceof \DateTimeInterface) {
                $values[$k] = $v->format('Y-m-d H:i:s');
            } elseif (is_string($v) && mb_strlen($v) > 500) {
                $values[$k] = mb_substr($v, 0, 500) . '…';
            } elseif (is_object($v)) {
                $values[$k] = method_exists($v, '__toString') ? (string) $v : json_encode($v);
            }
        }

        return $values;
    }
}
