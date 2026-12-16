{{ $headline }}

Hi {{ $customerName }},

{{ $messageText }}
@if($receiptNumber)

Receipt {{ $receiptNumber }} is attached as Receipt.pdf.
@endif

View your subscription at {{ $actionUrl }}

Questions about your payment? Contact {{ $supportEmail }}.
