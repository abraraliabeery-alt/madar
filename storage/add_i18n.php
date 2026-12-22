<?php
// temporary helper: adds delivery-notes and installation-orders strings to en/ur/zh without losing any existing key
chdir(__DIR__ . '/..');
$new = [
    'تم إنشاء إذن التسليم' => ['Delivery note created', 'ڈیلیوری نوٹ بنا دیا گیا', '交货单已创建'],
    'تم إنشاء أمر التركيب' => ['Installation order created', 'تنصیب آرڈر بنا دیا گیا', '安装单已创建'],
    'لا يمكن تعديل أمر التركيب في حالته الحالية' => ['The installation order cannot be edited in its current status', 'تنصیب آرڈر اپنی موجودہ حالت میں قابل ترمیم نہیں', '安装单当前状态下无法编辑'],
    'تم حفظ أمر التركيب' => ['Installation order saved', 'تنصیب آرڈر محفوظ ہو گیا', '安装单已保存'],
    'بند التسليم غير موجود' => ['Delivery item not found', 'ڈیلیوری آئٹم موجود نہیں', '未找到交货项目'],
    'الكمية أكبر من الجاهز للتسليم في هذا البند' => ['The quantity exceeds what is ready for delivery on this item', 'مقدار اس آئٹم کے لیے قابل ڈیلیوری مقدار سے زیادہ ہے', '数量超过该项目的可交付数量'],
    'لا يمكن تنفيذ هذا الإجراء وإذن التسليم في حالته الحالية' => ['This action cannot be done while the delivery note is in its current status', 'ڈیلیوری نوٹ کی موجودہ حالت میں یہ کارروائی نہیں ہو سکتی', '交货单当前状态下无法执行此操作'],
    'أضف بنداً واحداً على الأقل قبل الإرسال' => ['Add at least one item before dispatching', 'بھیجنے سے پہلے کم از کم ایک آئٹم شامل کریں', '发送前请至少添加一个项目'],
    'اسم المستلم مطلوب' => ['Receiver name is required', 'وصول کنندہ کا نام لازم ہے', '必须填写收货人姓名'],
    'لا يمكن تنفيذ هذا الإجراء وأمر التركيب في حالته الحالية' => ['This action cannot be done while the installation order is in its current status', 'تنصیب آرڈر کی موجودہ حالت میں یہ کارروائی نہیں ہو سکتی', '安装单当前状态下无法执行此操作'],
    'حدد تاريخ التركيب أولاً' => ['Set the installation date first', 'پہلے تنصیب کی تاریخ منتخب کریں', '请先设置安装日期'],
    'إذن تسليم جديد' => ['New delivery note', 'نیا ڈیلیوری نوٹ', '新建交货单'],
    'أمر العمل (اختياري)' => ['Work order (optional)', 'ورک آرڈر (اختیاری)', '工单（可选）'],
    'اسم السائق' => ['Driver name', 'ڈرائیور کا نام', '司机姓名'],
    'رقم المركبة' => ['Vehicle number', 'گاڑی کا نمبر', '车牌号'],
    'البنود المسلَّمة' => ['Delivered items', 'ڈیلیور کیے گئے آئٹمز', '交付项目'],
    'إذونات التسليم' => ['Delivery notes', 'ڈیلیوری نوٹس', '交货单'],
    'إيصالات خروج المنتجات من المصنع إلى العميل' => ['Notes for products leaving the factory to the client', 'فیکٹری سے کلائنٹ کو بھیجے گئے سامان کی رسیدیں', '产品从工厂发给客户的凭据'],
    '+ إذن تسليم' => ['+ Delivery note', '+ ڈیلیوری نوٹ', '+ 交货单'],
    'رقم الإذن أو العميل' => ['Note number or client', 'نوٹ نمبر یا کلائنٹ', '单号或客户'],
    'السائق' => ['Driver', 'ڈرائیور', '司机'],
    'لا توجد إذونات تسليم بعد' => ['No delivery notes yet', 'ابھی تک کوئی ڈیلیوری نوٹ نہیں', '暂无交货单'],
    'السائق والمركبة' => ['Driver and vehicle', 'ڈرائیور اور گاڑی', '司机与车辆'],
    'استلمها' => ['Received by', 'وصول کنندہ', '收货人'],
    'اسم المستلم' => ['Receiver name', 'وصول کنندہ کا نام', '收货人姓名'],
    'ملاحظة أو سبب' => ['Note or reason', 'نوٹ یا وجہ', '备注或原因'],
    'تعديل أمر التركيب' => ['Edit installation order', 'تنصیب آرڈر میں ترمیم', '编辑安装单'],
    'أمر تركيب جديد' => ['New installation order', 'نیا تنصیب آرڈر', '新建安装单'],
    'عنوان الموقع' => ['Site address', 'سائٹ کا پتہ', '现场地址'],
    'تاريخ التركيب' => ['Installation date', 'تنصیب کی تاریخ', '安装日期'],
    'الفني المسؤول' => ['Assigned technician', 'ذمہ دار ٹیکنیشن', '负责技师'],
    'أوامر التركيب' => ['Installation orders', 'تنصیب آرڈرز', '安装单'],
    'تركيب المنتجات عند العميل: جدولة، تنفيذ، استلام' => ['Installing products at the client: scheduling, execution, handover', 'کلائنٹ کے مقام پر مصنوعات کی تنصیب: جدول، عمل، وصولی', '在客户现场安装产品：排期、执行、验收'],
    '+ أمر تركيب' => ['+ Installation order', '+ تنصیب آرڈر', '+ 安装单'],
    'الفني' => ['Technician', 'ٹیکنیشن', '技师'],
    'لا توجد أوامر تركيب بعد' => ['No installation orders yet', 'ابھی تک کوئی تنصیب آرڈر نہیں', '暂无安装单'],
    'ملاحظة أو سبب (إلزامي عند الإلغاء)' => ['Note or reason (required when cancelling)', 'نوٹ یا وجہ (منسوخی پر لازمی)', '备注或原因（取消时必填）'],
    'في الطريق' => ['On the way', 'راستے میں', '配送中'],
    'تم التسليم' => ['Delivered', 'ڈیلیور ہو گیا', '已交付'],
    'مجدول' => ['Scheduled', 'شیڈول شدہ', '已排期'],
    'التركيب جارٍ' => ['Installation in progress', 'تنصیب جاری ہے', '安装中'],
    'اكتمل التركيب' => ['Installation complete', 'تنصیب مکمل ہو گئی', '安装完成'],
    'استلمه العميل' => ['Accepted by client', 'کلائنٹ نے وصول کیا', '客户已验收'],
    'إرسال للتوصيل' => ['Dispatch', 'بھیجیں', '发运'],
    'تأكيد التسليم للعميل' => ['Confirm delivery to client', 'کلائنٹ کو ڈیلیوری کی تصدیق کریں', '确认交付客户'],
    'إلغاء إذن التسليم' => ['Cancel delivery note', 'ڈیلیوری نوٹ منسوخ کریں', '取消交货单'],
    'جدولة التركيب' => ['Schedule installation', 'تنصیب شیڈول کریں', '排期安装'],
    'بدء التركيب' => ['Start installation', 'تنصیب شروع کریں', '开始安装'],
    'انتهاء التركيب' => ['Finish installation', 'تنصیب مکمل کریں', '完成安装'],
    'استلام العميل' => ['Client acceptance', 'کلائنٹ کی وصولی', '客户验收'],
    'إلغاء أمر التركيب' => ['Cancel installation order', 'تنصیب آرڈر منسوخ کریں', '取消安装单'],
    'استلام العميل بعد التركيب' => ['Client acceptance after installation', 'تنصیب کے بعد کلائنٹ کی وصولی', '安装后客户验收'],
    'تكلفة الوحدة' => ['Unit cost', 'فی یونٹ لاگت', '单位成本'],
    'اختياري' => ['Optional', 'اختیاری', '可选'],
    'فاتورة العينة' => ['Sample invoice', 'نمونے کا انوائس', '样品发票'],
    'تكلفة المواد' => ['Materials cost', 'مواد کی لاگت', '材料成本'],
];

foreach (['en' => 0, 'ur' => 1, 'zh' => 2] as $locale => $i) {
    $path = "resources/lang/$locale.json";
    $before = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $after = $before;
    $added = 0;
    foreach ($new as $key => $values) {
        if (!array_key_exists($key, $after)) {
            $after[$key] = $values[$i];
            $added++;
        }
    }
    foreach ($before as $k => $v) {
        if (($after[$k] ?? null) !== $v) {
            fwrite(STDERR, "ABORT $locale: changed/lost key $k\n");
            exit(1);
        }
    }
    file_put_contents($path, json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    echo "$locale: +$added\n";
}
