<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Financial profile of a unit. The unit is a node of the project's tree at a sellable level (category
 * re_development_unit): directly under the project or under any node of it (a building, a floor...). Unit type, area
 * and listed price are fields; where it sits is its place in the tree. Kept here: status and allocated cost.
 * product_id is always the project (root of the tree), whatever the depth of the unit.
 */
class ReUnit extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'product_id', 'unit_product_id', 'status', 'allocated_cost'];

    protected $casts = ['allocated_cost' => 'decimal:2'];

    public static function statusLabels(): array
    {
        return ['available' => __('متاحة'), 'reserved' => __('محجوزة'), 'sold' => __('مباعة'), 'handed_over' => __('مسلمة')];
    }

    public function project()
    {
        return $this->belongsTo(ReProject::class, 'product_id', 'product_id');
    }

    public function unitProduct()
    {
        return $this->belongsTo(Product::class, 'unit_product_id');
    }

    public function sale()
    {
        return $this->hasOne(ReSale::class, 'unit_product_id', 'unit_product_id')->where('status', '!=', 'cancelled');
    }

    public function attr(string $key): ?string
    {
        return $this->unitProduct ? \App\Services\RealEstateCatalog::value($this->unitProduct, $key) : null;
    }

    public function getAreaAttribute(): float
    {
        return (float) $this->attr('area');
    }

    public function getPriceAttribute(): float
    {
        return (float) $this->attr('listed_price');
    }

    private ?array $placementCache = null;

    /** Nodes between the project and the unit, top first (e.g. [building, floor]). */
    public function placement(): array
    {
        if ($this->placementCache !== null) {
            return $this->placementCache;
        }
        if (!$this->unitProduct) {
            return $this->placementCache = [];
        }
        $chain = $this->unitProduct->ancestors()->values();
        $at = $chain->search(fn ($p) => $p->id === (int) $this->product_id);

        return $this->placementCache = $at === false ? [] : $chain->slice($at + 1)->values()->all();
    }

    /**
     * Fill placement() for many units from one already-loaded tree (node id => Product), instead of walking each unit's
     * ancestors with a query per level. A unit whose chain does not reach its project is left to the lazy walk.
     */
    public static function primePlacements(iterable $units, \Illuminate\Support\Collection $nodes): void
    {
        foreach ($units as $unit) {
            $chain = [];
            $id = (int) ($nodes[$unit->unit_product_id]->parent_id ?? 0);
            $guard = 0;
            while ($id && $id !== (int) $unit->product_id && isset($nodes[$id]) && $guard++ < 50) {
                array_unshift($chain, $nodes[$id]);
                $id = (int) $nodes[$id]->parent_id;
            }
            if ($id === (int) $unit->product_id) {
                $unit->placementCache = $chain;
            }
        }
    }

    /** Title of the node right under the project (a building, a block... as the company names it). */
    public function getBuildingAttribute(): ?string
    {
        $top = $this->placement()[0] ?? null;

        return $top ? ($top->title ?: null) : $this->attr('building');
    }

    /** Title of the node holding the unit when it is deeper than the first node, else the old floor field. */
    public function getFloorAttribute(): ?string
    {
        $nodes = $this->placement();

        return $this->attr('floor') ?? (count($nodes) > 1 ? (end($nodes)->title ?: null) : null);
    }

    /** Full path under the project, e.g. "A / 3". */
    public function getPathAttribute(): string
    {
        return collect($this->placement())->map(fn ($p) => $p->title)->filter()->implode(' / ');
    }

    public function getLabelAttribute(): string
    {
        return ($this->unitProduct?->title) ?: ('#' . $this->unit_product_id);
    }
}
