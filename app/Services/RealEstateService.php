<?php

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\City;
use App\Models\Facility;
use App\Models\Product;
use App\Models\JournalEntry;
use App\Models\ReCollection;
use App\Models\ReCost;
use App\Models\ReEscrowWithdrawal;
use App\Models\ReInstallment;
use App\Models\ReLoan;
use App\Models\ReLoanAccrual;
use App\Models\ReLoanPayment;
use App\Models\ReProject;
use App\Models\ReSale;
use App\Models\ReUnit;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Real-estate development for a Saudi developer:
 *  - Development projects as inventory (IAS 2): land 1410 → properties under development 1420 → completed units 1430,
 *    costs allocated to units by area or by sales value.
 *  - Unit sales (IFRS 15): collections go to the contract liability 2180; revenue 4400 and cost of sales 5810 at handover
 *    (point in time) or over time by completion for off-plan sales (IFRS 15.35(c)); the gap between revenue and collections
 *    is a contract asset 1340 until handover and a buyer receivable 1330 after it.
 *  - Off-plan sales (Wafi): a licence and an escrow account per project; buyer money is collected into escrow and withdrawn
 *    only against consultant-certified progress, with a retention held until completion.
 *  - Project loans: monthly interest, capitalised into 1420 while the project is under construction (IAS 23), otherwise expensed.
 *  - Real Estate Transaction Tax 5% (separate from VAT; residential sales are VAT-exempt): first-home exemption up to
 *    SAR 1,000,000 for Saudi citizens, borne by the buyer (receivable) or by the seller (expense), payable to ZATCA 2195.
 *
 * Every inventory line carries the project's own cost centre, so each project's inventory balance comes from the ledger.
 */
class RealEstateService
{
    public const LAND = ['1410', 'أراض محتفظ بها للتطوير', 'Land held for development', 'asset', 'current_asset', 'debit'];
    public const WIP = ['1420', 'عقارات قيد التطوير', 'Properties under development', 'asset', 'current_asset', 'debit'];
    public const FINISHED = ['1430', 'وحدات عقارية جاهزة للبيع', 'Completed properties held for sale', 'asset', 'current_asset', 'debit'];
    public const BUYER_AR = ['1330', 'ذمم مشتري الوحدات العقارية', 'Property buyers receivable', 'asset', 'current_asset', 'debit'];
    public const CONTRACT_ASSET = ['1340', 'أصول عقود بيع على الخارطة', 'Off-plan contract assets', 'asset', 'current_asset', 'debit'];
    public const CONTRACT_LIABILITY = ['2180', 'دفعات مقدمة من مشتري الوحدات (التزامات عقود)', 'Buyer advances (contract liabilities)', 'liability', 'current_liability', 'credit'];
    public const ACCRUED_INTEREST = ['2190', 'فوائد تمويل مستحقة', 'Accrued finance charges', 'liability', 'current_liability', 'credit'];
    public const RETT_PAYABLE = ['2195', 'ضريبة التصرفات العقارية المستحقة', 'Real estate transaction tax payable', 'liability', 'current_liability', 'credit'];
    public const LOANS = ['2510', 'قروض تمويل المشاريع', 'Project finance loans', 'liability', 'long_term_liability', 'credit'];
    public const REVENUE = ['4400', 'إيرادات بيع وحدات عقارية', 'Revenue from property sales', 'revenue', 'operating_revenue', 'credit'];
    public const COST_OF_SALES = ['5810', 'تكلفة الوحدات العقارية المباعة', 'Cost of properties sold', 'expense', 'cost_of_sales', 'debit'];
    public const FINANCE_COST = ['5670', 'تكاليف تمويل', 'Finance costs', 'expense', 'operating_expense', 'debit'];
    public const CANCELLATION_INCOME = ['4960', 'إيرادات غرامات إلغاء عقود بيع الوحدات', 'Unit sale cancellation charges', 'revenue', 'other_revenue', 'credit'];
    public const RETT_REFUND_CLAIM = ['1360', 'ضريبة تصرفات عقارية مستردة من الهيئة', 'Real estate transaction tax refundable', 'asset', 'current_asset', 'debit'];
    public const RETT_EXPENSE = ['5680', 'ضريبة تصرفات عقارية يتحملها البائع', 'Real estate transaction tax borne by seller', 'expense', 'operating_expense', 'debit'];

    public const BANK = '1200';
    public const SUPPLIERS = '2100';

    public const RETT_RATE = 5.0;
    /** First-home exemption: the state bears the tax on the first SAR 1,000,000 for a Saudi citizen's first home. */
    public const FIRST_HOME_EXEMPTION = 1000000.0;

    public static function ensureAccounts(int $facilityId): void
    {
        foreach ([self::LAND, self::WIP, self::FINISHED, self::BUYER_AR, self::CONTRACT_ASSET, self::CONTRACT_LIABILITY, self::ACCRUED_INTEREST,
            self::RETT_PAYABLE, self::LOANS, self::REVENUE, self::COST_OF_SALES, self::FINANCE_COST, self::RETT_EXPENSE] as $a) {
            ChartOfAccount::ensure($facilityId, ...$a);
        }
    }

    // ───────────────────────── Projects, units and costs ─────────────────────────


    public function createProject(int $facilityId, array $data): ReProject
    {
        self::ensureAccounts($facilityId);
        if (!empty($data['is_off_plan']) && blank($data['wafi_license_number'] ?? null)) {
            throw new \DomainException(__('البيع على الخارطة يتطلب رقم ترخيص وافي'));
        }

        return DB::transaction(function () use ($facilityId, $data) {
            // The project is a product of the facility: an existing one, or a new one in the development-project category
            if (!empty($data['product_id'])) {
                $product = Product::where('facility_id', $facilityId)->findOrFail($data['product_id']);
                if (ReProject::where('product_id', $product->id)->exists()) {
                    throw new \DomainException(__('هذا المنتج مسجل مسبقا كمشروع تطوير'));
                }
            } else {
                $cityId = $data['city_id'] ?? Facility::whereKey($facilityId)->value('city_id') ?? City::where('is_active', true)->value('id');
                if (!$cityId) {
                    throw new \DomainException(__('حدد مدينة المشروع'));
                }
                $category = RealEstateCatalog::category(RealEstateCatalog::PROJECT);
                \App\Support\LifecycleStages::ensure($category, 'development');
                $product = new Product();
                $product->forceFill([
                    'facility_id' => $facilityId, 'owner_user_id' => Auth::id(), 'category_id' => $category->id,
                    'lifecycle_stage_id' => \App\Support\LifecycleStages::defaultStageId($category),
                    'city_id' => $cityId, 'is_active' => true,
                    'level_id' => \App\Support\NodeLevels::projectLevel($facilityId)?->id,
                ])->save();
                RealEstateCatalog::setTitle($product, $data['name'] ?? $data['code'], $data['description'] ?? null);
            }
            RealEstateCatalog::set($product, RealEstateCatalog::PROJECT, array_intersect_key($data, RealEstateCatalog::PROJECT_ATTRIBUTES));

            $project = ReProject::create([
                'facility_id' => $facilityId,
                'product_id' => $product->id,
                'code' => $data['code'],
                'status' => 'planning',
                'revenue_method' => $data['revenue_method'] ?? (!empty($data['is_off_plan']) ? 'over_time' : 'point_in_time'),
                'allocation_basis' => $data['allocation_basis'] ?? 'area',
                'estimated_total_cost' => $data['estimated_total_cost'] ?? 0,
                'is_off_plan' => !empty($data['is_off_plan']),
                'escrow_retention_percent' => $data['escrow_retention_percent'] ?? 10,
                'created_by' => Auth::id(),
            ]);
            $project->cost_center_id = CostCenterService::forProject($product)->id;

            if ($project->is_off_plan) {
                $code = '117' . str_pad((string) $project->id, 3, '0', STR_PAD_LEFT);
                ChartOfAccount::ensure($facilityId, $code, 'حساب ضمان وافي - ' . $project->code, 'Wafi escrow - ' . $project->code, 'asset', 'current_asset', 'debit');
                $project->escrow_account_code = $code;
            }
            $project->save();

            // An existing project brings its tree: every node already at a sellable level becomes a unit in the books
            if (!empty($data['product_id'])) {
                $sellable = \App\Models\NodeLevel::forFacility($facilityId)->where('is_sellable', true)->pluck('id');
                $unitIds = Product::whereIn('id', $product->descendantIds())->whereIn('level_id', $sellable)->pluck('id');
                // Units added before the project was registered get the unit category (its fields: area, price, type)
                RealEstateCatalog::attributeIds(RealEstateCatalog::UNIT);
                Product::whereIn('id', $unitIds)->whereNull('category_id')->update(['category_id' => RealEstateCatalog::category(RealEstateCatalog::UNIT)->id]);
                $unitIds->each(fn ($id) => ReUnit::firstOrCreate(['product_id' => $product->id, 'unit_product_id' => $id], ['facility_id' => $facilityId]));
            }

            return $project;
        });
    }

    /** Update the project's descriptive fields (attributes) — the financial profile changes only through its operations. */
    public function updateDetails(ReProject $project, array $data): ReProject
    {
        if ($project->is_off_plan && array_key_exists('wafi_license_number', $data) && blank($data['wafi_license_number'])) {
            throw new \DomainException(__('البيع على الخارطة يتطلب رقم ترخيص وافي'));
        }
        if (!empty($data['name'])) {
            RealEstateCatalog::setTitle($project->product, $data['name'], $data['description'] ?? $project->product->description);
        }
        RealEstateCatalog::set($project->product, RealEstateCatalog::PROJECT, array_intersect_key($data, RealEstateCatalog::PROJECT_ATTRIBUTES));

        return $project->refresh();
    }

    /**
     * Units are nodes of the project's tree at a sellable level of the company. They go under $parentNodeId (the project
     * itself or any node of it: a building, a floor...), or under each row's parent_id. A row still carrying the old
     * text "building" goes under a node of that name (created at the level between project and units).
     * Each row: unit_number, area, price (listed), unit_type?, plus any other field key of the unit category.
     * The finance row always points at the project (re_units.product_id = root), so costs spread over every unit.
     */
    /**
     * Prices the project's available units in one go: a price per m² (area × rate) or a change in percent of the current price.
     * Units already reserved, sold or handed over keep their price. Optional: only the units under one node of the tree.
     */
    public function repriceUnits(ReProject $project, string $method, float $value, ?int $underNodeId = null): int
    {
        if (!in_array($method, ['per_m2', 'percent'], true) || ($method === 'per_m2' && $value <= 0) || ($method === 'percent' && $value <= -100)) {
            throw new \DomainException(__('طريقة التسعير أو القيمة غير صحيحة'));
        }
        $n = 0;
        foreach (ReUnit::with('unitProduct')->where('product_id', $project->product_id)->where('status', 'available')->get() as $unit) {
            if ($underNodeId && $underNodeId !== (int) $project->product_id && !$this->isUnder($unit->unit_product_id, $underNodeId)) {
                continue;
            }
            $price = $method === 'per_m2' ? $unit->area * $value : $unit->price * (1 + $value / 100);
            if ($price <= 0 || !$unit->unitProduct) {
                continue;
            }
            RealEstateCatalog::set($unit->unitProduct, RealEstateCatalog::UNIT, ['listed_price' => round($price, 2)]);
            $n++;
        }

        return $n;
    }

    private function isUnder(int $productId, int $nodeId): bool
    {
        for ($depth = 0; $depth < 20 && $productId; $depth++) {
            $productId = (int) Product::whereKey($productId)->value('parent_id');
            if ($productId === $nodeId) {
                return true;
            }
        }

        return false;
    }

    public function addUnits(ReProject $project, array $units, ?int $parentNodeId = null): int
    {
        $n = 0;
        DB::transaction(function () use ($project, $units, $parentNodeId, &$n) {
            $root = $project->product;
            $categoryId = RealEstateCatalog::category(RealEstateCatalog::UNIT)->id;
            $inProject = null;
            foreach ($units as $u) {
                if (blank($u['unit_number'] ?? null) || (float) ($u['area'] ?? 0) <= 0 || (float) ($u['price'] ?? 0) <= 0) {
                    throw new \DomainException(__('كل وحدة تحتاج رقما ومساحة وسعرا أكبر من صفر'));
                }
                $parentId = (int) ($u['parent_id'] ?? $parentNodeId ?? 0);
                $title = (string) $u['unit_number'];
                if ($parentId && $parentId !== $root->id) {
                    $inProject ??= array_flip($root->descendantIds());
                    $parent = isset($inProject[$parentId]) ? Product::where('facility_id', $project->facility_id)->find($parentId) : null;
                    if (!$parent) {
                        throw new \DomainException(__('المكان المختار ليس من هذا المشروع'));
                    }
                } elseif (filled($u['building'] ?? null)) {
                    $parent = \App\Support\NodeLevels::ensureChildNode($root, \App\Support\NodeLevels::intermediateLevel((int) $project->facility_id), trim((string) $u['building']));
                    $title = $u['building'] . '-' . $u['unit_number'];
                } else {
                    $parent = $root;
                }
                $level = $this->unitLevel($parent);
                if (Product::where('parent_id', $parent->id)->whereHas('translations', fn ($q) => $q->where('title', $title))->exists()) {
                    throw new \DomainException(__('الوحدة مكررة في المشروع') . ': ' . $title);
                }
                $unit = new Product();
                $unit->forceFill([
                    'facility_id' => $project->facility_id, 'owner_user_id' => $root->owner_user_id ?? Auth::id(), 'parent_id' => $parent->id,
                    'level_id' => $level?->id, 'category_id' => $categoryId, 'city_id' => $root->city_id, 'is_active' => true,
                ])->save();
                RealEstateCatalog::setTitle($unit, $title);
                RealEstateCatalog::set($unit, RealEstateCatalog::UNIT, ['listed_price' => $u['price'], 'unit_type' => $u['unit_type'] ?? 'residential']
                    + array_intersect_key($u, RealEstateCatalog::UNIT_ATTRIBUTES));
                ReUnit::create(['facility_id' => $project->facility_id, 'product_id' => $project->product_id, 'unit_product_id' => $unit->id]);
                $n++;
            }
        });

        return $n;
    }

    /** The sellable level a unit takes under $parent; refused when the company's tree has none there. */
    protected function unitLevel(Product $parent): ?\App\Models\NodeLevel
    {
        $level = \App\Support\NodeLevels::sellableChildLevelsOf($parent)->first();
        if ($level) {
            return $level;
        }
        $parentLevel = \App\Support\NodeLevels::effectiveLevel($parent);
        if ($parentLevel && \App\Models\NodeLevel::forFacility($parentLevel->facility_id)->where('is_sellable', true)->exists()) {
            throw new \DomainException(__('ما يمكن إضافة وحدات للبيع تحت :level. عدل الترتيب من شاشة مستويات المشاريع.', ['level' => $parentLevel->getTranslatedName()]));
        }

        return null;
    }

    /**
     * Register an existing node of the project (at a sellable level) as a unit in the books. Used when a unit is added
     * from the project tree instead of the units form.
     */
    public function registerUnit(ReProject $project, Product $node): ReUnit
    {
        if ((int) $node->facility_id !== (int) $project->facility_id || !in_array($node->id, $project->product->descendantIds(), true)) {
            throw new \DomainException(__('المكان المختار ليس من هذا المشروع'));
        }

        return ReUnit::firstOrCreate(
            ['product_id' => $project->product_id, 'unit_product_id' => $node->id],
            ['facility_id' => $project->facility_id]
        );
    }

    /** Under IFRS for SMEs borrowing costs are always expensed (section 25.2); under full IFRS they follow IAS 23. */
    public static function expensesBorrowingCosts(int $facilityId): bool
    {
        return (bool) \App\Models\Facility::find($facilityId)?->isSmeFramework();
    }

    /** Capitalise a cost: land goes to 1410 until construction starts, everything else to 1420. */
    public function addCost(ReProject $project, string $type, float $amount, $date, ?string $creditAccount = null, ?string $description = null): ReCost
    {
        if (!in_array($type, ['land', 'development', 'borrowing', 'other'], true) || $amount <= 0) {
            throw new \DomainException(__('نوع التكلفة أو مبلغها غير صحيح'));
        }
        if ($project->status === 'completed' && $type !== 'other') {
            throw new \DomainException(__('المشروع مكتمل؛ لا ترسمل عليه تكاليف تطوير جديدة'));
        }
        if ($type === 'borrowing' && self::expensesBorrowingCosts((int) $project->facility_id)) {
            throw new \DomainException(__('الشركة تطبق معيار المنشآت الصغيرة والمتوسطة: تكاليف الاقتراض مصروف ولا ترسمل على المشروع (القسم 25). سجلها كمصروف تمويل.'));
        }
        $debit = ($type === 'land' && $project->status === 'planning') ? self::LAND[0] : self::WIP[0];
        $credit = $creditAccount ?: self::SUPPLIERS;
        $desc = $description ?: (ReCost::typeLabels()[$type] . ' - ' . $project->code);

        return JournalService::batch(function () use ($project, $type, $amount, $date, $credit, $desc, $debit) {
            $cost = ReCost::create([
                'facility_id' => $project->facility_id, 'product_id' => $project->product_id, 'cost_type' => $type, 'amount' => round($amount, 2),
                'entry_date' => Carbon::parse($date)->toDateString(), 'description' => $desc, 'credit_account' => $credit, 'created_by' => Auth::id(),
            ]);
            $journal = JournalService::postLines($project->facility_id, $date, $desc, [
                ['account_code' => $debit, 'debit' => $amount, 'cost_center_id' => $project->cost_center_id],
                ['account_code' => $credit, 'credit' => $amount],
            ], ['reference_type' => 're_cost', 'reference_id' => $cost->id, 'source' => 'real_estate', 'cost_center_id' => $project->cost_center_id]);
            $cost->update(['journal_entry_id' => $journal->id]);

            return $cost;
        });
    }

    /** Start construction: the land joins the development cost (1410 → 1420). */
    public function startConstruction(ReProject $project, $date): ReProject
    {
        if ($project->status !== 'planning') {
            throw new \DomainException(__('المشروع ليس في مرحلة التخطيط'));
        }
        JournalService::batch(function () use ($project, $date) {
            $land = $this->inventoryBalance($project, self::LAND[0]);
            if ($land > 0) {
                JournalService::postLines($project->facility_id, $date, __('تحويل الأرض إلى عقارات قيد التطوير') . ' - ' . $project->code, [
                    ['account_code' => self::WIP[0], 'debit' => $land, 'cost_center_id' => $project->cost_center_id],
                    ['account_code' => self::LAND[0], 'credit' => $land, 'cost_center_id' => $project->cost_center_id],
                ], ['reference_type' => 're_project', 'reference_id' => $project->id, 'source' => 'real_estate']);
            }
            $project->update(['status' => 'under_construction']);
            $this->syncProjectStage($project);
        });

        return $project->refresh();
    }

    /** Balance of an inventory account for this project only (through its cost centre). */
    public function inventoryBalance(ReProject $project, string $code): float
    {
        $row = AccountingEntry::query()
            ->join('chart_of_accounts as a', 'a.id', '=', 'accounting_entries.account_id')
            ->where('accounting_entries.facility_id', $project->facility_id)
            ->where('a.account_code', \App\Support\PostingAccounts::code((int) $project->facility_id, $code))
            ->where('accounting_entries.cost_center_id', $project->cost_center_id)
            ->selectRaw("COALESCE(SUM(CASE WHEN accounting_entries.entry_type='debit' THEN accounting_entries.amount ELSE -accounting_entries.amount END),0) as bal")
            ->first();

        return round((float) $row->bal, 2);
    }

    public function totalCost(ReProject $project): float
    {
        return round((float) ReCost::where('product_id', $project->product_id)->sum('amount'), 2);
    }

    /** Spread the project's capitalised cost (or the estimate, whichever is higher) over its units by area or by value. */
    public function allocate(ReProject $project, ?float $total = null): void
    {
        $units = ReUnit::with('unitProduct.attributes')->where('product_id', $project->product_id)->get();
        $total ??= max($this->totalCost($project), (float) $project->estimated_total_cost);
        $weights = $this->weights($project, $units);
        $remaining = round($total, 2);
        foreach ($units->values() as $i => $u) {
            $share = $i === $units->count() - 1 ? $remaining : round($total * $weights[$u->unit_product_id], 2);
            $remaining = round($remaining - $share, 2);
            $u->update(['allocated_cost' => $share]);
        }
    }

    /** unit_id => share (sums to 1). */
    public function weights(ReProject $project, $units = null): array
    {
        $units ??= ReUnit::with('unitProduct.attributes')->where('product_id', $project->product_id)->get();
        $field = $project->allocation_basis === 'value' ? 'price' : 'area';
        $sum = (float) $units->sum($field);
        $out = [];
        foreach ($units as $u) {
            $out[$u->unit_product_id] = $sum > 0 ? (float) $u->{$field} / $sum : 0;
        }

        return $out;
    }

    /** Completion (IAS 2): final allocation, over-time sales brought to 100%, and the project's WIP moved to completed units. */
    public function complete(ReProject $project, $date): ReProject
    {
        if ($project->status === 'completed') {
            throw new \DomainException(__('المشروع مكتمل مسبقا'));
        }
        JournalService::batch(function () use ($project, $date) {
            $this->allocate($project, $this->totalCost($project));
            $this->recognizeProgress($project, $date, 100);
            $amount = round($this->inventoryBalance($project, self::WIP[0]) + $this->inventoryBalance($project, self::LAND[0]), 2);
            if ($amount > 0) {
                $lines = [['account_code' => self::FINISHED[0], 'debit' => $amount, 'cost_center_id' => $project->cost_center_id]];
                foreach ([self::WIP[0], self::LAND[0]] as $code) {
                    $bal = $this->inventoryBalance($project, $code);
                    if ($bal > 0) {
                        $lines[] = ['account_code' => $code, 'credit' => $bal, 'cost_center_id' => $project->cost_center_id];
                    }
                }
                JournalService::postLines($project->facility_id, $date, __('إكمال المشروع وتحويله إلى وحدات جاهزة') . ' - ' . $project->code, $lines,
                    ['reference_type' => 're_project', 'reference_id' => $project->id, 'source' => 'real_estate']);
            }
            $project->update(['status' => 'completed', 'completion_percent' => 100, 'completed_at' => Carbon::parse($date)->toDateString(),
                'transferred_to_finished' => round((float) $project->transferred_to_finished + max(0, $amount), 2)]);
            $this->syncProjectStage($project);
        });

        return $project->refresh();
    }

    /**
     * Keep the project's lifecycle stage in step with its development status: construction start moves it to
     * "execution", completion to "handover". Forward only, so a stage the team already moved past is kept.
     */
    public function syncProjectStage(ReProject $project): void
    {
        $key = ['under_construction' => 'execution', 'completed' => 'handover'][$project->status] ?? null;
        $product = $key ? \App\Models\Product::find($project->product_id) : null;
        if (!$product || !$product->category_id) {
            return;
        }
        $stages = \App\Models\CategoryProductLifecycleStage::where('category_id', $product->category_id)->orderBy('order')->get();
        $target = $stages->firstWhere('key', $key);
        $current = $stages->firstWhere('id', $product->lifecycle_stage_id);
        if ($target && (!$current || $current->order < $target->order)) {
            $product->update(['lifecycle_stage_id' => $target->id, 'stage_entered_at' => now()]);
        }
    }

    // ───────────────────────── Sales and collections ─────────────────────────

    /**
     * Reserve or contract a unit. $data: unit_id, buyer_name, buyer_id_number?, buyer_phone?, buyer_is_citizen, first_home, sale_date,
     * price?, down_payment, rett_borne_by (buyer|seller), installments: [[due_date, amount], ...] or installments_count + every_months,
     * reserve_only?, collect_account?.
     */
    public function createSale(ReProject $project, array $data): ReSale
    {
        $unit = ReUnit::where('product_id', $project->product_id)->where('unit_product_id', $data['unit_id'])->firstOrFail();
        if ($unit->status !== 'available') {
            throw new \DomainException(__('الوحدة غير متاحة للبيع'));
        }
        if ($project->is_off_plan && blank($project->wafi_license_number)) {
            throw new \DomainException(__('لا يجوز البيع على الخارطة دون ترخيص وافي'));
        }
        $price = round((float) ($data['price'] ?? $unit->price), 2);
        $down = round((float) ($data['down_payment'] ?? 0), 2);
        if ($price <= 0 || $down < 0 || $down > $price) {
            throw new \DomainException(__('السعر أو الدفعة المقدمة غير صحيحة'));
        }
        $saleDate = Carbon::parse($data['sale_date'] ?? now())->startOfDay();
        $plan = $this->installmentPlan($price, $down, $saleDate, $data);

        return JournalService::batch(function () use ($project, $unit, $data, $price, $down, $saleDate, $plan) {
            $seq = ReSale::where('facility_id', $project->facility_id)->count() + 1;
            $sale = ReSale::create([
                'facility_id' => $project->facility_id, 'product_id' => $project->product_id, 'unit_product_id' => $unit->unit_product_id,
                'contract_number' => $data['contract_number'] ?? ('RS-' . $saleDate->year . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)),
                'buyer_user_id' => $data['buyer_user_id'] ?? null, 'buyer_name' => $data['buyer_name'], 'buyer_id_number' => $data['buyer_id_number'] ?? null, 'buyer_phone' => $data['buyer_phone'] ?? null,
                'buyer_is_citizen' => (bool) ($data['buyer_is_citizen'] ?? true), 'first_home' => (bool) ($data['first_home'] ?? false),
                'sale_date' => $saleDate->toDateString(), 'price' => $price, 'down_payment' => $down, 'status' => 'reserved',
                'revenue_method' => $data['revenue_method'] ?? $project->revenue_method,
                'rett_rate' => self::RETT_RATE, 'rett_borne_by' => ($data['rett_borne_by'] ?? 'buyer') === 'seller' ? 'seller' : 'buyer',
                'created_by' => Auth::id(),
            ]);
            foreach ($plan as $i => $row) {
                [$due, $amount] = $row;
                $atPercent = $row[2] ?? null;
                $reached = $atPercent !== null && $atPercent <= (float) $project->certified_percent;
                if ($reached && $due > $saleDate->toDateString()) {
                    $due = $saleDate->toDateString();
                }
                ReInstallment::create([
                    're_sale_id' => $sale->id, 'seq' => $i, 'due_date' => $due, 'amount' => $amount, 'due_at_percent' => $atPercent,
                    // A stage the project has already reached is due from the sale itself
                    'stage_reached_at' => $reached ? $saleDate->toDateString() : null,
                ]);
            }
            $unit->update(['status' => 'reserved']);
            if (empty($data['reserve_only'])) {
                $this->confirm($sale, $saleDate);
            }
            if ($down > 0) {
                $this->collect($sale->refresh(), $down, $saleDate, 'price', $data['collect_account'] ?? null, __('دفعة مقدمة'));
            }

            return $sale->refresh();
        });
    }

    /** Down payment is instalment 0; the rest is either given or split evenly. Total must equal the price. */
    protected function installmentPlan(float $price, float $down, Carbon $saleDate, array $data): array
    {
        $plan = $down > 0 ? [[$saleDate->toDateString(), $down]] : [];
        $rest = round($price - $down, 2);
        if (!empty($data['milestones'])) {
            // Payments tied to construction stages: each row is a share of the balance after the down payment, with its expected date
            $rows = array_values(array_filter($data['milestones'], fn ($r) => (float) ($r['percent'] ?? 0) > 0));
            if ($rest <= 0 || !$rows || abs(array_sum(array_map(fn ($r) => (float) $r['percent'], $rows)) - 100) > 0.009) {
                throw new \DomainException(__('مجموع نسب الدفعات حسب المراحل يجب أن يكون 100% من المبلغ بعد الدفعة المقدمة'));
            }
            $allocated = 0.0;
            foreach ($rows as $i => $row) {
                $amount = $i === count($rows) - 1 ? round($rest - $allocated, 2) : round($rest * (float) $row['percent'] / 100, 2);
                $allocated += $amount;
                $atPercent = isset($row['at_percent']) && $row['at_percent'] !== '' ? round(min(100, max(0, (float) $row['at_percent'])), 2) : null;
                $plan[] = [Carbon::parse($row['due_date'] ?? $saleDate)->toDateString(), $amount, $atPercent];
            }
        } elseif (!empty($data['installments'])) {
            foreach ($data['installments'] as $row) {
                if ((float) ($row['amount'] ?? 0) > 0) {
                    $plan[] = [Carbon::parse($row['due_date'])->toDateString(), round((float) $row['amount'], 2)];
                }
            }
        } elseif ($rest > 0) {
            $n = max(1, (int) ($data['installments_count'] ?? 1));
            $every = max(1, (int) ($data['every_months'] ?? 1));
            $each = floor($rest / $n * 100) / 100;
            for ($i = 1; $i <= $n; $i++) {
                $plan[] = [$saleDate->copy()->addMonthsNoOverflow($i * $every)->toDateString(), $i === $n ? round($rest - $each * ($n - 1), 2) : $each];
            }
        }
        if (abs(array_sum(array_column($plan, 1)) - $price) > 0.009) {
            throw new \DomainException(__('مجموع الأقساط والدفعة المقدمة لا يساوي سعر الوحدة'));
        }

        return $plan;
    }

    /** Sign the contract: the unit is sold and the Real Estate Transaction Tax is due. */
    public function confirm(ReSale $sale, $date = null): ReSale
    {
        if ($sale->status !== 'reserved') {
            throw new \DomainException(__('العقد ليس في حالة حجز'));
        }
        $date = Carbon::parse($date ?? now())->toDateString();
        [$exemption, $rett] = self::rett((float) $sale->price, (bool) $sale->first_home, (bool) $sale->buyer_is_citizen);

        JournalService::batch(function () use ($sale, $date, $exemption, $rett) {
            $sale->update(['status' => 'contracted', 'rett_exemption' => $exemption, 'rett_amount' => $rett]);
            $sale->unit->update(['status' => 'sold']);
            if ($rett > 0) {
                $debit = $sale->rett_borne_by === 'seller' ? self::RETT_EXPENSE[0] : self::BUYER_AR[0];
                JournalService::postLines($sale->facility_id, $date, __('ضريبة التصرفات العقارية') . ' - ' . $sale->contract_number, [
                    ['account_code' => $debit, 'debit' => $rett, 'cost_center_id' => $sale->project->cost_center_id],
                    ['account_code' => self::RETT_PAYABLE[0], 'credit' => $rett],
                ], ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
            }
        });

        return $sale->refresh();
    }

    /** [exemption, tax] for a sale price. */
    public static function rett(float $price, bool $firstHome, bool $citizen): array
    {
        $exemption = ($firstHome && $citizen) ? min($price, self::FIRST_HOME_EXEMPTION) : 0.0;

        return [round($exemption, 2), round(max(0, $price - $exemption) * self::RETT_RATE / 100, 2)];
    }

    /**
     * Collect from the buyer. kind 'price' → escrow (off-plan, required) or bank; kind 'rett' → the tax the buyer bears.
     */
    public function collect(ReSale $sale, float $amount, $date, string $kind = 'price', ?string $account = null, ?string $reference = null): ReCollection
    {
        $amount = round($amount, 2);
        $project = $sale->project;
        if ($amount <= 0 || $sale->status === 'cancelled') {
            throw new \DomainException(__('مبلغ التحصيل غير صحيح'));
        }
        if ($kind === 'rett') {
            $due = $sale->rett_borne_by === 'buyer' ? round((float) $sale->rett_amount - (float) $sale->collections()->where('kind', 'rett')->sum('amount'), 2) : 0;
            if ($amount > $due + 0.009) {
                throw new \DomainException(__('المبلغ أكبر من ضريبة التصرفات المستحقة على المشتري'));
            }
            $account ??= self::BANK;
        } else {
            if ($amount > $sale->outstanding + 0.009) {
                throw new \DomainException(__('المبلغ أكبر من المتبقي من سعر الوحدة'));
            }
            if ($project->is_off_plan) {
                if ($account && $account !== $project->escrow_account_code) {
                    throw new \DomainException(__('متحصلات البيع على الخارطة تودع في حساب الضمان للمشروع فقط (وافي)'));
                }
                $account = $project->escrow_account_code;
            }
            $account ??= self::BANK;
        }
        $date = Carbon::parse($date)->toDateString();

        return JournalService::batch(function () use ($sale, $project, $amount, $date, $kind, $account, $reference) {
            $collection = ReCollection::create([
                'facility_id' => $sale->facility_id, 're_sale_id' => $sale->id, 'kind' => $kind, 'collection_date' => $date, 'amount' => $amount,
                'account_code' => $account, 'reference' => $reference, 'created_by' => Auth::id(),
            ]);
            $desc = ($kind === 'rett' ? __('تحصيل ضريبة التصرفات') : __('تحصيل من مشتري')) . ' - ' . $sale->contract_number;
            if ($kind === 'rett') {
                $lines = [['account_code' => $account, 'debit' => $amount], ['account_code' => self::BUYER_AR[0], 'credit' => $amount]];
            } else {
                $lines = array_merge([['account_code' => $account, 'debit' => $amount]],
                    $this->positionLines($sale, (float) $sale->collected + $amount, (float) $sale->revenue_recognized));
                $sale->update(['collected' => round((float) $sale->collected + $amount, 2)]);
                $this->applyToInstallments($sale, $amount);
            }
            $journal = JournalService::postLines($sale->facility_id, $date, $desc, $lines,
                ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate', 'cost_center_id' => $project->cost_center_id]);
            $collection->update(['journal_entry_id' => $journal->id]);

            return $collection;
        });
    }

    protected function applyToInstallments(ReSale $sale, float $amount): void
    {
        foreach (ReInstallment::where('re_sale_id', $sale->id)->whereColumn('paid_amount', '<', 'amount')->orderBy('seq')->get() as $inst) {
            if ($amount <= 0) {
                break;
            }
            $pay = min($amount, round((float) $inst->amount - (float) $inst->paid_amount, 2));
            $paid = round((float) $inst->paid_amount + $pay, 2);
            $inst->update(['paid_amount' => $paid, 'status' => $paid >= (float) $inst->amount ? 'paid' : 'partial']);
            $amount = round($amount - $pay, 2);
        }
    }

    /**
     * Lines that move the sale's position from (collected, revenue) as booked to the new figures.
     * Net = collected − revenue: positive is a contract liability (2180); negative is a contract asset (1340) before handover
     * and a buyer receivable (1330) after it.
     */
    protected function positionLines(ReSale $sale, float $newCollected, float $newRevenue): array
    {
        $assetCode = $sale->status === 'handed_over' ? self::BUYER_AR[0] : self::CONTRACT_ASSET[0];
        $oldNet = round((float) $sale->collected - (float) $sale->revenue_recognized, 2);
        $newNet = round($newCollected - $newRevenue, 2);
        $dLiab = round(max(0, $newNet) - max(0, $oldNet), 2);
        $dAsset = round(max(0, -$newNet) - max(0, -$oldNet), 2);
        $lines = [];
        if ($dLiab != 0) {
            $lines[] = ['account_code' => self::CONTRACT_LIABILITY[0], $dLiab > 0 ? 'credit' : 'debit' => abs($dLiab)];
        }
        if ($dAsset != 0) {
            $lines[] = ['account_code' => $assetCode, $dAsset > 0 ? 'debit' : 'credit' => abs($dAsset)];
        }

        return $lines;
    }

    /**
     * Over-time revenue (IFRS 15.35(c), input method): revenue = price × completion, cost = unit's share of estimated cost × completion.
     * $percent: given (e.g. the consultant's certificate) or measured as development cost incurred over estimated development cost.
     */
    public function recognizeProgress(ReProject $project, $date, ?float $percent = null): float
    {
        $percent ??= $this->measuredCompletion($project);
        $percent = round(min(100, max(0, $percent)), 2);
        $estimate = max($this->totalCost($project), (float) $project->estimated_total_cost);
        $weights = $this->weights($project);

        JournalService::batch(function () use ($project, $date, $percent, $estimate, $weights) {
            $project->update(['completion_percent' => $percent]);
            $sales = ReSale::where('product_id', $project->product_id)->where('revenue_method', 'over_time')->where('status', 'contracted')->get();
            foreach ($sales as $sale) {
                $unitCost = $percent >= 100 && (float) $sale->unit->allocated_cost > 0 ? (float) $sale->unit->allocated_cost : $estimate * ($weights[$sale->unit_product_id] ?? 0);
                $this->recognize($sale, $date, round((float) $sale->price * $percent / 100, 2), round($unitCost * $percent / 100, 2),
                    __('إثبات إيراد بنسبة الإنجاز') . ' ' . $percent . '% - ' . $sale->contract_number);
            }
        });

        return $percent;
    }

    public function measuredCompletion(ReProject $project): float
    {
        $land = (float) ReCost::where('product_id', $project->product_id)->where('cost_type', 'land')->sum('amount');
        $dev = $this->totalCost($project) - $land;
        $base = (float) $project->estimated_total_cost - $land;
        if ($base <= 0) {
            return (float) $project->certified_percent;
        }

        return round(min(100, $dev / $base * 100), 2);
    }

    /** Bring a sale's cumulative revenue and cost of sales to the targets. */
    protected function recognize(ReSale $sale, $date, float $targetRevenue, float $targetCost, string $desc): void
    {
        $dRev = round($targetRevenue - (float) $sale->revenue_recognized, 2);
        $dCost = round($targetCost - (float) $sale->cost_recognized, 2);
        if ($dRev == 0 && $dCost == 0) {
            return;
        }
        $project = $sale->project;
        $cc = $project->cost_center_id;
        $lines = [];
        if ($dRev != 0) {
            $lines[] = ['account_code' => self::REVENUE[0], $dRev > 0 ? 'credit' : 'debit' => abs($dRev), 'cost_center_id' => $cc];
            foreach ($this->positionLines($sale, (float) $sale->collected, $targetRevenue) as $l) {
                $lines[] = $l + ['cost_center_id' => $cc];
            }
        }
        if ($dCost != 0) {
            $inventory = $project->status === 'completed' ? self::FINISHED[0] : self::WIP[0];
            $lines[] = ['account_code' => self::COST_OF_SALES[0], $dCost > 0 ? 'debit' : 'credit' => abs($dCost), 'cost_center_id' => $cc];
            $lines[] = ['account_code' => $inventory, $dCost > 0 ? 'credit' : 'debit' => abs($dCost), 'cost_center_id' => $cc];
        }
        JournalService::postLines($sale->facility_id, $date, $desc, $lines, ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
        $sale->update(['revenue_recognized' => round($targetRevenue, 2), 'cost_recognized' => round($targetCost, 2)]);
    }

    /**
     * Hand the unit over: the rest of the revenue and cost (all of it for point-in-time sales); any contract asset becomes a
     * buyer receivable. The project must be complete and the transaction tax settled with ZATCA (needed for the title deed).
     */
    public function handOver(ReSale $sale, $date): ReSale
    {
        $project = $sale->project;
        if ($sale->status !== 'contracted') {
            throw new \DomainException(__('لا يمكن تسليم وحدة غير متعاقد عليها'));
        }
        if ($project->status !== 'completed') {
            throw new \DomainException(__('لا تسلم الوحدة قبل إكمال المشروع'));
        }
        if ((float) $sale->rett_amount > 0 && !$sale->rett_paid_at) {
            throw new \DomainException(__('سدد ضريبة التصرفات العقارية لهيئة الزكاة قبل الإفراغ والتسليم'));
        }
        JournalService::batch(function () use ($sale, $project, $date) {
            $this->recognize($sale, $date, (float) $sale->price, (float) $sale->unit->allocated_cost, __('تسليم وحدة وإثبات الإيراد') . ' - ' . $sale->contract_number);
            $sale->refresh();
            $asset = round(max(0, (float) $sale->revenue_recognized - (float) $sale->collected), 2);
            if ($asset > 0) {
                JournalService::postLines($sale->facility_id, $date, __('تحويل أصل العقد إلى ذمم المشتري') . ' - ' . $sale->contract_number, [
                    ['account_code' => self::BUYER_AR[0], 'debit' => $asset, 'cost_center_id' => $project->cost_center_id],
                    ['account_code' => self::CONTRACT_ASSET[0], 'credit' => $asset, 'cost_center_id' => $project->cost_center_id],
                ], ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
            }
            $sale->update(['status' => 'handed_over', 'handed_over_at' => Carbon::parse($date)->toDateString()]);
            $sale->unit->update(['status' => 'handed_over']);
        });

        return $sale->refresh();
    }

    /** Pay the transaction tax of a sale to ZATCA. */
    public function payRett(ReSale $sale, $date, string $account = self::BANK): ReSale
    {
        if ((float) $sale->rett_amount <= 0 || $sale->rett_paid_at) {
            throw new \DomainException(__('لا توجد ضريبة تصرفات مستحقة السداد على هذا العقد'));
        }
        JournalService::batch(function () use ($sale, $date, $account) {
            JournalService::postLines($sale->facility_id, $date, __('سداد ضريبة التصرفات العقارية لهيئة الزكاة') . ' - ' . $sale->contract_number, [
                ['account_code' => self::RETT_PAYABLE[0], 'debit' => (float) $sale->rett_amount],
                ['account_code' => $account, 'credit' => (float) $sale->rett_amount],
            ], ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
            $sale->update(['rett_paid_at' => Carbon::parse($date)->toDateString()]);
        });

        return $sale->refresh();
    }

    /**
     * Cancel a sale before handover and refund the buyer:
     *  - revenue and cost recognised so far are reversed (the unit's cost goes back to inventory);
     *  - the price collected is returned less what the contract lets the developer keep ($forfeit → other income 4960);
     *    off-plan money goes back from the project's escrow account (Wafi), never from the developer's bank;
     *  - the transaction tax is reversed: cancelled while unpaid, or claimed back from ZATCA (1360) when already paid;
     *    tax the buyer paid is returned to the buyer;
     *  - the instalment plan is closed and the unit is available again.
     */
    public function cancelSale(ReSale $sale, $date, float $forfeit = 0, ?string $reason = null, ?string $refundAccount = null): ReSale
    {
        if (!in_array($sale->status, ['reserved', 'contracted'], true)) {
            throw new \DomainException(__('لا يلغى إلا عقد محجوز أو متعاقد عليه قبل التسليم'));
        }
        if (blank($reason)) {
            throw new \DomainException(__('اذكر سبب الإلغاء'));
        }
        $project = $sale->project;
        $collected = round((float) $sale->collected, 2);
        $forfeit = round($forfeit, 2);
        if ($forfeit < 0 || $forfeit > $collected + 0.009) {
            throw new \DomainException(__('المبلغ المحتفظ به يتجاوز ما حصل من المشتري'));
        }
        $refund = round($collected - $forfeit, 2);
        if ($project->is_off_plan) {
            if ($refundAccount && $refundAccount !== $project->escrow_account_code) {
                throw new \DomainException(__('يرد للمشتري من حساب الضمان للمشروع فقط (وافي)'));
            }
            $refundAccount = $project->escrow_account_code;
            $balance = $this->escrowPosition($project)['balance'];
            if ($refund > $balance + 0.009) {
                throw new \DomainException(__('رصيد حساب الضمان لا يكفي لرد المبلغ؛ أودع الفرق في حساب الضمان أولا') . ' (' . number_format($balance, 2) . ')');
            }
        }
        $refundAccount ??= self::BANK;
        $date = Carbon::parse($date)->toDateString();
        $cc = $project->cost_center_id;
        ChartOfAccount::ensure($sale->facility_id, ...self::CANCELLATION_INCOME);
        ChartOfAccount::ensure($sale->facility_id, ...self::RETT_REFUND_CLAIM);

        JournalService::batch(function () use ($sale, $project, $date, $cc, $collected, $forfeit, $refund, $refundAccount, $reason) {
            $label = __('إلغاء عقد بيع') . ' - ' . $sale->contract_number;
            // 1) take back what was recognised: the books return to "collected, no revenue" (a contract liability)
            $this->recognize($sale, $date, 0, 0, $label . ' - ' . __('عكس الإيراد والتكلفة'));
            $sale->refresh();

            // 2) return the price collected, keeping what the contract allows
            if ($collected > 0) {
                $lines = [['account_code' => self::CONTRACT_LIABILITY[0], 'debit' => $collected, 'cost_center_id' => $cc]];
                if ($refund > 0) {
                    $lines[] = ['account_code' => $refundAccount, 'credit' => $refund];
                }
                if ($forfeit > 0) {
                    $lines[] = ['account_code' => self::CANCELLATION_INCOME[0], 'credit' => $forfeit, 'cost_center_id' => $cc];
                }
                $journal = JournalService::postLines($sale->facility_id, $date, $label . ' - ' . __('رد المتحصلات'), $lines,
                    ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
                if ($refund > 0) {
                    ReCollection::create(['facility_id' => $sale->facility_id, 're_sale_id' => $sale->id, 'kind' => 'refund', 'collection_date' => $date,
                        'amount' => -$refund, 'account_code' => $refundAccount, 'reference' => $reason, 'journal_entry_id' => $journal->id, 'created_by' => Auth::id()]);
                }
            }

            // 3) the transaction tax
            $rett = round((float) $sale->rett_amount, 2);
            if ($rett > 0) {
                $debit = $sale->rett_paid_at ? self::RETT_REFUND_CLAIM[0] : self::RETT_PAYABLE[0];
                $credit = $sale->rett_borne_by === 'seller' ? self::RETT_EXPENSE[0] : self::BUYER_AR[0];
                JournalService::postLines($sale->facility_id, $date, $label . ' - ' . ($sale->rett_paid_at ? __('مطالبة الهيئة برد ضريبة التصرفات') : __('إلغاء ضريبة التصرفات المستحقة')), [
                    ['account_code' => $debit, 'debit' => $rett],
                    ['account_code' => $credit, 'credit' => $rett, 'cost_center_id' => $cc],
                ], ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
                $rettCollected = round((float) $sale->collections()->where('kind', 'rett')->sum('amount'), 2);
                if ($rettCollected > 0) {
                    $journal = JournalService::postLines($sale->facility_id, $date, $label . ' - ' . __('رد ضريبة التصرفات للمشتري'), [
                        ['account_code' => self::BUYER_AR[0], 'debit' => $rettCollected, 'cost_center_id' => $cc],
                        ['account_code' => self::BANK, 'credit' => $rettCollected],
                    ], ['reference_type' => 're_sale', 'reference_id' => $sale->id, 'source' => 'real_estate']);
                    ReCollection::create(['facility_id' => $sale->facility_id, 're_sale_id' => $sale->id, 'kind' => 'refund', 'collection_date' => $date,
                        'amount' => -$rettCollected, 'account_code' => self::BANK, 'reference' => __('رد ضريبة التصرفات'), 'journal_entry_id' => $journal->id, 'created_by' => Auth::id()]);
                }
            }

            ReInstallment::where('re_sale_id', $sale->id)->whereColumn('paid_amount', '<', 'amount')->update(['status' => 'cancelled']);
            $sale->update(['status' => 'cancelled', 'cancelled_at' => $date, 'cancellation_reason' => $reason, 'refunded_amount' => $refund, 'forfeited_amount' => $forfeit]);
            $sale->unit->update(['status' => 'available']);
        });

        return $sale->refresh();
    }

    // ───────────────────────── Wafi escrow ─────────────────────────

    /** What may leave escrow now: progress-based, a retention held until completion, never more than the balance. */
    public function escrowPosition(ReProject $project, ?float $certified = null): array
    {
        $code = $project->escrow_account_code;
        $deposits = (float) ReCollection::whereIn('re_sale_id', ReSale::where('product_id', $project->product_id)->select('id'))
            ->where('account_code', $code)->sum('amount');
        $withdrawn = (float) ReEscrowWithdrawal::where('product_id', $project->product_id)->sum('amount');
        $balance = round($deposits - $withdrawn, 2);
        $certified ??= (float) $project->certified_percent;
        $retention = $project->status === 'completed' ? 0 : round($deposits * (float) $project->escrow_retention_percent / 100, 2);
        $byProgress = round($deposits * min(100, $certified) / 100, 2);
        $cap = $project->status === 'completed' ? $deposits : min($byProgress, $deposits - $retention);
        $available = round(max(0, min($balance, $cap - $withdrawn)), 2);

        return compact('deposits', 'withdrawn', 'balance', 'retention', 'byProgress', 'available', 'certified');
    }

    public function withdrawEscrow(ReProject $project, float $amount, $date, float $certifiedPercent, string $certificateNumber, ?string $consultant = null, ?string $purpose = null, string $toAccount = self::BANK): ReEscrowWithdrawal
    {
        if (!$project->is_off_plan || !$project->escrow_account_code) {
            throw new \DomainException(__('المشروع ليس مشروع بيع على الخارطة بحساب ضمان'));
        }
        if (blank($certificateNumber) || $certifiedPercent <= 0 || $certifiedPercent > 100) {
            throw new \DomainException(__('السحب من حساب الضمان يتطلب شهادة إنجاز معتمدة من الاستشاري'));
        }
        if ($certifiedPercent < (float) $project->certified_percent) {
            throw new \DomainException(__('نسبة الإنجاز المعتمدة أقل من آخر شهادة'));
        }
        $amount = round($amount, 2);
        $pos = $this->escrowPosition($project, $certifiedPercent);
        if ($amount <= 0 || $amount > $pos['available'] + 0.009) {
            throw new \DomainException(__('المبلغ يتجاوز المسموح بسحبه من حساب الضمان') . ' (' . number_format($pos['available'], 2) . ')');
        }

        return JournalService::batch(function () use ($project, $amount, $date, $certifiedPercent, $certificateNumber, $consultant, $purpose, $toAccount) {
            $w = ReEscrowWithdrawal::create([
                'facility_id' => $project->facility_id, 'product_id' => $project->product_id, 'withdrawal_date' => Carbon::parse($date)->toDateString(),
                'amount' => $amount, 'certified_percent' => $certifiedPercent, 'certificate_number' => $certificateNumber,
                'consultant_name' => $consultant ?: $project->consultant_name, 'purpose' => $purpose, 'created_by' => Auth::id(),
            ]);
            $journal = JournalService::postLines($project->facility_id, $date, __('سحب من حساب الضمان بشهادة إنجاز') . ' ' . $certificateNumber, [
                ['account_code' => $toAccount, 'debit' => $amount],
                ['account_code' => $project->escrow_account_code, 'credit' => $amount],
            ], ['reference_type' => 're_escrow_withdrawal', 'reference_id' => $w->id, 'source' => 'real_estate']);
            $w->update(['journal_entry_id' => $journal->id]);
            $project->update(['certified_percent' => $certifiedPercent]);
            $this->stageReached($project, Carbon::parse($date));

            return $w;
        });
    }

    /** Dated movements of the project's escrow account with a running balance. */
    public function escrowStatement(ReProject $project): array
    {
        $rows = collect();
        $collections = ReCollection::with('sale')->whereIn('re_sale_id', ReSale::where('product_id', $project->product_id)->select('id'))
            ->where('account_code', $project->escrow_account_code)->get();
        foreach ($collections as $c) {
            $amount = (float) $c->amount;
            $rows->push(['date' => $c->collection_date->toDateString(), 'description' => ($amount < 0 ? __('رد لمشتر بعد إلغاء العقد') : __('إيداع من مشتري')) . ' - ' . $c->sale->buyer_name . ' (' . $c->sale->contract_number . ')', 'in' => max(0, $amount), 'out' => max(0, -$amount), 'ref' => $c->reference]);
        }
        foreach (ReEscrowWithdrawal::where('product_id', $project->product_id)->get() as $w) {
            $rows->push(['date' => $w->withdrawal_date->toDateString(), 'description' => __('سحب بشهادة إنجاز') . ' ' . $w->certificate_number . ' (' . $w->certified_percent . '%)', 'in' => 0.0, 'out' => (float) $w->amount, 'ref' => $w->purpose]);
        }
        $balance = 0;
        $rows = $rows->sortBy('date')->values()->map(function ($r) use (&$balance) {
            $balance = round($balance + $r['in'] - $r['out'], 2);

            return $r + ['balance' => $balance];
        });

        return ['rows' => $rows, 'position' => $this->escrowPosition($project)];
    }

    // ───────────────────────── Project finance (IAS 23) ─────────────────────────

    public function createLoan(int $facilityId, array $data): ReLoan
    {
        self::ensureAccounts($facilityId);
        $principal = round((float) $data['principal'], 2);
        if ($principal <= 0 || (float) $data['annual_rate'] < 0) {
            throw new \DomainException(__('أصل القرض أو نسبة الفائدة غير صحيحة'));
        }

        return JournalService::batch(function () use ($facilityId, $data, $principal) {
            $loan = ReLoan::create([
                'facility_id' => $facilityId, 'product_id' => $data['product_id'] ?? null, 'lender' => $data['lender'], 'reference' => $data['reference'] ?? null,
                'loan_type' => $data['loan_type'] ?? 'project_finance', 'principal' => $principal, 'outstanding' => $principal,
                'annual_rate' => $data['annual_rate'], 'start_date' => Carbon::parse($data['start_date'])->toDateString(),
                'term_months' => (int) ($data['term_months'] ?? 12), 'capitalise' => (bool) ($data['capitalise'] ?? true), 'created_by' => Auth::id(),
            ]);
            $journal = JournalService::postLines($facilityId, $data['start_date'], __('استلام قرض') . ' - ' . $loan->lender, [
                ['account_code' => $data['deposit_account'] ?? self::BANK, 'debit' => $principal],
                ['account_code' => self::LOANS[0], 'credit' => $principal],
            ], ['reference_type' => 're_loan', 'reference_id' => $loan->id, 'source' => 'real_estate']);
            $loan->update(['journal_entry_id' => $journal->id]);

            return $loan;
        });
    }

    /**
     * Monthly interest on every active loan, once per loan and month, dated month end. Capitalised to the project's 1420 while
     * it is under construction (qualifying asset in active development); expensed when there is no project, it has not started,
     * or it is complete (IAS 23.22).
     */
    public function accrueInterest(int $facilityId, string $period): array
    {
        $end = Carbon::createFromFormat('Y-m-d', $period . '-01')->endOfMonth()->startOfDay();
        $out = ['capitalised' => 0.0, 'expensed' => 0.0, 'count' => 0];
        JournalService::batch(function () use ($facilityId, $period, $end, &$out) {
            $loans = ReLoan::where('facility_id', $facilityId)->where('status', 'active')->where('outstanding', '>', 0)->whereDate('start_date', '<=', $end)->get();
            foreach ($loans as $loan) {
                if (ReLoanAccrual::where('re_loan_id', $loan->id)->where('period', $period)->exists()) {
                    continue;
                }
                $interest = round((float) $loan->outstanding * (float) $loan->annual_rate / 100 / 12, 2);
                if ($interest <= 0) {
                    continue;
                }
                $project = $loan->project;
                // IFRS for SMEs (section 25) expenses all borrowing costs; full IFRS (IAS 23) capitalises them
                $capitalise = $loan->capitalise && $project && $project->status === 'under_construction'
                    && !self::expensesBorrowingCosts($facilityId);
                $desc = __('فائدة قرض') . ' ' . $loan->lender . ' - ' . $period;
                $accrual = ReLoanAccrual::create(['re_loan_id' => $loan->id, 'period' => $period, 'interest' => $interest, 'capitalised' => $capitalise]);
                if ($capitalise) {
                    $cost = ReCost::create([
                        'facility_id' => $facilityId, 'product_id' => $project->product_id, 'cost_type' => 'borrowing', 'amount' => $interest,
                        'entry_date' => $end->toDateString(), 'description' => $desc, 'credit_account' => self::ACCRUED_INTEREST[0], 'created_by' => Auth::id(),
                    ]);
                }
                $journal = JournalService::postLines($facilityId, $end, $desc, [
                    ['account_code' => $capitalise ? self::WIP[0] : self::FINANCE_COST[0], 'debit' => $interest, 'cost_center_id' => $project?->cost_center_id],
                    ['account_code' => self::ACCRUED_INTEREST[0], 'credit' => $interest],
                ], ['reference_type' => 're_loan', 'reference_id' => $loan->id, 'source' => 'real_estate']);
                $accrual->update(['journal_entry_id' => $journal->id]);
                if (isset($cost)) {
                    $cost->update(['journal_entry_id' => $journal->id]);
                    unset($cost);
                }
                $out[$capitalise ? 'capitalised' : 'expensed'] += $interest;
                $out['count']++;
            }
        });

        return $out;
    }

    public function repayLoan(ReLoan $loan, float $principal, float $interest, $date, string $account = self::BANK): ReLoanPayment
    {
        $principal = round($principal, 2);
        $interest = round($interest, 2);
        if ($principal < 0 || $interest < 0 || $principal + $interest <= 0 || $principal > (float) $loan->outstanding + 0.009) {
            throw new \DomainException(__('مبلغ السداد غير صحيح'));
        }

        return JournalService::batch(function () use ($loan, $principal, $interest, $date, $account) {
            $payment = ReLoanPayment::create(['re_loan_id' => $loan->id, 'payment_date' => Carbon::parse($date)->toDateString(), 'principal' => $principal, 'interest' => $interest]);
            $journal = JournalService::postLines($loan->facility_id, $date, __('سداد قسط قرض') . ' - ' . $loan->lender, [
                ['account_code' => self::LOANS[0], 'debit' => $principal],
                ['account_code' => self::ACCRUED_INTEREST[0], 'debit' => $interest],
                ['account_code' => $account, 'credit' => $principal + $interest],
            ], ['reference_type' => 're_loan', 'reference_id' => $loan->id, 'source' => 'real_estate']);
            $payment->update(['journal_entry_id' => $journal->id]);
            $outstanding = round((float) $loan->outstanding - $principal, 2);
            $loan->update(['outstanding' => $outstanding, 'status' => $outstanding <= 0 ? 'closed' : 'active']);

            return $payment;
        });
    }

    // ───────────────────────── Reports ─────────────────────────

    /** Transaction tax register for a date range. */
    public function rettReport(int $facilityId, $from, $to): array
    {
        $sales = ReSale::with(['project.product.translations', 'unit.unitProduct.translations'])->where('facility_id', $facilityId)->where('status', '!=', 'reserved')->where('status', '!=', 'cancelled')
            ->whereBetween('sale_date', [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()])->orderBy('sale_date')->get();
        $totals = [
            'price' => round((float) $sales->sum('price'), 2),
            'exemption' => round((float) $sales->sum('rett_exemption'), 2),
            'taxable' => round((float) $sales->sum(fn ($s) => (float) $s->price - (float) $s->rett_exemption), 2),
            'rett' => round((float) $sales->sum('rett_amount'), 2),
            'by_buyer' => round((float) $sales->where('rett_borne_by', 'buyer')->sum('rett_amount'), 2),
            'by_seller' => round((float) $sales->where('rett_borne_by', 'seller')->sum('rett_amount'), 2),
            'paid' => round((float) $sales->whereNotNull('rett_paid_at')->sum('rett_amount'), 2),
        ];
        $totals['unpaid'] = round($totals['rett'] - $totals['paid'], 2);

        return compact('sales', 'totals');
    }

    /** One row per project: units, inventory by stage, revenue, collections and buyer positions. */
    /**
     * The project's certified completion moved: stage payments whose stage is now reached fall due on that date
     * (or keep an earlier expected date). Returns how many payments became due.
     */
    public function stageReached(ReProject $project, ?Carbon $date = null): int
    {
        $date = ($date ?? now())->copy()->startOfDay();
        $n = 0;
        $saleIds = ReSale::where('product_id', $project->product_id)->whereIn('status', ['reserved', 'contracted', 'handed_over'])->pluck('id');
        foreach (ReInstallment::whereIn('re_sale_id', $saleIds)->whereNotNull('due_at_percent')->whereNull('stage_reached_at')
            ->where('due_at_percent', '<=', (float) $project->certified_percent)->get() as $inst) {
            $inst->update(['stage_reached_at' => $date->toDateString(), 'due_date' => $inst->due_date->lt($date) ? $inst->due_date : $date->toDateString()]);
            $n++;
        }

        return $n;
    }

    /**
     * What a developer's owner looks at first: units sold and left, sales and collections, buyers' overdue instalments,
     * escrow money that may be drawn, progress of each project, and the work waiting (signatures, tax, handovers).
     * Null when the company has no development project.
     */
    public function developerDashboard(int $facilityId): ?array
    {
        if (!ReProject::where('facility_id', $facilityId)->exists()) {
            return null;
        }
        $rows = $this->portfolio($facilityId);
        $sales = ReSale::where('facility_id', $facilityId)->whereIn('status', ['contracted', 'handed_over']);
        $reservations = ReSale::where('facility_id', $facilityId)->where('status', 'reserved');
        $units = ReUnit::where('facility_id', $facilityId)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $monthStart = now()->startOfMonth()->toDateString();
        $today = now()->toDateString();
        $openInstalments = fn () => ReInstallment::whereIn('re_sale_id', (clone $sales)->select('id'))
            ->whereColumn('paid_amount', '<', 'amount')->where('status', '!=', 'cancelled')
            // A stage payment is not due before its stage is certified, whatever its expected date
            ->where(fn ($q) => $q->whereNull('due_at_percent')->orWhereNotNull('stage_reached_at'));
        $overdue = $openInstalments()->whereDate('due_date', '<', $today);
        $upcoming = $openInstalments()->whereBetween('due_date', [$today, now()->addDays(30)->toDateString()]);
        $escrow = collect($rows)->pluck('escrow')->filter();

        return [
            'projects' => $rows,
            'units' => [
                'total' => (int) $units->sum(),
                'available' => (int) ($units['available'] ?? 0),
                'reserved' => (int) ($units['reserved'] ?? 0),
                'sold' => (int) ($units['sold'] ?? 0),
                'handed_over' => (int) ($units['handed_over'] ?? 0),
            ],
            'sales_value' => round((float) (clone $sales)->sum('price'), 2),
            'collected' => round((float) (clone $sales)->sum('collected'), 2),
            'outstanding' => round((float) (clone $sales)->sum('price') - (float) (clone $sales)->sum('collected'), 2),
            'month_sales_count' => (clone $sales)->whereBetween('sale_date', [$monthStart, $today])->count(),
            'month_sales_value' => round((float) (clone $sales)->whereBetween('sale_date', [$monthStart, $today])->sum('price'), 2),
            'month_collected' => round((float) ReCollection::where('facility_id', $facilityId)->where('kind', 'price')->whereIn('re_sale_id', (clone $sales)->select('id'))->whereBetween('collection_date', [$monthStart, $today])->sum('amount'), 2),
            'overdue_count' => (clone $overdue)->count(),
            'overdue_amount' => round((float) (clone $overdue)->sum('amount') - (float) (clone $overdue)->sum('paid_amount'), 2),
            'upcoming_amount' => round((float) (clone $upcoming)->sum('amount') - (float) (clone $upcoming)->sum('paid_amount'), 2),
            'escrow_balance' => round((float) $escrow->sum('balance'), 2),
            'escrow_available' => round((float) $escrow->sum('available'), 2),
            'escrow_retention' => round((float) $escrow->sum('retention'), 2),
            'revenue' => round((float) collect($rows)->sum('revenue'), 2),
            'awaiting_signature' => (clone $reservations)->count(),
            'reserved_value' => round((float) (clone $reservations)->sum('price'), 2),
            'reserved_collected' => round((float) (clone $reservations)->sum('collected'), 2),
            'rett_unpaid' => round((float) (clone $sales)->where('status', 'contracted')->where('rett_amount', '>', 0)->whereNull('rett_paid_at')->sum('rett_amount'), 2),
            'ready_to_hand_over' => (clone $sales)->where('status', 'contracted')
                ->whereIn('product_id', ReProject::where('facility_id', $facilityId)->where('status', 'completed')->select('product_id'))->count(),
        ];
    }

    /** Gross profit comes from recognised sales, never from cash received or reservations. */
    private function grossResult(float $revenue, float $cost): array
    {
        $profit = round($revenue - $cost, 2);

        return ['revenue' => $revenue, 'cost' => $cost, 'profit' => $profit,
            'margin' => $revenue > 0 ? round(100 * $profit / $revenue, 2) : null];
    }

    /** Check historical shared certificates against the costs traced to their journal. Read only. */
    private function certificateDifferences(int $facilityId, ?int $projectId = null): array
    {
        $costs = ReCost::where('facility_id', $facilityId)->whereNotNull('journal_entry_id')
            ->when($projectId, fn ($q) => $q->where('product_id', $projectId))
            ->selectRaw('product_id, journal_entry_id, SUM(amount) AS capitalised')
            ->groupBy('product_id', 'journal_entry_id');

        return DB::table('payment_certificates as pc')
            ->join('re_projects as rp', 'rp.product_id', '=', 'pc.product_id')
            ->leftJoinSub($costs, 'rc', fn ($j) => $j->on('rc.product_id', '=', 'pc.product_id')
                ->on('rc.journal_entry_id', '=', 'pc.journal_entry_id'))
            ->where('pc.facility_id', $facilityId)->where('rp.facility_id', $facilityId)
            ->when($projectId, fn ($q) => $q->where('pc.product_id', $projectId))
            ->where('pc.party', 'subcontractor')->where('pc.kind', 'progress')->where('pc.status', 'approved')
            ->whereNotNull('pc.journal_entry_id')
            ->where(fn ($q) => $q->whereNull('rp.completed_at')->orWhereRaw('DATE(pc.approved_at) <= DATE(rp.completed_at)'))
            ->whereRaw('pc.gross_this > COALESCE(rc.capitalised, 0)')
            ->groupBy('pc.product_id')->selectRaw('pc.product_id, SUM(pc.gross_this - COALESCE(rc.capitalised, 0)) AS difference')
            ->pluck('difference', 'product_id')->all();
    }

    /** Forecast assumes every unit sells. Do not write estimates back into allocated cost. */
    public function profitability(ReProject $project, $units, float $actualCost): array
    {
        $complete = $project->status === 'completed';
        $basis = $complete ? $actualCost : max($actualCost, (float) $project->estimated_total_cost);
        $weights = $this->weights($project, $units);
        $valid = $units->isNotEmpty() && $basis > 0 && ($complete || (float) $project->estimated_total_cost > 0);
        $shares = [];
        if ($valid && $complete && round((float) $units->sum('allocated_cost'), 2) === round($basis, 2)) {
            $shares = $units->pluck('allocated_cost', 'unit_product_id')->all();
        } elseif ($valid && $weights && min($weights) > 0) {
            $remaining = $basis;
            foreach ($units->sortBy('id')->values() as $i => $unit) {
                $id = $unit->unit_product_id;
                $shares[$id] = $i === $units->count() - 1 ? $remaining : round($basis * $weights[$id], 2);
                $remaining = round($remaining - $shares[$id], 2);
            }
        }

        $rows = [];
        $revenue = $cost = $value = 0.0;
        foreach ($units as $unit) {
            $id = $unit->unit_product_id;
            $sale = $unit->sale;
            $signed = $sale && in_array($sale->status, ['contracted', 'handed_over'], true);
            $price = (float) ($sale?->price ?? $unit->price);
            $booked = $signed ? $this->grossResult((float) $sale->revenue_recognized, (float) $sale->cost_recognized) : null;
            $forecast = $price > 0 && ($shares[$id] ?? 0) > 0 ? $this->grossResult($price, (float) $shares[$id]) : null;
            $valid = $valid && $forecast !== null;
            $revenue += $booked['revenue'] ?? 0;
            $cost += $booked['cost'] ?? 0;
            $value += $price;
            $rows[$id] = compact('price', 'booked', 'forecast');
        }

        return [
            'booked' => $this->grossResult(round($revenue, 2), round($cost, 2)),
            'forecast' => $valid ? $this->grossResult(round($value, 2), $basis) : null,
            'difference' => (float) ($this->certificateDifferences($project->facility_id, $project->product_id)[$project->product_id] ?? 0),
            'units' => $rows,
        ];
    }

    public function portfolio(int $facilityId): array
    {
        $rows = [];
        $differences = $this->certificateDifferences($facilityId);
        foreach (ReProject::with('product.translations')->where('facility_id', $facilityId)->orderBy('code')->get() as $p) {
            $sales = ReSale::where('product_id', $p->product_id)->where('status', '!=', 'cancelled')->get();
            $units = ReUnit::where('product_id', $p->product_id)->get();
            $signed = $sales->whereIn('status', ['contracted', 'handed_over']);
            $rows[] = [
                'project' => $p,
                'booked' => $this->grossResult(round((float) $signed->sum('revenue_recognized'), 2), round((float) $signed->sum('cost_recognized'), 2)),
                'difference' => (float) ($differences[$p->product_id] ?? 0),
                'units' => $units->count(),
                'available' => $units->where('status', 'available')->count(),
                'sold' => $units->whereIn('status', ['sold', 'handed_over'])->count(),
                'reserved' => $units->where('status', 'reserved')->count(),
                'reserved_value' => round((float) $sales->where('status', 'reserved')->sum('price'), 2),
                'reserved_collected' => round((float) $sales->where('status', 'reserved')->sum('collected'), 2),
                'land' => $this->inventoryBalance($p, self::LAND[0]),
                'wip' => $this->inventoryBalance($p, self::WIP[0]),
                'finished' => $this->inventoryBalance($p, self::FINISHED[0]),
                'sales_value' => round((float) $signed->sum('price'), 2),
                'collected' => round((float) $signed->sum('collected'), 2),
                'revenue' => round((float) $sales->sum('revenue_recognized'), 2),
                'cost' => round((float) $sales->sum('cost_recognized'), 2),
                'contract_liability' => round((float) $sales->sum(fn ($s) => max(0, (float) $s->collected - (float) $s->revenue_recognized)), 2),
                'contract_asset' => round((float) $sales->sum(fn ($s) => max(0, (float) $s->revenue_recognized - (float) $s->collected)), 2),
                'escrow' => $p->is_off_plan ? $this->escrowPosition($p) : null,
            ];
        }

        return $rows;
    }
}
