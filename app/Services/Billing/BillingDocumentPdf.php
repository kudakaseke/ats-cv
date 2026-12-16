<?php

namespace App\Services\Billing;

use Dompdf\Dompdf;
use Dompdf\Options;

class BillingDocumentPdf
{
    public function render(string $template, array $data): string
    {
        $data['logo'] = 'data:image/jpeg;base64,'.base64_encode(file_get_contents(resource_path('images/billing-logo.jpg')));
        $pdf = new Dompdf(new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
            'isFontSubsettingEnabled' => true,
        ]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(view($template, $data)->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }
}
