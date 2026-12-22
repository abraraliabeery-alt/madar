<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <title>{{ __('أمر عمل') }} {{ $order->number }}</title>
    <style>
        @page { size: A4; }
        body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 12px; direction: rtl; color: #1f2937; margin: 0; }
        .meta { margin-bottom: 20px; }
        .meta p { margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { border: 1px solid #d1d5db; padding: 8px; text-align: right; }
        th { background-color: #f3f4f6; }
        .section-title { font-weight: bold; margin: 20px 0 8px; color: {{ $customization['colors']['primary'] ?? '#0d9488' }}; }
        .note { font-size: 11px; color: #6b7280; margin-top: 20px; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 10px; background: #f3f4f6; font-weight: bold; }
    </style>
</head>
<body>
    <div class="meta">
        <p><strong>{{ __('العنوان:') }}</strong> {{ $order->title }}</p>
        <p><strong>{{ __('الحالة:') }}</strong> <span class="badge">{{ $order->statusLabel() }}</span> — <strong>{{ __('الأولوية:') }}</strong> {{ __( \App\Models\WorkOrder::PRIORITIES[$order->priority] ?? $order->priority) }}</p>
        <p><strong>{{ __('العميل:') }}</strong> {{ $order->client_name ?: '—' }}</p>
        <p><strong>{{ __('المشروع:') }}</strong> {{ $order->projectTitle() ?? '—' }}</p>
        @if($order->sample)<p><strong>{{ __('العينة:') }}</strong> <bdi>{{ $order->sample->number }}</bdi> — {{ $order->sample->title }}</p>@endif
        <p><strong>{{ __('المسؤول عن التنفيذ:') }}</strong> {{ $order->assignee?->name ?? '—' }}</p>
        <p><strong>{{ __('تاريخ الاستحقاق:') }}</strong> <bdi>{{ $order->due_date?->format('Y-m-d') ?? '—' }}</bdi></p>
        <p><strong>{{ __('تاريخ الإنشاء:') }}</strong> <bdi>{{ $order->created_at->format('Y-m-d') }}</bdi></p>
    </div>

    @if($order->description)<p>{{ $order->description }}</p>@endif

    <div class="section-title">{{ __('بنود الإنتاج') }}</div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>{{ __('الوصف') }}</th>
                <th>{{ __('الوحدة') }}</th>
                <th>{{ __('الكمية المطلوبة') }}</th>
                <th>{{ __('المنتَج') }}</th>
                <th>{{ __('المسلَّم') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->unit ?: '—' }}</td>
                    <td><bdi>{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</bdi></td>
                    <td><bdi>{{ rtrim(rtrim(number_format((float) $item->produced_qty, 3, '.', ''), '0'), '.') }}</bdi></td>
                    <td><bdi>{{ rtrim(rtrim(number_format((float) $item->delivered_qty, 3, '.', ''), '0'), '.') }}</bdi></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($materials->count())
        <div class="section-title">{{ __('حركة المواد') }}</div>
        <table>
            <thead>
                <tr>
                    <th>{{ __('التاريخ') }}</th>
                    <th>{{ __('المادة') }}</th>
                    <th>{{ __('النوع') }}</th>
                    <th>{{ __('الكمية') }}</th>
                    <th>{{ __('المستودع') }}</th>
                    <th>{{ __('بواسطة') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($materials as $m)
                    <tr>
                        <td><bdi>{{ $m->created_at->format('Y-m-d') }}</bdi></td>
                        <td>{{ $m->description }}</td>
                        <td>{{ $m->type === 'in' ? __('إدخال للمخزن') : __('صرف من المخزن') }}</td>
                        <td><bdi>{{ rtrim(rtrim(number_format((float) $m->quantity, 3, '.', ''), '0'), '.') }} {{ $m->unit }}</bdi></td>
                        <td>{{ ($m->warehouse?->translations->firstWhere('locale', app()->getLocale()) ?? $m->warehouse?->translations->first())?->name ?? '—' }}</td>
                        <td>{{ $m->creator?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
