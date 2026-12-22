<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;

/**
 * One external service the platform can talk to. Adding a service = one class in
 * app/Integrations/Providers (auto-discovered) or one line in config/integrations.php.
 * Optional capabilities: SyncsData, HandlesWebhooks, HasActions.
 */
interface IntegrationProvider
{
    public const CATEGORIES = [
        'government' => ['جهات حكومية', 'Government'],
        'einvoicing' => ['الفوترة الإلكترونية', 'E-invoicing'],
        'banking_payments' => ['البنوك والمدفوعات', 'Banking & payments'],
        'accounting' => ['أنظمة محاسبية', 'Accounting'],
        'project_mgmt' => ['إدارة المشاريع', 'Project management'],
        'design_bim' => ['التصميم ونمذجة المباني', 'Design & BIM'],
        'messaging' => ['الرسائل والبريد', 'Messaging'],
        'storage' => ['التخزين السحابي', 'Cloud storage'],
        'ai' => ['الذكاء الاصطناعي', 'AI'],
        'maps' => ['الخرائط والمواقع', 'Maps'],
    ];

    /** Stable unique key, e.g. "unifonic_sms". */
    public function key(): string;

    /** ['ar' => ..., 'en' => ...] */
    public function name(): array;

    public function description(): array;

    /** One of CATEGORIES. */
    public function category(): string;

    /** platform | company | both */
    public function scope(): string;

    /** available | coming_soon */
    public function availability(): string;

    /** @return Field[] Drives the settings form, validation and masking. */
    public function credentialSchema(): array;

    /**
     * Values the platform already has in config/.env (platform level, read-only).
     * Keys match credentialSchema() field names; empty array when none.
     */
    public function platformCredentials(): array;

    public function testConnection(ConnectionContext $context): TestResult;

    public function docsUrl(): ?string;
}
