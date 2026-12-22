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
 * Google Drive (the company's own Google account / Workspace) via Drive API v3. Scope drive.file:
 * the app only sees the files and folders it created itself.
 */
class GoogleDriveProvider extends AbstractProvider implements UsesOAuth, CloudDrive
{
    private const API = 'https://www.googleapis.com/drive/v3';

    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    private const FOLDER = 'application/vnd.google-apps.folder';

    public function key(): string { return 'google_drive'; }

    public function name(): array { return ['ar' => 'جوجل درايف', 'en' => 'Google Drive']; }

    public function description(): array
    {
        return ['ar' => 'نسخ احتياطي لبيانات الشركة ومزامنة مستندات المشاريع إلى درايف الشركة، بمجلد لكل مشروع.', 'en' => 'Company backups and project documents synced to your Drive, one folder per project.'];
    }

    public function category(): string { return 'storage'; }

    public function docsUrl(): ?string { return 'https://developers.google.com/drive/api/guides/about-auth'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('client_id', 'Client ID', 'OAuth client ID')->required()->help('console.cloud.google.com → APIs & Services → Credentials → OAuth client (Web application); enable "Google Drive API"'),
            Field::secret('client_secret', 'Client Secret', 'OAuth client secret')->required(),
            Field::text('root_folder', 'اسم المجلد الرئيسي', 'Root folder name')->default('Madar'),
        ];
    }

    public function oauthConfig(ConnectionContext $ctx): array
    {
        return [
            'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'scopes' => ['https://www.googleapis.com/auth/drive.file', 'openid', 'email'],
            'params' => ['access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true'],
        ];
    }

    public function afterConnect(ConnectionContext $ctx, array $tokens, array $callback): array
    {
        $r = $ctx->http()->send('GET', self::API . '/about', ['query' => ['fields' => 'user(emailAddress)']], 'about', fn ($req) => $req->withToken($tokens['access_token']));

        return ['account' => mb_substr((string) ($r?->json('user.emailAddress') ?? ''), 0, 150)];
    }

    private function token(ConnectionContext $ctx): string
    {
        return OAuthTokens::accessToken($ctx) ?? throw new \RuntimeException('Connect Google Drive first (sign-in expired or missing)');
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($m = $this->missing($ctx)) {
            return $m;
        }
        try {
            $r = $ctx->http()->send('GET', self::API . '/about', ['query' => ['fields' => 'user(emailAddress),storageQuota']], 'test_connection', fn ($req) => $req->withToken($this->token($ctx)));
        } catch (\Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return $r && $r->successful() ? TestResult::ok('Connected as ' . $r->json('user.emailAddress')) : $this->fromResponse($r);
    }

    private static function q(string $s): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $s);
    }

    /** Find-or-create each folder; ids are cached in the connection settings. */
    private function folderId(ConnectionContext $ctx, array $folders): string
    {
        $parent = 'root';
        $path = '';
        $cache = (array) ($ctx->connection?->settings['folders'] ?? []);
        foreach ($folders as $name) {
            $name = mb_substr(trim(str_replace(['/', '\\'], '-', $name)), 0, 120) ?: '-';
            $path .= '/' . $name;
            if (isset($cache[$path])) {
                $parent = $cache[$path];
                continue;
            }
            $r = $ctx->http()->send('GET', self::API . '/files', ['query' => [
                'q' => "name = '" . self::q($name) . "' and '" . self::q($parent) . "' in parents and mimeType = '" . self::FOLDER . "' and trashed = false",
                'fields' => 'files(id)', 'spaces' => 'drive',
            ]], 'find folder', fn ($req) => $req->withToken($this->token($ctx)));
            $id = $r?->json('files.0.id');
            if (!$id) {
                $r = $ctx->http()->send('POST', self::API . '/files', ['json' => ['name' => $name, 'mimeType' => self::FOLDER, 'parents' => [$parent]], 'query' => ['fields' => 'id']],
                    'create folder', fn ($req) => $req->withToken($this->token($ctx)));
                $id = $r?->json('id') ?? throw new \RuntimeException('Could not create folder ' . $name . ' (HTTP ' . $r?->status() . ')');
            }
            $cache[$path] = $parent = $id;
        }
        if ($ctx->connection) {
            $ctx->connection->settings = array_merge((array) $ctx->connection->settings, ['folders' => array_slice($cache, -500, null, true)]);
            $ctx->connection->save();
        }

        return $parent;
    }

    public function upload(ConnectionContext $ctx, array $folders, string $name, string $localPath, string $mime = 'application/octet-stream'): string
    {
        $parent = $this->folderId($ctx, array_merge([(string) $ctx->get('root_folder', 'Madar')], $folders));
        // resumable upload: one session, file streamed in one PUT
        $r = $ctx->http()->retries(1)->send('POST', self::UPLOAD, ['query' => ['uploadType' => 'resumable', 'fields' => 'id'], 'json' => ['name' => $name, 'parents' => [$parent]],
            'headers' => ['X-Upload-Content-Type' => $mime, 'X-Upload-Content-Length' => (string) filesize($localPath)]], 'upload start', fn ($req) => $req->withToken($this->token($ctx)));
        $session = $r?->header('Location');
        if (!$r || !$r->successful() || !$session || !str_starts_with($session, 'https://www.googleapis.com/')) {
            throw new \RuntimeException('Drive upload could not start (HTTP ' . $r?->status() . ')');
        }
        $started = microtime(true);
        $fh = fopen($localPath, 'rb');
        try {
            $put = \Illuminate\Support\Facades\Http::timeout(600)->withHeaders(['Content-Type' => $mime])->withBody($fh, $mime)->put($session);
        } finally {
            if (is_resource($fh)) {
                fclose($fh);   // an open handle on Windows keeps the file locked
            }
        }
        $ctx->log('upload ' . $name, $put->successful(), $put->successful() ? null : 'HTTP ' . $put->status(), ['folder' => implode('/', $folders), 'bytes' => filesize($localPath)], null, (int) ((microtime(true) - $started) * 1000));

        return $put->successful() ? (string) $put->json('id') : throw new \RuntimeException('Drive upload failed (HTTP ' . $put->status() . ')');
    }
}
