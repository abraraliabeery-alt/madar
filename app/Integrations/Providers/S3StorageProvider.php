<?php

namespace App\Integrations\Providers;

use App\Integrations\Support\AbstractProvider;
use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\Field;
use App\Integrations\Support\TestResult;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Any S3-compatible bucket (AWS, Wasabi, MinIO, Cloudflare R2...). Test = put / read / delete a tiny object. */
class S3StorageProvider extends AbstractProvider
{
    public function key(): string { return 's3_storage'; }

    public function name(): array { return ['ar' => 'تخزين سحابي متوافق مع S3', 'en' => 'S3-compatible storage']; }

    public function description(): array
    {
        return ['ar' => 'حفظ المستندات والمخططات في حاوية شركتك.', 'en' => 'Keep documents and drawings in your own bucket.'];
    }

    public function category(): string { return 'storage'; }

    public function scope(): string { return 'both'; }

    public function credentialSchema(): array
    {
        return [
            Field::text('key', 'مفتاح الوصول', 'Access key ID')->required(),
            Field::secret('secret', 'المفتاح السري', 'Secret access key')->required(),
            Field::text('region', 'المنطقة', 'Region')->required()->default('me-south-1'),
            Field::text('bucket', 'الحاوية', 'Bucket')->required(),
            Field::text('endpoint', 'عنوان الخدمة (لغير AWS)', 'Endpoint (non-AWS)')->type('url'),
            Field::text('path_style', 'عنوان بنمط المسار', 'Path-style endpoint')->type('checkbox'),
        ];
    }

    public function platformCredentials(): array
    {
        $d = (array) config('filesystems.disks.s3', []);

        return array_filter([
            'key' => $d['key'] ?? null, 'secret' => $d['secret'] ?? null, 'region' => $d['region'] ?? null,
            'bucket' => $d['bucket'] ?? null, 'endpoint' => $d['endpoint'] ?? null,
        ]);
    }

    /** Disk name for this connection; tests may Storage::fake() it. */
    public static function diskName(ConnectionContext $ctx): string
    {
        return 'integration_s3_' . ($ctx->connection?->id ?? 'platform');
    }

    public function testConnection(ConnectionContext $ctx): TestResult
    {
        if ($missing = $this->missing($ctx)) {
            return $missing;
        }
        $name = self::diskName($ctx);
        config(["filesystems.disks.{$name}" => [
            'driver' => 's3', 'key' => $ctx->get('key'), 'secret' => $ctx->get('secret'), 'region' => $ctx->get('region'),
            'bucket' => $ctx->get('bucket'), 'endpoint' => $ctx->get('endpoint'),
            'use_path_style_endpoint' => (bool) $ctx->get('path_style', false), 'throw' => true,
        ]]);

        $path = 'madar-connection-test/' . Str::uuid() . '.txt';
        $body = 'madar-test-' . Str::random(12);
        $started = microtime(true);
        try {
            $disk = Storage::disk($name);
            $disk->put($path, $body);
            $read = $disk->get($path);
            $disk->delete($path);
            $ok = $read === $body && !$disk->exists($path);
            $ctx->log('test_connection', $ok, $ok ? null : 'Read-back mismatch', ['bucket' => $ctx->get('bucket'), 'object' => $path], $ok ? 'put/get/delete ok' : null, (int) ((microtime(true) - $started) * 1000));

            return $ok ? TestResult::ok('Bucket writable: put, read and delete succeeded') : TestResult::fail('Object read back did not match');
        } catch (\Throwable $e) {
            $message = str_contains($e->getMessage(), 'AwsS3V3') || str_contains($e->getMessage(), 'Aws\\')
                ? 'S3 driver not installed on the server (composer require league/flysystem-aws-s3-v3)'
                : mb_substr($e->getMessage(), 0, 300);
            $ctx->log('test_connection', false, $message, ['bucket' => $ctx->get('bucket')], null, (int) ((microtime(true) - $started) * 1000));

            return TestResult::fail($message);
        }
    }
}
