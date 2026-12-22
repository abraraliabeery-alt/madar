<?php

namespace App\Integrations\Providers\Storage;

use App\Integrations\Contracts\CloudDrive;
use App\Integrations\Contracts\UsesOAuth;
use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\OAuthTokens;
use App\Integrations\Support\TestResult;

/**
 * OneDrive for Business / SharePoint document library via Microsoft Graph. Default target is the signed-in
 * user's OneDrive; a SharePoint library is used when its drive id is given. Folders are created by path.
 */
class OneDriveProvider extends AbstractProvider implements UsesOAuth, CloudDrive
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    public function key(): string { return 'onedrive'; }

    public function name(): array { return ['ar' => 'ون درايف / شيربوينت', 'en' => 'OneDrive / SharePoint']; }

    public function description(): array
    {
        return ['ar' => 'نسخ احتياطي ومزامنة مستندات المشاريع إلى ون درايف أو مكتبة شيربوينت، بمجلد لكل مشروع.', 'en' => 'Backups and project documents synced to OneDrive or a SharePoint library, one folder per project.'];
    }

    public function category(): string { return 'storage'; }

    public function docsUrl(): ?string { return 'https://learn.microsoft.com/en-us/graph/auth-v2-user'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('tenant', 'معرف المستأجر (Tenant ID)', 'Directory (tenant) ID')->required()->help('Entra admin center → App registrations → your app → Overview'),
            Field::text('client_id', 'Application (client) ID', 'Application (client) ID')->required(),
            Field::secret('client_secret', 'Client Secret', 'Client secret')->required(),
            Field::text('drive_id', 'معرف مكتبة شيربوينت (اختياري)', 'SharePoint drive ID (optional)')->help('Empty = the signed-in user\'s OneDrive'),
            Field::text('root_folder', 'اسم المجلد الرئيسي', 'Root folder name')->default('Madar'),
        ];
    }

    private function tenant(ConnectionContext $ctx): string
    {
        $t = (string) $ctx->get('tenant', 'organizations');

        return preg_match('/^[0-9a-f-]{36}$|^[a-z0-9.-]+\.[a-z]{2,}$|^organizations$/i', $t) ? $t : 'organizations';
    }

    public function oauthConfig(ConnectionContext $ctx): array
    {
        $base = 'https://login.microsoftonline.com/' . $this->tenant($ctx) . '/oauth2/v2.0';

        return [
            'authorize' => $base . '/authorize',
            'token' => $base . '/token',
            'scopes' => array_merge(['offline_access', 'User.Read', 'Files.ReadWrite.All'], filled($ctx->get('drive_id')) ? ['Sites.ReadWrite.All'] : []),
        ];
    }

    public function afterConnect(ConnectionContext $ctx, array $tokens, array $callback): array
    {
        $r = $ctx->http()->send('GET', self::GRAPH . '/me', ['query' => ['$select' => 'userPrincipalName']], 'me', fn ($req) => $req->withToken($tokens['access_token']));

        return ['account' => mb_substr((string) ($r?->json('userPrincipalName') ?? ''), 0, 150)];
    }

    private function drive(ConnectionContext $ctx): string
    {
        $id = (string) $ctx->get('drive_id', '');

        return $id !== '' && preg_match('/^[A-Za-z0-9!_\-]+$/', $id) ? self::GRAPH . '/drives/' . $id : self::GRAPH . '/me/drive';
    }

    private function token(ConnectionContext $ctx): string
    {
        return OAuthTokens::accessToken($ctx) ?? throw new \RuntimeException('Connect OneDrive first (sign-in expired or missing)');
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($m = $this->missing($ctx)) {
            return $m;
        }
        try {
            $r = $ctx->http()->send('GET', $this->drive($ctx), ['query' => ['$select' => 'id,driveType,quota']], 'test_connection', fn ($req) => $req->withToken($this->token($ctx)));
        } catch (\Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return $r && $r->successful() ? TestResult::ok('Drive reachable (' . $r->json('driveType') . ')') : $this->fromResponse($r);
    }

    public function upload(ConnectionContext $ctx, array $folders, string $name, string $localPath, string $mime = 'application/octet-stream'): string
    {
        $clean = fn ($s) => rawurlencode(mb_substr(trim(preg_replace('/["*:<>?\/\\\\|#%]+/u', '-', $s)), 0, 120) ?: '-');
        $path = implode('/', array_map($clean, array_merge([(string) $ctx->get('root_folder', 'Madar')], $folders, [$name])));
        // upload session (any size, folders created on the way), then the bytes in 10 MiB chunks
        $r = $ctx->http()->send('POST', $this->drive($ctx) . '/root:/' . $path . ':/createUploadSession', ['json' => ['item' => ['@microsoft.graph.conflictBehavior' => 'replace']]],
            'upload start', fn ($req) => $req->withToken($this->token($ctx)));
        $url = $r?->json('uploadUrl');
        if (!$url || !preg_match('#^https://[a-z0-9.-]+\.(sharepoint\.com|microsoft\.com|live\.com|onedrive\.com)/#i', $url)) {
            throw new \RuntimeException('OneDrive upload could not start (HTTP ' . $r?->status() . ')');
        }
        $size = filesize($localPath);
        $fh = fopen($localPath, 'rb');
        $started = microtime(true);
        $resp = null;
        try {
            for ($offset = 0; $offset < $size || $size === 0; $offset += 10 * 1024 * 1024) {
                $chunk = $size === 0 ? '' : fread($fh, 10 * 1024 * 1024);
                $end = $offset + strlen($chunk) - 1;
                $resp = \Illuminate\Support\Facades\Http::timeout(300)->withHeaders(['Content-Range' => 'bytes ' . $offset . '-' . max($end, 0) . '/' . $size])
                    ->withBody($chunk, 'application/octet-stream')->put($url);
                if (!$resp->successful() || $size === 0) {
                    break;
                }
            }
        } finally {
            fclose($fh);
        }
        $ok = $resp && $resp->successful() && $resp->json('id');
        $ctx->log('upload ' . $name, (bool) $ok, $ok ? null : 'HTTP ' . $resp?->status(), ['path' => rawurldecode($path), 'bytes' => $size], null, (int) ((microtime(true) - $started) * 1000));

        return $ok ? (string) $resp->json('id') : throw new \RuntimeException('OneDrive upload failed (HTTP ' . $resp?->status() . ')');
    }
}
