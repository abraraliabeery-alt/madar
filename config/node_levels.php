<?php

/*
|--------------------------------------------------------------------------
| Starting templates for a company's project tree
|--------------------------------------------------------------------------
| Data only: applying a template copies these rows into the company's own node_levels, after which the company renames,
| reorders, adds or removes levels freely. No code reads these names or keys to decide anything; behaviour comes from
| the flags (is_project_root, is_sellable, has_area) and the allowed children.
|
| names: locale => [singular, plural]. children: keys of the levels allowed directly under this one.
*/

return [
    'templates' => [
        'developer' => [
            'label' => ['ar' => 'مطور عقاري', 'en' => 'Real-estate developer', 'ur' => 'رئیل اسٹیٹ ڈویلپر', 'zh' => '房地产开发商'],
            'levels' => [
                'land' => [
                    'icon' => 'fas fa-map', 'has_area' => true,
                    'names' => ['ar' => ['أرض', 'أراضي'], 'en' => ['Land', 'Lands'], 'ur' => ['زمین', 'زمینیں'], 'zh' => ['土地', '土地']],
                    'children' => ['building', 'apartment'],
                ],
                'project' => [
                    'icon' => 'fas fa-city', 'is_project_root' => true,
                    'names' => ['ar' => ['مشروع', 'مشاريع'], 'en' => ['Project', 'Projects'], 'ur' => ['منصوبہ', 'منصوبے'], 'zh' => ['项目', '项目']],
                    'children' => ['land', 'building', 'apartment'],
                ],
                'building' => [
                    'icon' => 'fas fa-building',
                    'names' => ['ar' => ['عمارة', 'عمارات'], 'en' => ['Building', 'Buildings'], 'ur' => ['عمارت', 'عمارتیں'], 'zh' => ['楼栋', '楼栋']],
                    'children' => ['floor', 'apartment'],
                ],
                'floor' => [
                    'icon' => 'fas fa-bars-staggered', 'has_area' => true,
                    'names' => ['ar' => ['طابق', 'طوابق'], 'en' => ['Floor', 'Floors'], 'ur' => ['منزل', 'منزلیں'], 'zh' => ['楼层', '楼层']],
                    'children' => ['apartment'],
                ],
                'apartment' => [
                    'icon' => 'fas fa-door-open', 'is_sellable' => true, 'has_area' => true,
                    'names' => ['ar' => ['شقة', 'شقق'], 'en' => ['Apartment', 'Apartments'], 'ur' => ['اپارٹمنٹ', 'اپارٹمنٹس'], 'zh' => ['公寓', '公寓']],
                    'children' => ['room'],
                ],
                'room' => [
                    'icon' => 'fas fa-vector-square', 'has_area' => true,
                    'names' => ['ar' => ['غرفة', 'غرف'], 'en' => ['Room', 'Rooms'], 'ur' => ['کمرہ', 'کمرے'], 'zh' => ['房间', '房间']],
                    'children' => [],
                ],
            ],
        ],
        'contractor' => [
            'label' => ['ar' => 'مقاول', 'en' => 'Contractor', 'ur' => 'ٹھیکیدار', 'zh' => '承包商'],
            'levels' => [
                'project' => [
                    'icon' => 'fas fa-helmet-safety', 'is_project_root' => true,
                    'names' => ['ar' => ['مشروع', 'مشاريع'], 'en' => ['Project', 'Projects'], 'ur' => ['منصوبہ', 'منصوبے'], 'zh' => ['项目', '项目']],
                    'children' => ['phase', 'building'],
                ],
                'phase' => [
                    'icon' => 'fas fa-layer-group',
                    'names' => ['ar' => ['مرحلة', 'مراحل'], 'en' => ['Phase', 'Phases'], 'ur' => ['مرحلہ', 'مراحل'], 'zh' => ['阶段', '阶段']],
                    'children' => ['building'],
                ],
                'building' => [
                    'icon' => 'fas fa-building', 'has_area' => true,
                    'names' => ['ar' => ['مبنى', 'مباني'], 'en' => ['Building', 'Buildings'], 'ur' => ['عمارت', 'عمارتیں'], 'zh' => ['建筑', '建筑']],
                    'children' => ['floor'],
                ],
                'floor' => [
                    'icon' => 'fas fa-bars-staggered', 'has_area' => true,
                    'names' => ['ar' => ['طابق', 'طوابق'], 'en' => ['Floor', 'Floors'], 'ur' => ['منزل', 'منزلیں'], 'zh' => ['楼层', '楼层']],
                    'children' => ['item'],
                ],
                'item' => [
                    'icon' => 'fas fa-list-check',
                    'names' => ['ar' => ['بند', 'بنود'], 'en' => ['Item', 'Items'], 'ur' => ['آئٹم', 'آئٹمز'], 'zh' => ['分项', '分项']],
                    'children' => [],
                ],
            ],
        ],
    ],

    // A company that develops and builds its own projects: the developer's sellable units and the contractor's work items
    'hybrid_links' => [
        'label' => ['ar' => 'مطور ومقاول', 'en' => 'Developer and contractor', 'ur' => 'ڈویلپر اور ٹھیکیدار', 'zh' => '开发商兼承包商'],
        'templates' => ['contractor', 'developer'],
    ],

    // Name given to a level created when existing data needs one between a project and its units and the company has none
    'generic_intermediate' => ['ar' => ['مجموعة', 'مجموعات'], 'en' => ['Group', 'Groups'], 'ur' => ['گروپ', 'گروپس'], 'zh' => ['分组', '分组']],
];
