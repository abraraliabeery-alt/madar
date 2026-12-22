{{-- Chrome footerTemplate: inline styles only; social icons are inline SVG (no external assets) --}}
@php
    $icon = fn (string $path) => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="9" height="9" fill="' . $primary . '" style="display:inline-block; vertical-align:middle;"><path d="' . $path . '"/></svg>';
    $icons = [
        'facebook' => 'M22 12a10 10 0 1 0-11.6 9.9v-7H7.9V12h2.5V9.8c0-2.5 1.5-3.9 3.8-3.9 1.1 0 2.2.2 2.2.2v2.4h-1.2c-1.2 0-1.6.8-1.6 1.6V12h2.7l-.4 2.9h-2.3v7A10 10 0 0 0 22 12z',
        'twitter' => 'M18.9 2H22l-6.8 7.8L23.2 22h-6.3l-4.9-6.4L6.4 22H3.3l7.3-8.3L1.2 2h6.4l4.4 5.9L18.9 2zm-1.1 18h1.7L6.7 3.8H4.9L17.8 20z',
        'instagram' => 'M12 2.2c3.2 0 3.6 0 4.9.1 3.3.1 4.8 1.7 4.9 4.9.1 1.3.1 1.6.1 4.8s0 3.6-.1 4.8c-.1 3.2-1.7 4.8-4.9 4.9-1.3.1-1.6.1-4.9.1s-3.6 0-4.9-.1c-3.3-.1-4.8-1.7-4.9-4.9C2.2 15.6 2.2 15.2 2.2 12s0-3.6.1-4.8C2.4 4 4 2.4 7.2 2.3 8.4 2.2 8.8 2.2 12 2.2zm0 3.6a6.2 6.2 0 1 0 0 12.4 6.2 6.2 0 0 0 0-12.4zm0 10.2a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.4-10.4a1.4 1.4 0 1 0 0 2.9 1.4 1.4 0 0 0 0-2.9z',
        'linkedin' => 'M20.4 20.5h-3.6v-5.6c0-1.3 0-3-1.9-3s-2.1 1.4-2.1 2.9v5.7H9.2V9h3.4v1.6h.1c.5-.9 1.7-1.9 3.4-1.9 3.7 0 4.4 2.4 4.4 5.6v6.2zM5.3 7.4a2.1 2.1 0 1 1 0-4.2 2.1 2.1 0 0 1 0 4.2zM7.1 20.5H3.5V9h3.6v11.5z',
    ];
@endphp
<div dir="rtl" style="width:100%; padding:0 12mm; font-family:'Segoe UI',Tahoma,Arial,sans-serif; -webkit-print-color-adjust:exact; box-sizing:border-box; font-size:9px; color:#4b5563;">
    <div style="border-top:1px solid {{ $primary }}; padding-top:1.8mm; display:flex; align-items:center; gap:5mm;">
        <div style="flex:1; min-width:0; white-space:nowrap; overflow:hidden;">
            @if($facility->address)<span>{{ $facility->address }}</span>@endif
            @if($facility->phone)<span style="margin-inline-start:4mm;"><bdi dir="ltr">{{ $facility->phone }}</bdi></span>@endif
            @if($facility->email)<span style="margin-inline-start:4mm;"><bdi dir="ltr">{{ $facility->email }}</bdi></span>@endif
        </div>
        @if($facility->website || count($social))
            <div style="flex:0 0 auto; display:flex; align-items:center; gap:2.5mm; direction:ltr;">
                @if($facility->website)<span dir="ltr" style="color:{{ $primary }}; font-weight:600;">{{ parse_url($facility->website, PHP_URL_HOST) ?: $facility->website }}</span>@endif
                @foreach($social as $network => $url)
                    <span title="{{ $url }}" style="display:inline-block;">{!! $icon($icons[$network] ?? '') !!}</span>
                @endforeach
            </div>
        @endif
        <div style="flex:0 0 auto; white-space:nowrap; color:#9ca3af;">{{ __('صفحة') }} <span class="pageNumber"></span> {{ __('من') }} <span class="totalPages"></span></div>
    </div>
</div>
