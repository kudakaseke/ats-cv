<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;background:#f3f6fa;color:#172638;font-family:Arial,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f6fa;">
    <tr><td align="center" style="padding:24px 12px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;background:#fff;border:1px solid #e0e7ef;border-top:4px solid #287849;border-radius:12px;">
            <tr><td style="padding:28px 24px 30px;">
                <img src="{{ $message->embed(resource_path('images/billing-logo.jpg')) }}" width="145" alt="ATS CV Detector" style="display:block;width:145px;height:auto;margin:0 0 24px;">
                <h1 style="margin:0 0 20px;font-size:30px;line-height:1.18;letter-spacing:-.5px;color:#14263d;">{{ $headline }}</h1>
                <p style="margin:0 0 14px;font-size:16px;line-height:1.55;">Hi {{ $customerName }},</p>
                @foreach(explode("\n\n", $messageText) as $paragraph)
                    <p style="margin:0 0 14px;font-size:16px;line-height:1.55;">{{ $paragraph }}</p>
                @endforeach
                @if($receiptNumber)
                    <div style="margin:20px 0;padding:13px 15px;border:1px solid #dce5ef;border-radius:8px;background:#f7f9fc;">
                        <strong style="display:block;font-size:15px;">Receipt.pdf</strong>
                        <span style="font-size:13px;color:#506175;">Receipt {{ $receiptNumber }} is attached.</span>
                    </div>
                @endif
                <a href="{{ $actionUrl }}" style="display:inline-block;margin:8px 0 0;padding:13px 20px;border-radius:8px;background:#174778;color:#fff;font-size:15px;font-weight:bold;text-decoration:none;">View your subscription</a>
            </td></tr>
            <tr><td style="border-top:1px solid #e0e7ef;padding:18px 24px;color:#506175;font-size:13px;line-height:1.5;">
                Questions about your payment? Contact <a href="mailto:{{ $supportEmail }}" style="color:#174778;">{{ $supportEmail }}</a>.
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
