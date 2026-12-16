<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><title>Receipt {{ $receipt->number }}</title>
    <style>
        @page { margin:34pt 36pt 38pt; }
        body { margin:0; color:#172638; font:9pt DejaVu Sans, sans-serif; }
        table { width:100%; border-collapse:collapse; }
        td, th { vertical-align:top; text-align:left; }
        h1 { margin:4pt 0 10pt; font-size:26pt; }
        h2 { margin:24pt 0 10pt; font-size:15pt; }
        p { margin:0 0 5pt; }
        .header { border-top:4pt solid #174778; }
        .header td { padding-top:13pt; }
        .align-right { text-align:right; }
        .muted { color:#506175; }
        .parties { margin-top:22pt; table-layout:fixed; }
        .parties td { width:50%; padding-right:14pt; overflow-wrap:break-word; }
        .paid { margin:25pt 0 13pt; font-size:17pt; font-weight:bold; }
        .lines { table-layout:fixed; }
        .lines th { padding:7pt 4pt; border-bottom:1pt solid #9aaabd; font-size:8pt; color:#506175; }
        .lines td { padding:9pt 4pt; border-bottom:1pt solid #e2e8ef; overflow-wrap:break-word; }
        .total { width:50%; margin:9pt 0 0 auto; }
        .total td { padding:7pt 4pt; }
        .total .amount-paid td { border-top:1pt solid #9aaabd; font-weight:bold; }
        .footer { position:fixed; bottom:0; width:100%; border-top:1pt solid #e2e8ef; padding-top:8pt; color:#506175; font-size:8pt; }
    </style>
</head>
<body>
@php
    $paidDate = \Carbon\CarbonImmutable::parse($details['paid_at'])->setTimezone(config('app.timezone'))->format('F j, Y');
    $amount = $details['currency'].' '.number_format($details['amount_cents'] / 100, 2);
@endphp
<table class="header">
    <tr>
        <td>
            <h1>Receipt</h1>
            <p><strong>Receipt number</strong> {{ $receipt->number }}</p>
            <p><strong>Date paid</strong> {{ $paidDate }}</p>
        </td>
        <td class="align-right"><img src="{{ $logo }}" width="155" alt="ATS CV Detector"></td>
    </tr>
</table>

<table class="parties">
    <tr>
        <td>
            <p><strong>{{ $details['business'] }}</strong></p>
            @if(filled($details['address'] ?? null))<p>{{ $details['address'] }}</p>@endif
            <p>{{ config('billing.support_email') }}</p>
        </td>
        <td>
            <p><strong>Bill to</strong></p>
            <p>{{ $details['customer'] }}</p>
            <p>{{ $details['email'] }}</p>
        </td>
    </tr>
</table>

<p class="paid">{{ $amount }} paid on {{ $paidDate }}</p>
<table class="lines">
    <thead><tr><th style="width:54%">Description</th><th>Qty</th><th class="align-right">Unit price</th><th class="align-right">Amount</th></tr></thead>
    <tbody><tr>
        <td>
            <strong>{{ $details['plan'] }}</strong><br>
            <span class="muted">{{ number_format($details['credits'] ?? 0) }} AI credits</span>
            @if(!empty($details['starts_at']) && !empty($details['ends_at']))
                <br><span class="muted">{{ \Carbon\CarbonImmutable::parse($details['starts_at'])->format('j M Y') }} to {{ \Carbon\CarbonImmutable::parse($details['ends_at'])->format('j M Y') }}</span>
            @endif
        </td>
        <td>1</td><td class="align-right">{{ $amount }}</td><td class="align-right">{{ $amount }}</td>
    </tr></tbody>
</table>
<table class="total"><tr><td>Subtotal</td><td class="align-right">{{ $amount }}</td></tr><tr class="amount-paid"><td>Amount paid</td><td class="align-right">{{ $amount }}</td></tr></table>

<h2>Payment history</h2>
<table class="lines">
    <thead><tr><th style="width:37%">Payment method</th><th>Date</th><th class="align-right">Amount paid</th><th class="align-right">Receipt number</th></tr></thead>
    <tbody><tr>
        <td>Paynow
            @if(!empty($details['paynow_reference']))
                <br><span class="muted">{{ $details['paynow_reference'] }}</span>
            @endif
        </td>
        <td>{{ $paidDate }}</td><td class="align-right">{{ $amount }}</td><td class="align-right">{{ $receipt->number }}</td>
    </tr></tbody>
</table>
<p class="muted" style="margin-top:12pt;">Transaction reference {{ $details['reference'] }}</p>
@if($payment->status !== 'paid')<p class="muted">Current payment status {{ ucfirst($payment->status) }}</p>@endif
<div class="footer">This receipt is not a tax invoice.</div>
</body>
</html>
