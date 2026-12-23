<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** الشرح الصوتي الحي للصفحة الحالية، حسب config/page_guides.php. لا يظهر شيء إن لم يكن للصفحة شرح. */
class PageGuide extends Component
{
    public ?string $slug = null;

    public array $guide = [];

    public function __construct()
    {
        foreach (config('page_guides', []) as $slug => $guide) {
            if (request()->routeIs(...$guide['routes']) && is_file(public_path("guides/{$slug}.mp3"))) {
                $this->slug = $slug;
                $this->guide = $guide;

                return;
            }
        }
    }

    public function shouldRender(): bool
    {
        return $this->slug !== null;
    }

    public function fileUrl(string $extension): ?string
    {
        $path = public_path("guides/{$this->slug}.{$extension}");

        return is_file($path) ? asset("guides/{$this->slug}.{$extension}") . '?v=' . filemtime($path) : null;
    }

    public function storageKey(): string
    {
        return 'pageGuide:' . $this->slug . ':' . ($this->guide['version'] ?? 1) . ':' . auth()->id();
    }

    public function render(): View
    {
        return view('components.page-guide');
    }
}
