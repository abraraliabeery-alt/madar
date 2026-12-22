<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\Product;
use App\Models\ProjectPhase;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A new project from an earlier one: its descriptive attributes, its bill of quantities (original lines only, not
 * change orders) and its programme of phases, shifted to start on the new project's start date. Nothing financial is
 * copied — no certificates, costs, journals or progress.
 */
class ProjectTemplateService
{
    /** @return array{attributes:int, boq:int, phases:int} */
    public function copy(Product $from, Product $to, bool $withQuantities = true, $startDate = null): array
    {
        abort_unless((int) $from->facility_id === (int) $to->facility_id, 404);
        $start = Carbon::parse($startDate ?? now())->startOfDay();

        return DB::transaction(function () use ($from, $to, $withQuantities, $start) {
            $out = ['attributes' => 0, 'boq' => 0, 'phases' => 0];

            $out['attributes'] = \App\Support\ProductAttributes::copy($from, $to);

            foreach (BoqItem::where('product_id', $from->id)->whereNull('variation_order_id')->with('translations')->orderBy('sort')->orderBy('id')->get() as $i) {
                $copy = BoqItem::create([
                    'facility_id' => $to->facility_id, 'product_id' => $to->id, 'code' => $i->code, 'unit' => $i->unit,
                    'quantity' => $withQuantities ? $i->quantity : 0, 'unit_rate' => $i->unit_rate, 'sort' => $i->sort,
                ]);
                foreach ($i->translations as $t) {
                    $copy->translations()->create(['locale' => $t->locale, 'description' => $t->description]);
                }
                $out['boq']++;
            }

            $phases = ProjectPhase::where('product_id', $from->id)->with('translations')->orderBy('sort')->orderBy('start_date')->get();
            $origin = $phases->pluck('start_date')->filter()->min();
            foreach ($phases as $ph) {
                $shift = fn ($d) => $d && $origin ? $start->copy()->addDays($origin->diffInDays($d))->toDateString() : null;
                $copy = ProjectPhase::create([
                    'facility_id' => $to->facility_id, 'product_id' => $to->id, 'start_date' => $shift($ph->start_date), 'end_date' => $shift($ph->end_date),
                    'progress' => 0, 'weight' => $ph->weight, 'sort' => $ph->sort,
                ]);
                foreach ($ph->translations as $t) {
                    $copy->translations()->create(['locale' => $t->locale, 'name' => $t->name]);
                }
                $out['phases']++;
            }

            return $out;
        });
    }
}
