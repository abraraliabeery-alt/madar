<?php

namespace App\Http\Middleware;

use App\Helpers\PlatformModeHelper;
use Closure;
use Illuminate\Http\Request;

class PlatformModeMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Usage: ->middleware('platform.mode:real_estate') or ->middleware('platform.mode:contracting')
     */
    public function handle(Request $request, Closure $next, string $capability)
    {
        $capability = trim($capability);

        // Inside the facility panel, the facility's own category decides what is
        // allowed (a hybrid facility keeps both sections even if the public site
        // mode is narrower). Other contexts fall back to the site mode.
        $facility = $request->routeIs('facility.*') ? $request->user()?->mainFacility() : null;
        $facilityMode = $facility?->facilityCategory?->platform_mode
            ?? ($facility ? PlatformModeHelper::MODE_LIFECYCLE : null);

        $allowed = $facilityMode !== null
            ? in_array($facilityMode, [$capability, PlatformModeHelper::MODE_LIFECYCLE], true)
            : ($capability === 'real_estate' ? PlatformModeHelper::allowsRealEstate() : PlatformModeHelper::allowsContracting());

        // A contracting company (factory, supplier) lists its building materials in the products pages: the list,
        // the add form and any product of a material category; its other products are its projects (below)
        if (!$allowed && $capability === 'real_estate' && $facilityMode === 'contracting' && $request->routeIs('facility.products.*')) {
            $product = $request->route('product');
            $productId = is_object($product) ? $product->getKey() : $product;
            $allowed = $productId
                ? \App\Models\Product::whereKey($productId)->materials()->exists()
                : $request->routeIs('facility.products.index', 'facility.products.create', 'facility.products.store');
        }

        if (!$allowed) {
            // A contracting facility's "products" are its projects: send product
            // detail links (shared views link to facility.products.*) to the project page.
            if ($capability === 'real_estate'
                && $facilityMode === 'contracting'
                && $request->isMethod('GET')
                && $request->routeIs('facility.products.show', 'facility.products.manage', 'facility.products.edit', 'facility.products.lifecycle')
                && \Illuminate\Support\Facades\Route::has('facility.projects.show')) {
                $product = $request->route('product');
                $productId = is_object($product) ? $product->getKey() : $product;

                // A node deeper in a project tree (building, floor, unit) opens at its place in the tree
                if ($productId && \Illuminate\Support\Facades\Route::has('facility.project-tree.show')
                    && \App\Models\Product::whereKey($productId)->whereNotNull('parent_id')->exists()) {
                    return redirect()->route('facility.project-tree.show', $productId);
                }
                if ($productId) {
                    return redirect()->route('facility.projects.show', $productId);
                }
            }

            abort(404);
        }

        return $next($request);
    }
}
