<?php

namespace App\Services;

use App\Models\Quote;
use App\Support\ChromePdf;
use Illuminate\Http\Response;

class QuotePdfService
{
    public function download(Quote $quote): Response
    {
        $quote->load(['items', 'terms', 'discounts', 'facility']);

        $html = view('facility.quotes.pdf', [
            'quote' => $quote,
            'facility' => $quote->facility,
            'setting' => $quote->facility->setting,
            'customization' => $quote->facility->customization,
        ])->render();

        $letterhead = \App\Support\FacilityLetterhead::for($quote->facility);

        $binary = ChromePdf::fromHtml($html)
            ->windowSize(1280, 960)
            ->setOption('displayHeaderFooter', true)
            ->setOption('headerTemplate', $letterhead->headerHtml(__('عرض سعر') . ' — ' . $quote->quote_number))
            ->setOption('footerTemplate', $letterhead->footerHtml())
            ->format('A4')
            ->showBackground()
            ->margins(30, 12, 18, 12)
            ->pdf();

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="quote-'.$quote->quote_number.'.pdf"',
        ]);
    }
}
