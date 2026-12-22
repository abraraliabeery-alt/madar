<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AI\AiGateway;
use App\Services\AI\AiProviderSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * مزودو الذكاء الاصطناعي: اختيار المزود الأساسي، المفاتيح، النماذج، والتحويل التلقائي.
 */
class AdminAiProvidersController extends Controller
{
    public function edit()
    {
        $providers = [];
        foreach (AiProviderSettings::PROVIDERS as $p) {
            $cfg = AiProviderSettings::provider($p);
            $stored = (array) (AiProviderSettings::stored()['providers'][$p] ?? []);
            $providers[$p] = [
                'label' => AiProviderSettings::LABELS[$p],
                'enabled' => $cfg['enabled'],
                'model' => $cfg['model'],
                'model_input' => (string) ($stored['model'] ?? ''),
                'default_model' => AiProviderSettings::DEFAULT_MODELS[$p],
                'has_key' => ! empty($cfg['api_key']),
                'key_source' => $cfg['key_source'],
                'key_hint' => ! empty($cfg['api_key']) ? '••••'.substr((string) $cfg['api_key'], -4) : null,
            ];
        }

        return view('admin.ai-providers.edit', [
            'providers' => $providers,
            'primary' => AiProviderSettings::primary(),
            'fallback' => AiProviderSettings::fallbackEnabled(),
            'order' => AiProviderSettings::order(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'primary' => ['required', 'in:'.implode(',', AiProviderSettings::PROVIDERS)],
            'fallback' => ['nullable', 'boolean'],
            'providers' => ['array'],
            'providers.*.enabled' => ['nullable', 'boolean'],
            'providers.*.model' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._\-:\/]*$/'],
            'providers.*.api_key' => ['nullable', 'string', 'max:500'],
            'providers.*.clear_key' => ['nullable', 'boolean'],
        ]);

        $current = AiProviderSettings::stored();
        $out = [
            'primary' => $data['primary'],
            'fallback' => (bool) ($data['fallback'] ?? false),
            'providers' => [],
        ];

        foreach (AiProviderSettings::PROVIDERS as $p) {
            $in = (array) ($data['providers'][$p] ?? []);
            $old = (array) ($current['providers'][$p] ?? []);
            $row = [
                'enabled' => (bool) ($in['enabled'] ?? false),
                'model' => trim((string) ($in['model'] ?? '')),
                'api_key' => $old['api_key'] ?? null,
            ];
            if (! empty($in['clear_key'])) {
                $row['api_key'] = null;
            }
            $newKey = trim((string) ($in['api_key'] ?? ''));
            if ($newKey !== '') {
                $row['api_key'] = Crypt::encryptString($newKey);
            }
            $out['providers'][$p] = $row;
        }

        AiProviderSettings::save($out);

        return redirect()->route('admin.ai-providers.edit')->with('success', __('تم حفظ إعدادات مزودي الذكاء الاصطناعي.'));
    }

    public function test(string $provider)
    {
        abort_unless(in_array($provider, AiProviderSettings::PROVIDERS, true), 404);

        $started = microtime(true);
        try {
            $reply = (new AiGateway)->test($provider);
            $ms = (int) round((microtime(true) - $started) * 1000);

            return back()->with('success', AiProviderSettings::LABELS[$provider].': '.__('يعمل').' ('.$ms.'ms) — '.mb_substr(trim($reply), 0, 40));
        } catch (Throwable $e) {
            $msg = mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300);

            return back()->with('error', AiProviderSettings::LABELS[$provider].': '.__('فشل الاتصال').' — '.$msg);
        }
    }
}
