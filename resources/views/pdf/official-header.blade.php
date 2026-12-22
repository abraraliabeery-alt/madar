@php
    $registrations = collect([
        $facility->commercial_register_number ? __('س.ت') . ': ' . $facility->commercial_register_number : null,
        $facility->tax_number ? __('ر.ض') . ': ' . $facility->tax_number : null,
    ])->filter()->implode('   ·   ');
@endphp
{{-- Chrome headerTemplate: inline styles only, height must fit the page top margin --}}
<div dir="rtl" style="width:100%; padding:0 12mm; font-family:'Segoe UI',Tahoma,Arial,sans-serif; -webkit-print-color-adjust:exact; box-sizing:border-box;">
    <div style="display:flex; align-items:center; padding:4mm 0 2.5mm; border-bottom:1.5px solid {{ $primary }};">
        <div style="flex:0 0 auto; margin-inline-end:5mm;">
            @if($logoDataUri)
                <img src="{{ $logoDataUri }}" alt="" style="display:block; height:15mm; max-width:34mm; object-fit:contain;">
            @else
                <div style="width:14mm; height:14mm; border-radius:2mm; background:{{ $primary }}; color:#ffffff; font-size:20px; font-weight:800; display:flex; align-items:center; justify-content:center;">{{ mb_substr($facility->name, 0, 1) }}</div>
            @endif
        </div>
        <div style="flex:1; min-width:0;">
            <div style="font-size:15px; font-weight:800; color:{{ $primary }}; line-height:1.3;">{{ $facility->name }}</div>
            @if($registrations !== '')
                <div style="font-size:9px; color:#6b7280; margin-top:0.8mm;" dir="ltr">{{ $registrations }}</div>
            @endif
        </div>
        @if($documentTitle)
            <div style="flex:0 0 auto; margin-inline-start:5mm; text-align:end; font-size:12px; font-weight:700; color:#374151;">{{ $documentTitle }}</div>
        @endif
    </div>
</div>
