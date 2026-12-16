<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingDocumentPdf;
use App\Services\Billing\BillingDocuments;
use Illuminate\Http\Response;
use Illuminate\View\View;

class BillingDocumentsController extends Controller
{
    public function index(string $type): View
    {
        $title = BillingDocuments::TITLES[$type];
        $documents = BillingDocuments::recent($type)->paginate(25);

        return view('admin.billing-documents', compact('title', 'type', 'documents'));
    }

    public function download(string $type, int $payment, BillingDocumentPdf $pdf): Response
    {
        $document = BillingDocuments::recent($type)->where('payment.id', $payment)->first();
        abort_if($document === null, 404);

        $details = json_decode($document->details, true, flags: JSON_THROW_ON_ERROR);
        $number = BillingDocuments::number($type, $document->id, $document->number);
        $template = $type === 'receipts' ? 'workspace.receipt' : 'admin.billing-document-pdf';
        $content = $pdf->render($template, [
            'type' => $type,
            'number' => $number,
            'details' => $details,
            'receipt' => $document,
            'payment' => $document,
        ]);

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$number.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
