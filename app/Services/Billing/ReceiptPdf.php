<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use stdClass;

class ReceiptPdf
{
    public function __construct(private BillingDocumentPdf $pdf) {}

    public function render(stdClass $receipt, BillingPayment $payment): string
    {
        $details = json_decode($receipt->details, true, flags: JSON_THROW_ON_ERROR);

        return $this->pdf->render('workspace.receipt', compact('receipt', 'details', 'payment'));
    }
}
