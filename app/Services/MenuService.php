<?php

namespace App\Services;

use App\Helpers\PlatformModeHelper;
use App\Models\MenuItem;

class MenuService
{
    public static function forPanel(string $panel, ?string $facilityMode = null, ?object $facility = null): array
    {
        $mode = $facilityMode ?? ($facility ? PlatformModeHelper::MODE_LIFECYCLE : PlatformModeHelper::getMode());

        $items = MenuItem::query()
            ->where('panel', $panel)
            ->where('enabled', true)
            ->orderBy('sort_order')
            ->get();

        $filtered = [];
        $seen = [];

        foreach ($items as $item) {
            $visibility = $item->visibility ?? [];
            $modes = $visibility['modes'] ?? null;

            if (is_array($modes) && !in_array($mode, $modes, true)) {
                continue;
            }

            $href = null;
            if (!empty($item->route_name)) {
                try {
                    $params = [];
                    if ($item->route_name === 'facility.customization.edit' && $facility) {
                        $params = ['facility' => $facility];
                    }
                    $href = route($item->route_name, $params);
                } catch (\Throwable $e) {
                    $href = null;
                }
            }

            if ($href === null && !empty($item->url)) {
                $href = $item->url;
            }

            if ($href === null) {
                continue;
            }

            // Facility panel: show only what this person may open, in this company's mode
            if ($panel === 'facility' && !empty($item->route_name) && !self::facilityCanSee($item->route_name, $facility)) {
                continue;
            }

            if (in_array($href, $seen, true)) {
                continue;
            }

            $seen[] = $href;

            $filtered[] = [
                'key' => $item->key,
                'label' => !empty($item->label_override) ? $item->label_override : __($item->label_key),
                'icon' => $item->icon,
                'href' => $href,
                'route_name' => $item->route_name,
                'group' => $visibility['group'] ?? null,
                'sub' => (bool) ($visibility['sub'] ?? false),
            ];
        }

        return $filtered;
    }
    /** Route allowed for the signed-in member (role permissions) and for the company's mode (contracting vs real estate). */
    private static function facilityCanSee(string $routeName, ?object $facility): bool
    {
        if (!\App\Support\FacilityAccess::canOpen($routeName)) {
            return false;
        }
        $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($routeName);
        $mode = $facility?->facilityCategory?->platform_mode;
        if ($route) {
            foreach ($route->gatherMiddleware() as $mw) {
                if (is_string($mw) && str_starts_with($mw, 'activity:')) {
                    if (!$facility || !$facility->hasActivity(trim(substr($mw, 9)))) {
                        return false;
                    }
                }
                // a contracting company opens the products pages for its building materials (PlatformModeMiddleware)
                if ($mode && $mode !== PlatformModeHelper::MODE_LIFECYCLE
                    && is_string($mw) && str_starts_with($mw, 'platform.mode:') && trim(substr($mw, 14)) !== $mode
                    && !($routeName === 'facility.products.index' && $mode === 'contracting')) {
                    return false;
                }
            }
        }

        return true;
    }
}
