<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\TestResult;
use App\Models\FacilityWpsSetting;
use App\Models\PayrollRun;
use App\Services\WpsFileService;

/**
 * Mudad / wage protection. Mudad has no public API: the company uploads the salary file.
 * Wraps the existing WPS settings + WpsFileService; test = validate the settings and
 * build a sample file header the way a real payroll run would.
 */
class MudadWpsProvider extends AbstractProvider
{
    public function key(): string { return 'mudad_wps'; }

    public function name(): array { return ['ar' => 'مدد — حماية الأجور', 'en' => 'Mudad / WPS']; }

    public function description(): array
    {
        return [
            'ar' => 'ملف الرواتب لنظام حماية الأجور (يرفع في منصة مدد). البيانات من صفحة إعدادات حماية الأجور.',
            'en' => 'Salary file for the wage protection system (uploaded to Mudad). Data comes from the WPS settings page.',
        ];
    }

    public function category(): string { return 'government'; }

    public function docsUrl(): ?string { return 'https://mudad.com.sa'; }

    /** Nothing secret: the data lives in Payroll → WPS settings. */
    public function credentialSchema(): array
    {
        return [];
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if (!$ctx->facilityId) {
            return TestResult::fail('Company-level only');
        }
        $s = FacilityWpsSetting::for($ctx->facilityId);
        $issues = [];
        if (blank($s->mol_establishment_number) || !preg_match('/^\d{1,3}-\d{3,10}$/', (string) $s->mol_establishment_number)) {
            $issues[] = 'Establishment number (e.g. 1-123456) missing or invalid';
        }
        $iban = strtoupper(str_replace(' ', '', (string) $s->iban));
        if (!self::validIban($iban)) {
            $issues[] = 'Company IBAN missing or invalid (SA + 22 digits, checksum)';
        }
        if (filled($s->cr_number) && !preg_match('/^\d{10}$/', (string) $s->cr_number)) {
            $issues[] = 'CR number must be 10 digits';
        }
        if ($issues) {
            $ctx->log('validate_settings', false, implode('; ', $issues));

            return TestResult::fail(implode('; ', $issues));
        }

        // Build a sample file header exactly as a payroll run would
        $run = new PayrollRun();
        $run->forceFill(['facility_id' => $ctx->facilityId, 'period' => now()->format('Y-m')]);
        $header = app(WpsFileService::class)->header($run, $s, [], 0.0);
        $ctx->log('generate_sample_file', true, null, null, ['header_rows' => count($header)]);

        return TestResult::ok('Settings valid; sample WPS file generated (bank: ' . (WpsFileService::bankName($iban) ?? 'unknown') . ')', ['sample_header' => $header]);
    }

    public static function validIban(string $iban): bool
    {
        if (!preg_match('/^SA\d{22}$/', $iban)) {
            return false;
        }
        $moved = substr($iban, 4) . substr($iban, 0, 4);
        $numeric = preg_replace_callback('/[A-Z]/', fn ($m) => (string) (ord($m[0]) - 55), $moved);
        $mod = 0;
        foreach (str_split($numeric, 7) as $chunk) {
            $mod = (int) (((string) $mod . $chunk) % 97);
        }

        return $mod === 1;
    }
}
