<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('تحديث مطلوب') }}</title><link href="{{ asset('theme.css') }}?v={{ @filemtime(public_path('theme.css')) }}" rel="stylesheet"></head>
<body style="font-family: Tahoma, Arial, sans-serif; margin:0">
<div style="max-width:520px; margin:12vh auto; background:var(--brand-bg); border:1px solid var(--brand-border); border-radius:12px; padding:32px; text-align:center">
    <p style="color:var(--brand-fg); line-height:1.8">{{ $message }}</p>
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" style="color:var(--brand-brown)">{{ __('رجوع') }}</a>
</div>
</body>
</html>
