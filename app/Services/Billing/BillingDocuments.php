<?php

namespace App\Services\Billing;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BillingDocuments
{
    public const TITLES = [
        'invoices' => 'Invoices',
        'receipts' => 'Receipts',
        'credit-notes' => 'Credit notes',
    ];

    public static function payments(string $type): Builder
    {
        $payments = DB::table('billing_payments as payment')
            ->join('billing_receipts as receipt', 'receipt.billing_payment_id', '=', 'payment.id')
            ->where('payment.mode', 'live');

        return match ($type) {
            'receipts' => $payments,
            'invoices' => $payments->whereIn('payment.status', ['paid', 'reversed'])->whereNotNull('payment.verified_at')->whereNotNull('payment.paid_at'),
            'credit-notes' => $payments->where('payment.provider', 'paynow')->where('payment.status', 'reversed')
                ->whereRaw('lower(payment.provider_status) = ?', ['refunded'])->whereNotNull('payment.verified_at')->whereNotNull('payment.paid_at'),
        };
    }

    public static function number(string $type, int $paymentId, string $receiptNumber): string
    {
        return match ($type) {
            'invoices' => 'INV-'.$paymentId,
            'receipts' => $receiptNumber,
            'credit-notes' => 'CN-'.$paymentId,
        };
    }

    public static function recent(string $type): Builder
    {
        return self::payments($type)
            ->select('payment.id', 'payment.user_id', 'payment.reference', 'payment.currency', 'payment.amount_cents',
                'payment.status', 'payment.paid_at', 'payment.verified_at', 'receipt.number', 'receipt.details', 'receipt.created_at')
            ->orderByDesc($type === 'credit-notes' ? 'payment.verified_at' : 'receipt.created_at')
            ->orderByDesc('receipt.id');
    }
}
