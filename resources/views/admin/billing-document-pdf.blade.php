@php
    $creditNote = $type === 'credit-notes';
    $title = $creditNote ? 'Credit note' : 'Invoice';
    $amount = $details['currency'].' '.number_format($details['amount_cents'] / 100, 2);
    $paidDate = \Carbon\CarbonImmutable::parse($details['paid_at'])->setTimezone(config('app.timezone'))->format('j M Y');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $number }}</title>
    <style>
        @page { margin:36pt; }
        body { color:#172638; font:10pt DejaVu Sans, sans-serif; }
        h1 { margin:0 0 9pt; font-size:26pt; }
        p { margin:0 0 5pt; }
        table { width:100%; border-collapse:collapse; }
        td, th { padding:8pt 4pt; text-align:left; vertical-align:top; }
        .header { border-top:4pt solid #174778; }
        .header td { padding-top:14pt; }
        .details { margin:18pt 0; table-layout:fixed; }
        .details td { width:50%; overflow-wrap:break-word; }
        .amount { text-align:right; }
        .items th, .items td { border-bottom:1pt solid #d9e2eb; }
        .references { margin-top:18pt; color:#506175; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td><h1>{{ $title }}</h1><p>{{ $number }}</p></td>
            <td class="amount"><img src="{{ $logo }}" width="155" alt="ATS CV Detector"></td>
        </tr>
    </table>
    <table class="details">
        <tr>
            <td>
                <p><strong>{{ $details['business'] }}</strong></p>
                @if(filled($details['address'] ?? null))<p>{{ $details['address'] }}</p>@endif
                <p>{{ config('billing.support_email') }}</p>
            </td>
            <td>
                <p><strong>{{ $creditNote ? 'Credit to' : 'Bill to' }}</strong></p>
                <p>{{ $details['customer'] }}</p>
                <p>{{ $details['email'] }}</p>
            </td>
        </tr>
    </table>
    <p><strong>Payment date</strong> {{ $paidDate }}</p>
    @if($creditNote)
        <p><strong>Original invoice</strong> {{ \App\Services\Billing\BillingDocuments::number('invoices', $payment->id, $receipt->number) }}</p>
        <p><strong>Refund last verified</strong> {{ \Carbon\CarbonImmutable::parse($payment->verified_at)->setTimezone(config('app.timezone'))->format('j M Y') }}</p>
    @else
        <p><strong>Payment status</strong> {{ ucfirst($payment->status) }}</p>
    @endif
    <table class="items">
        <thead><tr><th>Description</th><th>Qty</th><th class="amount">{{ $creditNote ? 'Amount credited' : 'Invoice total' }}</th></tr></thead>
        <tbody>
            <tr><td>{{ $details['plan'] }}</td><td>1</td><td class="amount">{{ $amount }}</td></tr>
        </tbody>
    </table>
    <div class="references">
        <p>Receipt {{ $receipt->number }}</p>
        <p>Transaction reference {{ $payment->reference }}</p>
        @if(filled($details['paynow_reference'] ?? null))<p>Paynow reference {{ $details['paynow_reference'] }}</p>@endif
    </div>
</body>
</html>
