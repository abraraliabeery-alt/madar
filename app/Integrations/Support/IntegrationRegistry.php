<?php

namespace App\Integrations\Support;

use App\Integrations\Contracts\IntegrationProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * All known providers: every class in app/Integrations/Providers (auto-discovered)
 * plus any listed in config('integrations.providers'). Registered as a singleton.
 */
class IntegrationRegistry
{
    /** @var array<string, IntegrationProvider>|null */
    private ?array $providers = null;

    /** @var string[] extra classes registered at runtime (packages, tests) */
    private array $extra = [];

    public function register(string $class): void
    {
        $this->extra[] = $class;
        $this->providers = null;
    }

    /** @return array<string, IntegrationProvider> */
    public function all(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }

        $classes = array_merge($this->discover(), (array) config('integrations.providers', []), $this->extra);
        $providers = [];
        foreach (array_unique($classes) as $class) {
            if (!class_exists($class) || !is_subclass_of($class, IntegrationProvider::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $p = app($class);
            $providers[$p->key()] = $p;
        }
        uasort($providers, fn ($a, $b) => [$a->category(), $a->name()['en']] <=> [$b->category(), $b->name()['en']]);

        return $this->providers = $providers;
    }

    public function get(string $key): ?IntegrationProvider
    {
        return $this->all()[$key] ?? null;
    }

    /** Providers usable at company level, grouped by category. */
    public function forCompanies(): Collection
    {
        return collect($this->all())->filter(fn ($p) => in_array($p->scope(), ['company', 'both'], true))->groupBy(fn ($p) => $p->category(), true);
    }

    /** Providers that exist at platform level (config/.env), grouped by category. */
    public function forPlatform(): Collection
    {
        return collect($this->all())->filter(fn ($p) => in_array($p->scope(), ['platform', 'both'], true))->groupBy(fn ($p) => $p->category(), true);
    }

    private function discover(): array
    {
        $dir = app_path('Integrations/Providers');
        if (!is_dir($dir)) {
            return [];
        }

        return collect(File::allFiles($dir))
            ->filter(fn ($f) => $f->getExtension() === 'php')
            ->map(fn ($f) => 'App\\Integrations\\Providers\\' . str_replace(['/', '.php'], ['\\', ''], $f->getRelativePathname()))
            ->values()->all();
    }
}
