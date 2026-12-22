<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\Facility;
use Illuminate\Support\Collection;

/**
 * Projects offered to manufacturing documents. Both kinds:
 * contracting products (المشاريع) and development projects (re_projects).
 * When a client (or its legacy name) is given, only projects having a contract for that client.
 */
class FacilityProjects
{
    /**
     * @return Collection<int, array{value:string, label:string, group:string}>
     *         value is "p:{product_id}" or "r:{re_project_id}".
     */
    public static function forClient(Facility $facility, \App\Models\Client|string|null $client): array|Collection
    {
        $clientId = $client instanceof \App\Models\Client ? $client->id : null;
        $clientName = $client instanceof \App\Models\Client ? (string) $client->name : trim((string) $client);

        $productIds = null;
        $reProductIds = null;
        if ($clientId || $clientName !== '') {
            $productIds = Contract::where('facility_id', $facility->id)
                ->where(function ($q) use ($clientId, $clientName) {
                    if ($clientId) {
                        $q->orWhere('client_id', $clientId);
                    }
                    if ($clientName !== '') {
                        $q->orWhere('client_name', $clientName);
                    }
                })
                ->whereNotNull('product_id')
                ->pluck('product_id')->unique();
            $reProductIds = $productIds;
        }

        $projects = $facility->products()
            ->projects()
            ->when($productIds !== null, fn ($q) => $q->whereIn('id', $productIds))
            ->with('translations')
            ->get()
            ->map(fn ($p) => [
                'value' => 'p:' . $p->id,
                'label' => ($p->translations->firstWhere('locale', app()->getLocale()) ?? $p->translations->first())?->title ?? ('#' . $p->id),
                'group' => 'contracting',
            ]);

        $reProjects = \App\Models\ReProject::where('facility_id', $facility->id)
            ->when($reProductIds !== null, fn ($q) => $q->whereIn('product_id', $reProductIds))
            ->get()
            ->map(fn ($r) => [
                'value' => 'r:' . $r->id,
                'label' => ($r->code ? $r->code . ' — ' : '') . __('مشروع تطوير') . ' #' . $r->id,
                'group' => 'development',
            ]);

        return $projects->concat($reProjects)->values();
    }

    /**
     * Accepts "p:{id}" or "r:{id}" and validates it belongs to the facility.
     * @return array{product_id:?int, re_project_id:?int}
     */
    public static function parseRef(Facility $facility, ?string $ref): array
    {
        if (!is_string($ref) || !preg_match('/^(p|r):(\d+)$/', $ref, $m)) {
            return ['product_id' => null, 're_project_id' => null];
        }

        $id = (int) $m[2];
        if ($m[1] === 'p') {
            $ok = $facility->products()->projects()->where('id', $id)->exists();
            return ['product_id' => $ok ? $id : null, 're_project_id' => null];
        }

        $ok = \App\Models\ReProject::where('facility_id', $facility->id)->where('id', $id)->exists();
        return ['product_id' => null, 're_project_id' => $ok ? $id : null];
    }
}
