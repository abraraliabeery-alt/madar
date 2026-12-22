<?php

namespace App\Services;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Redactor;
use App\Models\Integration\IntegrationConnection;
use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * فوترة إلكترونية — ترسل الفاتورة لمزود معتمد لزاتكا (Fatora.io أو أي مزود بنفس الواجهة)
 * المزود يوقعها ويعيد UUID + QR — نحفظها على الفاتورة
 */
class EInvoiceService
{
    /**
     * Credentials to use for a company: its own enabled Fatora connection (Integrations hub)
     * when it has one, otherwise the platform account from config/.env.
     *
     * @return array{base_url: string, api_key: ?string, connection: ?IntegrationConnection}
     */
    public function credentialsFor(?int $facilityId): array
    {
        if ($facilityId && \App\Support\SchemaGuard::has('integration_connections')) {
            $connection = IntegrationConnection::where('facility_id', $facilityId)
                ->where('provider', 'fatora_einvoice')->where('enabled', true)->first();
            $key = $connection?->credentials['api_key'] ?? null;
            if (filled($key)) {
                return [
                    'base_url' => rtrim((string) ($connection->credentials['base_url'] ?? '') ?: (string) config('services.fatora.base_url'), '/'),
                    'api_key' => (string) $key,
                    'connection' => $connection,
                ];
            }
        }

        return ['base_url' => rtrim((string) config('services.fatora.base_url'), '/'), 'api_key' => config('services.fatora.api_key'), 'connection' => null];
    }

    public function isConfigured(?int $facilityId = null): bool
    {
        return !empty($this->credentialsFor($facilityId)['api_key']);
    }

    /**
     * يرسل الفاتورة للمزود ويخزن نتيجة التوثيق على الفاتورة
     */
    public function submit(Invoice $invoice): bool
    {
        $creds = $this->credentialsFor($invoice->facility_id ? (int) $invoice->facility_id : null);
        if (empty($creds['api_key']) || $invoice->zatca_uuid) {
            return false;
        }
        $started = microtime(true);

        try {
            $response = Http::withToken((string) $creds['api_key'])
                ->post($creds['base_url'] . '/invoices', [
                    'reference' => $invoice->invoice_number ?? (string) $invoice->id,
                    'issue_date' => optional($invoice->created_at)->toDateString(),
                    'due_date' => optional($invoice->due_date)->toDateString(),
                    'total' => (float) $invoice->amount,
                    'tax' => (float) ($invoice->tax_amount ?? 0),
                    'currency' => 'SAR',
                    // standard = B2B tax invoice (clearance), simplified = B2C (reporting)
                    'invoice_kind' => $invoice->invoice_kind ?? 'simplified',
                    'customer' => [
                        'name' => $invoice->buyer_name
                            ?? $invoice->contract?->tenant?->getTranslatedName()
                            ?? $invoice->contract?->user?->name ?? 'عميل',
                        'phone' => $invoice->contract?->tenant?->phone,
                        'vat_number' => $invoice->buyer_vat_number,
                        'cr_number' => $invoice->buyer_cr_number,
                        'address' => $invoice->buyer_address,
                    ],
                    'items' => [[
                        'name' => 'فاتورة ' . ($invoice->invoice_type ?? 'rent') . ' — عقد ' . ($invoice->contract?->contract_number ?? ''),
                        'quantity' => 1,
                        'price' => (float) $invoice->amount,
                    ]],
                ]);

            $this->logToConnection($creds, $response->successful(), $response->successful() ? null : 'HTTP ' . $response->status(), $invoice, $response->body(), $started);
            if (!$response->successful()) {
                Log::warning('E-invoice submit failed', ['invoice' => $invoice->id, 'body' => Redactor::string(mb_substr($response->body(), 0, 2000), [(string) $creds['api_key']])]);
                return false;
            }

            $invoice->update([
                'zatca_uuid' => $response->json('uuid') ?? $response->json('id'),
                'zatca_qr' => $response->json('qr_code') ?? $response->json('qr'),
                'zatca_status' => 'submitted',
            ]);

            return true;
        } catch (\Throwable $e) {
            $this->logToConnection($creds, false, $e->getMessage(), $invoice, null, $started);
            Log::warning('E-invoice submit error: ' . Redactor::string($e->getMessage(), [(string) $creds['api_key']]));
            return false;
        }
    }

    /** Company connections get an entry in their integration log (secrets redacted). */
    private function logToConnection(array $creds, bool $ok, ?string $error, Invoice $invoice, ?string $body, float $started): void
    {
        $connection = $creds['connection'] ?? null;
        if (!$connection) {
            return;
        }
        try {
            $provider = $connection->providerInstance();
            ConnectionContext::forConnection($connection, $provider)->log(
                'submit_invoice', $ok, $error,
                ['invoice_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number],
                $body === null ? null : mb_substr($body, 0, 1000),
                (int) ((microtime(true) - $started) * 1000)
            );
        } catch (\Throwable) {
            // logging must never break invoicing
        }
    }
}
