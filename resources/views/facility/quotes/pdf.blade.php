<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <title>{{ __('عرض سعر') }} {{ $quote->quote_number }}</title>
    <style>
        @page { size: A4; }
        body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 12px; direction: rtl; color: #1f2937; margin: 0; }
        .meta { margin-bottom: 20px; }
        .meta p { margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { border: 1px solid #d1d5db; padding: 8px; text-align: right; }
        th { background-color: #f3f4f6; }
        .text-left { text-align: left; }
        .totals { margin-top: 10px; width: 40%; margin-left: 0; margin-right: auto; }
        .totals td { border: none; padding: 4px; }
        .total { font-size: 14px; font-weight: bold; color: {{ $customization['colors']['primary'] ?? '#0d9488' }}; }
        .section-title { font-weight: bold; margin: 20px 0 8px; color: {{ $customization['colors']['primary'] ?? '#0d9488' }}; }
        .note { font-size: 11px; color: #6b7280; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="meta">
        <p><strong>{{ __('عنوان العرض:') }}</strong> {{ $quote->title }}</p>
        <p><strong>{{ __('العميل:') }}</strong> {{ $quote->client_name ?: '—' }}</p>
        @if($quote->client_email)<p><strong>{{ __('البريد:') }}</strong> <bdi>{{ $quote->client_email }}</bdi></p>@endif
        @if($quote->client_phone)<p><strong>{{ __('الجوال:') }}</strong> <bdi>{{ $quote->client_phone }}</bdi></p>@endif
        <p><strong>{{ __('التاريخ:') }}</strong> <bdi>{{ $quote->created_at->format('Y-m-d') }}</bdi></p>
    </div>

    <div class="section-title">{{ __('بنود السعر') }}</div>
    <table>
        <thead>
            <tr>
                <th>{{ __('البند') }}</th>
                <th>{{ __('الوصف') }}</th>
                <th>{{ __('الكمية') }}</th>
                <th>{{ __('الوحدة') }}</th>
                <th>{{ __('سعر الوحدة') }}</th>
                <th>{{ __('الإجمالي') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($quote->items as $item)
                <tr>
                    <td>{{ $item->name }}</td>
                    <td>{{ $item->description ?: '—' }}</td>
                    <td>{{ number_format($item->quantity, 2) }}</td>
                    <td>{{ $item->unit ?: '—' }}</td>
                    <td>{{ number_format($item->unit_price, 2) }} {{ __('ر.س') }}</td>
                    <td>{{ number_format($item->line_total, 2) }} {{ __('ر.س') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals text-left">
        <tr>
            <td>{{ __('المجموع الفرعي') }}</td>
            <td>{{ number_format($quote->subtotal, 2) }} {{ __('ر.س') }}</td>
        </tr>
        <tr>
            <td>{{ __('الخصومات') }}</td>
            <td>{{ number_format($quote->discounts_total, 2) }} {{ __('ر.س') }}</td>
        </tr>
        <tr>
            <td>{{ __('الضريبة') }} <span dir="ltr">({{ number_format(($quote->tax_rate ?? 0) * 100, 2) }}%)</span></td>
            <td>{{ number_format($quote->tax_amount, 2) }} {{ __('ر.س') }}</td>
        </tr>
        <tr class="total">
            <td>{{ __('الإجمالي شامل الضريبة') }}</td>
            <td>{{ number_format($quote->total_with_tax, 2) }} {{ __('ر.س') }}</td>
        </tr>
    </table>

    @if($quote->terms->count())
        <div class="section-title">{{ __('الشروط والأحكام') }}</div>
        <table>
            <thead>
                <tr>
                    <th>{{ __('البند') }}</th>
                    <th>{{ __('الشرط') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($quote->terms as $term)
                    <tr>
                        <td>{{ $term->title ?: '—' }}</td>
                        <td>{{ $term->content }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($quote->discounts->count())
        <div class="section-title">{{ __('الخصومات') }}</div>
        <table>
            <thead>
                <tr>
                    <th>{{ __('الخصم') }}</th>
                    <th>{{ __('القيمة') }}</th>
                    <th>{{ __('شرط الاستحقاق') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($quote->discounts as $discount)
                    <tr>
                        <td>{{ $discount->name }}</td>
                        <td>
                            {{ number_format($discount->method === \App\Enums\DiscountMethod::Percentage ? $discount->value : $discount->calculateAmount($quote->subtotal), 2) }}
                            {{ $discount->method === \App\Enums\DiscountMethod::Percentage ? '%' : __('ر.س') }}
                        </td>
                        <td>{{ $discount->condition ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($quote->notes)
        <div class="note">
            <strong>{{ __('ملاحظات:') }}</strong> {{ $quote->notes }}
        </div>
    @endif
</body>
</html>
