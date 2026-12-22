<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\ContractClaim;
use App\Models\DelayPenalty;
use App\Models\DelayTerm;
use App\Models\PaymentCertificate;
use App\Models\PhaseBoqItem;
use App\Models\PhaseDependency;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\RetentionReleasePlan;
use App\Models\Subcontract;
use App\Models\SubcontractGuarantee;
use App\Models\VariationOrder;
use App\Support\ContractingLedger;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Contract administration (العقود والمطالبات):
 *  - claims for time and money: an approved client claim becomes an approved variation order
 *    (billable in the certificates, part of the contract value); an approved subcontractor
 *    claim raises the subcontract value; approved days extend the completion date;
 *  - delay penalties against the extended completion date, capped (10% by default);
 *    imposed on us: Dr 4310 / Cr 1300, imposed by us on a subcontractor: Dr 2100 / Cr 5400;
 *  - retention release schedule (e.g. 50% at provisional, 50% at final handover);
 *  - guarantees held from subcontractors;
 *  - critical path of the schedule (phase dependencies) and progress from the BOQ.
 */
class ContractClaimsService
{
    public const PENALTY_EXPENSE = '4310';
    public const SUB_GUARANTEE_INCOME = '4950';

    public function __construct(private ContractingService $contracting)
    {
    }

    // ================================================================= claims

    public function create(Product $project, array $data): ContractClaim
    {
        return \App\Services\JournalService::batch(function () use ($project, $data) {
            $party = $data['party'];
            $claim = ContractClaim::create([
                'facility_id' => $project->facility_id,
                'product_id' => $project->id,
                'contract_id' => $party === 'client' ? Contract::where('product_id', $project->id)->whereNotIn('status', ['cancelled', 'terminated'])->value('id') : null,
                'subcontract_id' => $party === 'subcontractor' ? $data['subcontract_id'] : null,
                'party' => $party,
                'number' => (int) ContractClaim::where('product_id', $project->id)->where('party', $party)->max('number') + 1,
                'type' => $data['type'],
                'event_date' => $data['event_date'] ?? null,
                'submitted_date' => $data['submitted_date'] ?? null,
                'claimed_days' => $data['type'] === 'cost' ? 0 : (int) ($data['claimed_days'] ?? 0),
                'claimed_amount' => $data['type'] === 'time' ? 0 : round((float) ($data['claimed_amount'] ?? 0), 2),
                'status' => !empty($data['submitted_date']) ? 'submitted' : 'draft',
                'created_by' => Auth::id(),
            ]);
            $claim->translations()->create([
                'locale' => app()->getLocale(),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'basis' => $data['basis'] ?? null,
            ]);

            return $claim;
        });
    }

    /** Decide a claim: approved in full, partly, or rejected / withdrawn. */
    public function decide(ContractClaim $claim, string $decision, int $days = 0, float $amount = 0, ?string $notes = null): ContractClaim
    {
        abort_if($claim->is_decided, 422, __('المطالبة محسومة من قبل'));

        return \App\Services\JournalService::batch(function () use ($claim, $decision, $days, $amount, $notes) {
            if (in_array($decision, ['rejected', 'withdrawn'], true)) {
                $days = 0;
                $amount = 0;
            } else {
                $days = min($days, (int) $claim->claimed_days);
                $amount = round(min($amount, (float) $claim->claimed_amount), 2);
                abort_if($days <= 0 && $amount <= 0, 422, __('حدد الأيام أو المبلغ المعتمد'));
                $decision = ($days < (int) $claim->claimed_days || $amount < (float) $claim->claimed_amount) ? 'partial' : 'approved';
            }
            $claim->fill(['status' => $decision, 'approved_days' => $days, 'approved_amount' => $amount, 'decided_at' => now(), 'decided_by' => Auth::id()]);

            if ($amount > 0 && $claim->party === 'client') {
                $claim->variation_order_id = $this->variationFor($claim, $amount)->id;
            }
            if ($amount > 0 && $claim->party === 'subcontractor') {
                $sub = Subcontract::findOrFail($claim->subcontract_id);
                $sub->update(['value' => round((float) $sub->value + $amount, 2)]);
            }
            $claim->save();
            if (filled($notes)) {
                $claim->translations()->updateOrCreate(['locale' => app()->getLocale()], ['title' => $claim->tr('title'), 'decision_notes' => $notes]);
            }

            return $claim;
        });
    }

    /** The approved amount of a client claim: an approved variation order with one lump-sum line, billable in the certificates. */
    private function variationFor(ContractClaim $claim, float $amount): VariationOrder
    {
        $vo = VariationOrder::create([
            'facility_id' => $claim->facility_id,
            'product_id' => $claim->product_id,
            'contract_id' => $claim->contract_id,
            'number' => (int) VariationOrder::where('product_id', $claim->product_id)->max('number') + 1,
            'status' => 'draft',
            'time_impact_days' => 0, // the claim carries its own extension of time
            'created_by' => Auth::id(),
        ]);
        $title = __('مطالبة') . ' ' . $claim->ref . ': ' . $claim->tr('title');
        $vo->translations()->create(['locale' => app()->getLocale(), 'title' => $title, 'reason' => $claim->tr('basis')]);
        $item = BoqItem::create([
            'facility_id' => $claim->facility_id,
            'product_id' => $claim->product_id,
            'variation_order_id' => $vo->id,
            'code' => $claim->ref,
            'unit' => 'ls',
            'quantity' => 1,
            'unit_rate' => $amount,
            'sort' => (int) BoqItem::where('product_id', $claim->product_id)->max('sort') + 1,
        ]);
        $item->translations()->create(['locale' => app()->getLocale(), 'description' => $title]);
        $vo->recalc();
        $vo->update(['status' => 'approved', 'approved_at' => now()]);

        return $vo;
    }

    /** Approved extension of time in days: client side (claims + approved variation orders) or one subcontract. */
    public function extensionDays(Product $project, string $party = 'client', ?int $subcontractId = null): int
    {
        $claims = (int) ContractClaim::where('product_id', $project->id)->where('party', $party)
            ->when($subcontractId, fn ($q) => $q->where('subcontract_id', $subcontractId))
            ->whereIn('status', ['approved', 'partial'])->sum('approved_days');
        $vos = $party === 'client'
            ? (int) VariationOrder::where('product_id', $project->id)->where('status', 'approved')->sum('time_impact_days')
            : 0;

        return $claims + $vos;
    }

    // ================================================================= delay penalties

    public function saveTerms(Product $project, array $data): DelayTerm
    {
        $key = ['facility_id' => $project->facility_id, 'product_id' => $project->id, 'party' => $data['party'],
            'subcontract_id' => $data['party'] === 'subcontractor' ? $data['subcontract_id'] : null];
        $base = $data['party'] === 'subcontractor'
            ? (float) Subcontract::findOrFail($data['subcontract_id'])->value
            : app(ProjectCostService::class)->contractValue($project);

        return DelayTerm::updateOrCreate($key, [
            'contract_id' => $data['party'] === 'client' ? Contract::where('product_id', $project->id)->whereNotIn('status', ['cancelled', 'terminated'])->value('id') : null,
            'completion_date' => $data['completion_date'],
            'actual_completion_date' => $data['actual_completion_date'] ?? null,
            'rate_type' => $data['rate_type'],
            'rate' => $data['rate'],
            'cap_percent' => $data['cap_percent'] ?? 10,
            'base_amount' => round((float) ($data['base_amount'] ?? 0) ?: $base, 2),
        ]);
    }

    /** Delay and penalty of a term as of a date. */
    public function penalty(DelayTerm $term, ?string $asOf = null): array
    {
        $project = Product::findOrFail($term->product_id);
        $eot = $this->extensionDays($project, $term->party, $term->subcontract_id);
        $extended = $term->completion_date->copy()->addDays($eot);
        $end = $term->actual_completion_date ?? Carbon::parse($asOf ?? today());
        $days = max(0, (int) $extended->diffInDays($end, false));
        $daily = $term->rate_type === 'percent' ? (float) $term->base_amount * (float) $term->rate / 100 : (float) $term->rate;
        $cap = (float) $term->base_amount * (float) $term->cap_percent / 100;
        $amount = round(min($days * $daily, $cap), 2);
        $posted = (float) $term->penalties()->sum('amount');

        return [
            'eot_days' => $eot,
            'extended_date' => $extended,
            'delay_days' => $days,
            'daily' => round($daily, 2),
            'cap' => round($cap, 2),
            'capped' => $days * $daily > $cap,
            'amount' => $amount,
            'posted' => round($posted, 2),
            'to_post' => round($amount - $posted, 2),
        ];
    }

    /** Book the penalty to date (the difference from earlier runs). */
    public function applyPenalty(DelayTerm $term, string $asOf): DelayPenalty
    {
        $p = $this->penalty($term, $asOf);
        abort_if(abs($p['to_post']) < 0.01, 422, __('لا يوجد فرق غرامة للترحيل'));

        return \App\Services\JournalService::batch(function () use ($term, $asOf, $p) {
            $run = DelayPenalty::create([
                'facility_id' => $term->facility_id,
                'delay_term_id' => $term->id,
                'as_of_date' => $asOf,
                'delay_days' => $p['delay_days'],
                'amount_to_date' => $p['amount'],
                'amount' => $p['to_post'],
                'created_by' => Auth::id(),
            ]);
            if ($term->party === 'client') {
                ChartOfAccount::ensure($term->facility_id, self::PENALTY_EXPENSE, 'غرامات تأخير على عقود المشاريع', 'Delay penalties on contracts', 'revenue', 'operating_revenue', 'debit');
                [$dr, $cr] = [self::PENALTY_EXPENSE, '1300'];
                $label = __('غرامة تأخير من العميل') . ' — ' . $p['delay_days'] . ' ' . __('يوم');
            } else {
                [$dr, $cr] = ['2100', ContractingLedger::code($term->facility_id, 'subcontract')];
                $label = __('غرامة تأخير على مقاول باطن') . ' — ' . $p['delay_days'] . ' ' . __('يوم');
            }
            if ($run->amount < 0) {
                [$dr, $cr] = [$cr, $dr];
            }
            foreach ([[$dr, 'debit'], [$cr, 'credit']] as [$code, $side]) {
                $account = ChartOfAccount::forCodeOrFail((int) ($term->facility_id), $code);
                AccountingEntry::create([
                    'entry_type' => $side, 'account_id' => $account->id, 'account_type' => $account->account_type,
                    'amount' => abs((float) $run->amount), 'description' => $label,
                    'reference_type' => 'delay_penalty', 'reference_id' => $run->id,
                    'contract_id' => $term->contract_id, 'facility_id' => $term->facility_id, 'entry_date' => $asOf,
                ]);
            }

            return $run;
        });
    }

    // ================================================================= retention release schedule

    /** Retention withheld over the life of the contract (held + already released). */
    public function retentionTotal(int $projectId, string $party, ?int $subcontractId = null): float
    {
        return round((float) PaymentCertificate::where('product_id', $projectId)->where('party', $party)
            ->when($subcontractId, fn ($q) => $q->where('subcontract_id', $subcontractId))
            ->where('status', 'approved')->where('kind', 'progress')->sum('retention_amount'), 2);
    }

    public function addPlan(Product $project, array $data): RetentionReleasePlan
    {
        $sub = $data['party'] === 'subcontractor' ? $data['subcontract_id'] : null;
        $used = (float) RetentionReleasePlan::where('product_id', $project->id)->where('party', $data['party'])
            ->where('subcontract_id', $sub)->sum('percent');
        abort_if($used + (float) $data['percent'] > 100.001, 422, __('مجموع نسب الإفراج يتجاوز 100%') . ' (' . __('المتبقي') . ' ' . (100 - $used) . '%)');

        return RetentionReleasePlan::create([
            'facility_id' => $project->facility_id,
            'product_id' => $project->id,
            'party' => $data['party'],
            'subcontract_id' => $sub,
            'contract_id' => $data['party'] === 'client' ? Contract::where('product_id', $project->id)->whereNotIn('status', ['cancelled', 'terminated'])->value('id') : null,
            'milestone' => $data['milestone'],
            'percent' => $data['percent'],
            'due_date' => $data['due_date'] ?? null,
            'status' => 'planned',
        ]);
    }

    /** Prepare the release certificate of one step (approved afterwards like any certificate). The last step releases all that is left. */
    public function releasePlan(RetentionReleasePlan $plan): PaymentCertificate
    {
        abort_unless($plan->status === 'planned', 422, __('هذه المرحلة مفرج عنها من قبل'));
        $draft = PaymentCertificate::where('product_id', $plan->product_id)->where('party', $plan->party)->where('kind', 'retention_release')
            ->where('status', 'draft')->when($plan->subcontract_id, fn ($q) => $q->where('subcontract_id', $plan->subcontract_id))->exists();
        abort_if($draft, 422, __('يوجد مستخلص إفراج مسودة — اعتمده أو احذفه أولا'));

        return \App\Services\JournalService::batch(function () use ($plan) {
            $project = Product::findOrFail($plan->product_id);
            $plans = RetentionReleasePlan::where('product_id', $plan->product_id)->where('party', $plan->party)
                ->where('subcontract_id', $plan->subcontract_id);
            // The last stage sweeps what is left (rounding), but only when the plan covers the whole retention:
            // a lone 50% stage releases half, not everything.
            $isLast = !(clone $plans)->where('status', 'planned')->whereKeyNot($plan->id)->exists()
                && (float) (clone $plans)->sum('percent') >= 99.99;
            $part = $isLast ? null : $this->retentionTotal($plan->product_id, $plan->party, $plan->subcontract_id) * (float) $plan->percent / 100;
            $cert = $this->contracting->createRetentionRelease(
                $project, $plan->party,
                $plan->party === 'client' ? Contract::find($plan->contract_id) : null,
                $plan->subcontract_id ? Subcontract::find($plan->subcontract_id) : null,
                $part
            );
            abort_unless($cert, 422, __('لا يوجد ضمان محتجز للإفراج عنه'));
            $plan->update(['status' => 'released', 'payment_certificate_id' => $cert->id, 'released_at' => now()]);

            return $cert;
        });
    }

    // ================================================================= subcontractor guarantees

    /** Claim (liquidate) a guarantee held from a subcontractor: the bank pays us. Dr 1200 / Cr 4950. */
    public function claimGuarantee(SubcontractGuarantee $g): void
    {
        abort_unless($g->status === 'held', 422, __('الضمان غير محتفظ به'));
        \App\Services\JournalService::batch(function () use ($g) {
            ChartOfAccount::ensure($g->facility_id, self::SUB_GUARANTEE_INCOME, 'إيرادات تسييل ضمانات مقاولي الباطن', 'Income from claimed subcontractor guarantees', 'revenue', 'other_revenue', 'credit');
            $label = __('تسييل ضمان مقاول باطن') . ' ' . $g->guarantee_number;
            foreach ([['1200', 'debit'], [self::SUB_GUARANTEE_INCOME, 'credit']] as [$code, $side]) {
                $account = ChartOfAccount::forCodeOrFail((int) ($g->facility_id), $code);
                AccountingEntry::create([
                    'entry_type' => $side, 'account_id' => $account->id, 'account_type' => $account->account_type, 'amount' => $g->amount,
                    'description' => $label, 'reference_type' => 'subcontract_guarantee', 'reference_id' => $g->id,
                    'facility_id' => $g->facility_id, 'entry_date' => today(),
                ]);
            }
            $g->update(['status' => 'claimed', 'claimed_at' => now()]);
        });
    }

    // ================================================================= critical path

    /**
     * Critical path of the project schedule. Duration = planned dates of each phase; a phase with
     * predecessors starts when its logic allows (FS: after the predecessor finishes + lag, SS: after it
     * starts + lag), others on their planned start. Float 0 = critical.
     */
    public function criticalPath(Product $project): array
    {
        $phases = ProjectPhase::where('product_id', $project->id)->whereNotNull('start_date')->whereNotNull('end_date')
            ->with('translations')->orderBy('sort')->orderBy('start_date')->get()->keyBy('id');
        if ($phases->isEmpty()) {
            return ['rows' => [], 'finish' => null, 'cycle' => false, 'start' => null];
        }
        $deps = PhaseDependency::whereIn('phase_id', $phases->keys())->whereIn('predecessor_id', $phases->keys())->get();
        $preds = $deps->groupBy('phase_id');
        $succs = $deps->groupBy('predecessor_id');
        $start = $phases->min('start_date')->copy();
        $dur = $phases->map(fn ($p) => $p->start_date->diffInDays($p->end_date) + 1);

        // Topological order (Kahn); a loop means the logic is wrong
        $in = $phases->map(fn ($p, $id) => count($preds[$id] ?? []))->all();
        $queue = array_keys(array_filter($in, fn ($n) => $n === 0));
        $order = [];
        while ($queue) {
            $id = array_shift($queue);
            $order[] = $id;
            foreach ($succs[$id] ?? [] as $d) {
                if (--$in[$d->phase_id] === 0) {
                    $queue[] = $d->phase_id;
                }
            }
        }
        $cycle = count($order) < $phases->count();
        if ($cycle) {
            $order = $phases->keys()->all();
        }

        $es = $ef = [];
        foreach ($order as $id) {
            $own = $start->diffInDays($phases[$id]->start_date);
            $logic = null;
            foreach ($cycle ? [] : ($preds[$id] ?? []) as $d) {
                $v = $d->type === 'SS' ? $es[$d->predecessor_id] + $d->lag_days : $ef[$d->predecessor_id] + $d->lag_days;
                $logic = max($logic ?? $v, $v);
            }
            $es[$id] = $logic === null ? $own : max(0, $logic);
            $ef[$id] = $es[$id] + $dur[$id];
        }
        $finish = max($ef);
        $ls = $lf = [];
        foreach (array_reverse($order) as $id) {
            $limit = $finish;
            foreach ($cycle ? [] : ($succs[$id] ?? []) as $d) {
                $v = $d->type === 'SS' ? $ls[$d->phase_id] - $d->lag_days + $dur[$id] : $ls[$d->phase_id] - $d->lag_days;
                $limit = min($limit, $v);
            }
            $lf[$id] = $limit;
            $ls[$id] = $limit - $dur[$id];
        }

        $boqLinks = PhaseBoqItem::whereIn('phase_id', $phases->keys())->get()->groupBy('phase_id');
        $items = BoqItem::where('product_id', $project->id)->get()->keyBy('id');
        $rows = [];
        foreach ($phases as $id => $p) {
            $linked = ($boqLinks[$id] ?? collect())->pluck('boq_item_id')->filter(fn ($i) => $items->has($i));
            $value = $linked->sum(fn ($i) => (float) $items[$i]->quantity * (float) $items[$i]->unit_rate);
            $done = $linked->sum(fn ($i) => $this->contracting->certifiedQty($items[$i]) * (float) $items[$i]->unit_rate);
            $rows[$id] = [
                'phase' => $p,
                'duration' => $dur[$id],
                'es' => $start->copy()->addDays($es[$id]),
                'ef' => $start->copy()->addDays($ef[$id] - 1),
                'ls' => $start->copy()->addDays($ls[$id]),
                'lf' => $start->copy()->addDays($lf[$id] - 1),
                'float' => $ls[$id] - $es[$id],
                'critical' => !$cycle && $ls[$id] - $es[$id] <= 0,
                'preds' => $preds[$id] ?? collect(),
                'boq' => $linked->values()->all(),
                'boq_progress' => $value > 0 ? (int) round(min(100, abs($done / $value) * 100)) : null,
                'offset' => $es[$id],
            ];
        }

        return ['rows' => $rows, 'finish' => $start->copy()->addDays($finish - 1), 'cycle' => $cycle, 'start' => $start, 'span' => $finish];
    }

    /** Save the predecessors and BOQ lines of a phase; refuse a loop. */
    public function saveLinks(ProjectPhase $phase, array $preds, array $boqIds): void
    {
        \App\Services\JournalService::batch(function () use ($phase, $preds, $boqIds) {
            PhaseDependency::where('phase_id', $phase->id)->delete();
            foreach ($preds as $p) {
                if (empty($p['predecessor_id']) || (int) $p['predecessor_id'] === $phase->id) {
                    continue;
                }
                PhaseDependency::updateOrCreate(['phase_id' => $phase->id, 'predecessor_id' => $p['predecessor_id']], ['type' => in_array($p['type'] ?? 'FS', ['FS', 'SS'], true) ? ($p['type'] ?? 'FS') : 'FS', 'lag_days' => (int) ($p['lag_days'] ?? 0)]);
            }
            PhaseBoqItem::where('phase_id', $phase->id)->delete();
            foreach (array_unique(array_filter($boqIds)) as $b) {
                PhaseBoqItem::create(['phase_id' => $phase->id, 'boq_item_id' => $b]);
            }
            abort_if($this->criticalPath(Product::findOrFail($phase->product_id))['cycle'], 422, __('هذا الربط ينشئ حلقة مغلقة بين المراحل'));
        });
    }

    /** Set each phase's progress from the certified quantities of its BOQ lines. */
    public function syncProgressFromBoq(Product $project): int
    {
        $n = 0;
        foreach ($this->criticalPath($project)['rows'] as $r) {
            if ($r['boq_progress'] !== null && $r['boq_progress'] !== (int) $r['phase']->progress) {
                $r['phase']->update(['progress' => $r['boq_progress']]);
                $n++;
            }
        }

        return $n;
    }
}
