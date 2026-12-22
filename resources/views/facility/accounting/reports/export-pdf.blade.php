<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="utf-8">
    <title>{{ $header['company'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; direction: rtl; color: #1f2937; }
        .head { border-bottom: 2px solid #0d9488; padding-bottom: 8px; margin-bottom: 12px; }
        .company { font-size: 16px; font-weight: bold; }
        .muted { color: #6b7280; }
        h2 { font-size: 14px; margin: 18px 0 6px; color: #0d9488; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #e5e7eb; padding: 4px 6px; text-align: right; }
        th { background: #f3f4f6; }
        td.num { text-align: left; direction: ltr; }
        tr.total td { font-weight: bold; background: #f9fafb; }
        .page-break { page-break-after: always; }
    </style>
</head>
<body>
    <div class="head">
        <div class="company">{{ $header['company'] }}</div>
        @if(!empty($header['tax_number']))<div class="muted">{{ __('الرقم الضريبي') }}: {{ $header['tax_number'] }}</div>@endif
        <div class="muted">{{ $header['period'] }}</div>
    </div>
    @foreach($tables as $t)
        <h2>{{ $t['title'] }}</h2>
        <table>
            <thead><tr>@foreach($t['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach($t['rows'] as $r)
                <tr class="{{ in_array($loop->index, $t['totals'] ?? [], true) ? 'total' : '' }}">
                    @foreach($r as $i => $v)
                        <td class="{{ is_numeric($v) && $i > 0 ? 'num' : '' }}">{{ is_numeric($v) && $i > 0 ? number_format((float) $v, 2) : $v }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        @if(!$loop->last)<div class="page-break"></div>@endif
    @endforeach
</body>
</html>
