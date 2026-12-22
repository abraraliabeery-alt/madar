<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('تحديث مطلوب') }}</title></head>
<body style="font-family: Tahoma, Arial, sans-serif; background:#f8fafc; margin:0">
<div style="max-width:520px; margin:12vh auto; background:#fff; border:1px solid #fcd34d; border-radius:12px; padding:32px; text-align:center">
    <p style="color:#1f2937; line-height:1.8">{{ $message }}</p>
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" style="color:#0f766e">{{ __('رجوع') }}</a>
</div>
</body>
</html>
