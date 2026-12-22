<?php

/*
|--------------------------------------------------------------------------
| Project lifecycle stages per kind of project
|--------------------------------------------------------------------------
| Data only: these rows are copied into a category's own stages when it has none, and missing languages are added to
| stages that already exist (matched by key). Names a company edited are never overwritten.
| names: locale => name.
*/

return [
    'contracting' => [
        ['key' => 'idea', 'default' => true, 'sla' => 72, 'names' => ['ar' => 'فكرة المشروع', 'en' => 'Idea', 'ur' => 'منصوبے کا خیال', 'zh' => '项目构想']],
        ['key' => 'feasibility', 'sla' => 96, 'names' => ['ar' => 'دراسة الجدوى', 'en' => 'Feasibility', 'ur' => 'فزیبلٹی اسٹڈی', 'zh' => '可行性研究']],
        ['key' => 'design', 'sla' => 168, 'names' => ['ar' => 'التصميم', 'en' => 'Design', 'ur' => 'ڈیزائن', 'zh' => '设计']],
        ['key' => 'bidding', 'sla' => 120, 'names' => ['ar' => 'طرح للمنافسة', 'en' => 'Bidding', 'ur' => 'ٹینڈرنگ', 'zh' => '招标']],
        ['key' => 'execution', 'sla' => 720, 'names' => ['ar' => 'التنفيذ', 'en' => 'Execution', 'ur' => 'تعمیل', 'zh' => '施工']],
        ['key' => 'inspection', 'sla' => 72, 'names' => ['ar' => 'الفحص والاستلام', 'en' => 'Inspection', 'ur' => 'معائنہ اور وصولی', 'zh' => '检查验收']],
        ['key' => 'handover', 'terminal' => true, 'names' => ['ar' => 'التسليم', 'en' => 'Handover', 'ur' => 'حوالگی', 'zh' => '交付']],
    ],
    // A development project built to sell its units
    'development' => [
        ['key' => 'land', 'default' => true, 'names' => ['ar' => 'تملك الأرض', 'en' => 'Land acquisition', 'ur' => 'زمین کا حصول', 'zh' => '土地获取']],
        ['key' => 'feasibility', 'names' => ['ar' => 'دراسة الجدوى', 'en' => 'Feasibility', 'ur' => 'فزیبلٹی اسٹڈی', 'zh' => '可行性研究']],
        ['key' => 'design', 'names' => ['ar' => 'التصميم والتراخيص', 'en' => 'Design and permits', 'ur' => 'ڈیزائن اور اجازت نامے', 'zh' => '设计与许可']],
        ['key' => 'off_plan', 'names' => ['ar' => 'البيع على الخارطة', 'en' => 'Off-plan sales', 'ur' => 'نقشے پر فروخت', 'zh' => '期房销售']],
        ['key' => 'execution', 'names' => ['ar' => 'التنفيذ', 'en' => 'Construction', 'ur' => 'تعمیر', 'zh' => '施工']],
        ['key' => 'handover', 'names' => ['ar' => 'تسليم الوحدات', 'en' => 'Unit handover', 'ur' => 'یونٹس کی حوالگی', 'zh' => '单元交付']],
        ['key' => 'closed', 'terminal' => true, 'names' => ['ar' => 'إغلاق المشروع', 'en' => 'Project closed', 'ur' => 'منصوبہ بند', 'zh' => '项目结束']],
    ],
];
