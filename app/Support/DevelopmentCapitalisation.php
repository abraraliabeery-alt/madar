<?php

namespace App\Support;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\ReCost;
use App\Models\ReProject;
use App\Services\RealEstateService;

/**
 * A developer that builds its own project does not spend execution costs, it builds inventory (IAS 2):
 * every project cost (materials, labour, subcontractors, equipment, other direct costs) posted on a
 * project registered for development, while it is still being planned or built, goes to properties
 * under development (1420) on the project's cost centre and is recorded as a capitalised cost of the
 * project, so the units carry it into cost of sales at handover. Costs after completion stay expenses.
 */
class DevelopmentCapitalisation
{
    public const PURPOSES = ['materials', 'labour', 'subcontract', 'equipment', 'other_direct'];

    /** Entries capitalised in this request: spl_object_id => project product id (ReCost is written once the line exists). */
    private static array $pending = [];

    private static array $costAccounts = [];

    /** Called while an entry is being created: moves an execution cost of a development project to 1420. */
    public static function redirect(AccountingEntry $entry): void
    {
        if (!$entry->facility_id || !$entry->account_id || !$entry->cost_center_id) {
            return;
        }
        $facilityId = (int) $entry->facility_id;
        if (in_array($entry->reference_type, ['reversal', 'journal_reversal'], true)) {
            self::followReversal($entry, $facilityId);

            return;
        }
        if (in_array($entry->reference_type, ['re_cost', 're_project', 're_sale'], true)) {
            return;
        }
        if (!ContractingLedger::isContractor($facilityId) || !in_array((int) $entry->account_id, self::costAccountIds($facilityId), true)) {
            return;
        }
        $productId = CostCenter::whereKey($entry->cost_center_id)->value('product_id');
        $project = $productId ? ReProject::where('facility_id', $facilityId)->where('product_id', $productId)->first() : null;
        if (!$project || $project->status === 'completed') {
            return;
        }

        RealEstateService::ensureAccounts($facilityId);
        $wip = ChartOfAccount::forCode($facilityId, RealEstateService::WIP[0]);
        if (!$wip) {
            return;
        }
        $entry->account_id = $wip->id;
        $entry->account_type = $wip->account_type;
        $entry->cost_center_id = $project->cost_center_id ?: $entry->cost_center_id;
        self::$pending[spl_object_id($entry)] = (int) $project->product_id;
    }

    /** Called once the entry is saved: the capitalised cost joins the project's cost list (a credit lowers it). */
    public static function record(AccountingEntry $entry): void
    {
        $key = spl_object_id($entry);
        if (!isset(self::$pending[$key])) {
            return;
        }
        $productId = self::$pending[$key];
        unset(self::$pending[$key]);
        $amount = round((float) $entry->amount, 2) * ($entry->entry_type === 'credit' ? -1 : 1);
        ReCost::create([
            'facility_id' => $entry->facility_id,
            'product_id' => $productId,
            'cost_type' => 'development',
            'amount' => $amount,
            'entry_date' => $entry->entry_date,
            'description' => $entry->description,
            'credit_account' => null,
            'journal_entry_id' => $entry->journal_entry_id,
            'created_by' => $entry->created_by,
        ]);
    }

    /** Reversing a capitalised line takes it off the project's cost list too. */
    private static function followReversal(AccountingEntry $entry, int $facilityId): void
    {
        $journalId = $entry->reference_type === 'reversal'
            ? AccountingEntry::whereKey($entry->reference_id)->value('journal_entry_id')
            : $entry->reference_id;
        $wipId = ChartOfAccount::forCode($facilityId, RealEstateService::WIP[0])?->id;
        if (!$journalId || !$wipId || (int) $entry->account_id !== (int) $wipId) {
            return;
        }
        $productId = ReCost::where('facility_id', $facilityId)->where('journal_entry_id', $journalId)->value('product_id');
        if ($productId) {
            self::$pending[spl_object_id($entry)] = (int) $productId;
        }
    }

    private static function costAccountIds(int $facilityId): array
    {
        return self::$costAccounts[$facilityId] ??= array_values(array_filter(array_map(
            fn ($purpose) => (int) ContractingLedger::accountId($facilityId, $purpose),
            self::PURPOSES
        )));
    }
}
