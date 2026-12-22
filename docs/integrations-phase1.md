# Phase-1 integrations: what each needs

Every connector is a provider class on the integration platform (`app/Integrations/Providers`).
Each company enters its own keys at **Integrations → the service's card**. The keys are stored encrypted.
Wathq can also use a platform key from `.env`.
All settings ship empty. Nothing here needed a paid account to build: the tests run against fakes and make no network calls.

## OAuth sign-in (QuickBooks, Xero, Zoho Books, Google Drive, OneDrive)

Each service needs an "app" registered at the service. In that app's settings:

- Add this redirect (callback) URL: `https://<your-domain>/facility/integrations/oauth/callback`. The connection page shows the exact URL.
- Copy the **Client ID** and **Client Secret** into the card, then press **ربط الحساب** (connect account).

Tokens are kept encrypted and refreshed automatically. They are never written to the integration logs.

| Service | Where to create the app | Notes |
|---|---|---|
| QuickBooks Online | developer.intuit.com → My apps → Keys & credentials | Scope `com.intuit.quickbooks.accounting`. Use the Sandbox keys for testing. |
| Xero | developer.xero.com → My Apps | Apps created after 2 March 2026 must use the granular scopes. The scopes field on the card can be edited. |
| Zoho Books | api-console.zoho.sa → Server-based Applications | Pick the data centre (Saudi = `.sa`). The organization is detected at sign-in. |
| Google Drive | console.cloud.google.com → Credentials → OAuth client (Web) | Enable the "Google Drive API". Scope `drive.file`: the app sees only what it created. |
| OneDrive / SharePoint | Entra admin center → App registrations | Needs the Tenant ID. Permissions: `Files.ReadWrite.All`, plus `Sites.ReadWrite.All` for a SharePoint library. A SharePoint library is used when a drive ID is set. |

## API keys

| Service | Where | Notes |
|---|---|---|
| Wathq | developer.wathq.sa (free trial, then paid per inquiry) | Subscribe to Commercial Registration and National Address. Paths are editable on the card (default v5). Results are cached for 24 h. |
| Odoo | Odoo → Preferences → Account Security → New API Key | Also needs the URL, database name and login email. Uses the JSON-RPC external API. |
| Qoyod | Qoyod → General settings → API key | Included with paid plans. The public reference is a JavaScript page, so response fields are read defensively. Check the first validation report. |
| Wafeq | Wafeq → Settings → Developer | The plan must include API access. Add the Organization ID if the key covers several organizations. |
| Daftra | API docs are only inside a Daftra account | Listed as "coming soon" until its API reference is shared. |

## What each connector does

**Accounting systems**

- Each one pulls one of: chart of accounts, customers, suppliers, open invoices, or open bills.
- The data goes into the **migration wizard** with the same mapping, validation report, all-or-nothing commit and batch rollback.
- One-way sync back to these systems is not built.

**Wathq**

- Adds a "تحقق من واثق" (verify with Wathq) button next to the CR number. It fills in the name and national address.
- Verified records show a "موثّق من واثق" (verified by Wathq) badge.
- Lookups are limited to 30 a minute per company.

**Drives**

- "Sync project documents" uploads new document revisions into `Madar/<project>/<document>/` and only uploads each revision once.
- "Backup now" uploads a full company export zip to `Madar/Backups/`. The local copy is deleted.
- Both run on the queue.
