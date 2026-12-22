<?php

namespace App\Services;

use App\Models\Invoice;

/**
 * ZATCA e-invoicing — Phase 1 (generation): every tax invoice must carry a QR
 * code with the five TLV tags (seller, VAT number, timestamp, total, VAT).
 * Phase 2 (integration/clearance) will extend this with XML signing and the
 * reporting APIs; the zatca_uuid/zatca_status columns are already in place.
 */
class ZatcaService
{
    /** Build the base64 TLV payload ZATCA requires inside the invoice QR. */
    public static function tlvQr(string $sellerName, string $vatNumber, string $timestampIso, string $total, string $vat): string
    {
        $buffer = '';
        foreach ([1 => $sellerName, 2 => $vatNumber, 3 => $timestampIso, 4 => $total, 5 => $vat] as $tag => $value) {
            $bytes = mb_convert_encoding((string) $value, 'UTF-8');
            $buffer .= chr($tag) . chr(strlen($bytes)) . $bytes;
        }

        return base64_encode($buffer);
    }

    /** Render a payload as an SVG QR image (vector — scales cleanly when printed). */
    public static function qrSvg(string $payload): string
    {
        $qrCode = new \Endroid\QrCode\QrCode($payload);
        $result = (new \Endroid\QrCode\Writer\SvgWriter())->write($qrCode);

        return $result->getString();
    }

    /** Generate (and persist once) the QR payload for an issued invoice. */
    public static function ensureQr(Invoice $invoice): ?string
    {
        if ($invoice->zatca_qr) {
            return $invoice->zatca_qr;
        }
        if (in_array($invoice->status, ['draft', 'cancelled'], true)) {
            return null;
        }

        $facility = $invoice->facility;
        $qr = self::tlvQr(
            (string) ($facility->name ?? ''),
            (string) ($facility->tax_number ?? ''),
            ($invoice->created_at ?? now())->toIso8601String(),
            number_format((float) ($invoice->net_amount ?: $invoice->amount), 2, '.', ''),
            number_format((float) $invoice->tax_amount, 2, '.', '')
        );

        $invoice->forceFill(['zatca_qr' => $qr, 'zatca_status' => 'phase1'])->saveQuietly();

        return $qr;
    }
}
