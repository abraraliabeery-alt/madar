<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class AccountingEntry extends Model
{
    use \App\Models\Concerns\Auditable;
    use HasFactory, Concerns\GuardsClosedPeriods;

    /** Set only while the year-end close posts its closing journal into (possibly closed) periods. */
    public static bool $bypassPeriodLock = false;

    public function periodDate()
    {
        return $this->entry_date ?? now();
    }

    public function originalPeriodDate()
    {
        return $this->getOriginal('entry_date');
    }

    public function lockedFields(): array
    {
        return ['amount', 'account_id', 'entry_type', 'entry_date', 'facility_id', 'tax_amount'];
    }

    // Keep the period lock until the insert commits, including for automatic postings.
    protected function performInsert(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $this->getConnection()->transaction(fn () => parent::performInsert($query));
    }

    protected static function booted(): void
    {
        // Several automatic entries (payments, invoices, contracts) are created without
        // created_by/entry_date; fill sensible defaults so the NOT NULL columns never fail.
        static::creating(function (AccountingEntry $entry) {
            // Reports filter the ledger by company: a line always carries its account's company
            if (blank($entry->facility_id) && $entry->account_id) {
                $entry->facility_id = ChartOfAccount::whereKey($entry->account_id)->value('facility_id');
            }
            if (blank($entry->created_by)) {
                $entry->created_by = \Illuminate\Support\Facades\Auth::id()
                    ?? ($entry->facility_id ? Facility::whereKey($entry->facility_id)->value('owner_user_id') : null);
            }
            if (blank($entry->entry_date)) {
                $entry->entry_date = Carbon::now()->toDateString();
            }
            $entry->assignPostingPeriod();
            // Every line belongs to a journal header (the open posting, or one per document and date)
            if (blank($entry->journal_entry_id)) {
                $entry->journal_entry_id = \App\Services\JournalService::headerFor($entry)->id;
            }
            // Cost centre: the project the entry belongs to, when it can be told (never blocks a posting)
            if (blank($entry->cost_center_id)) {
                try {
                    $entry->cost_center_id = \App\Services\CostCenterService::resolve($entry);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            // A developer building its own project capitalises execution costs into the project (1420)
            \App\Support\DevelopmentCapitalisation::redirect($entry);
        });
        static::created(function (AccountingEntry $entry) {
            \App\Support\DevelopmentCapitalisation::record($entry);
            if ($entry->journal_entry_id) {
                \App\Services\JournalService::touchTotals((int) $entry->journal_entry_id);
            }
        });
        // Any change to the ledger invalidates the company's cached report figures
        $bump = function (AccountingEntry $entry) {
            \App\Support\Performance\LedgerVersion::bump($entry->facility_id ? (int) $entry->facility_id : null);
            if ($entry->wasChanged('facility_id') && $entry->getOriginal('facility_id')) {
                \App\Support\Performance\LedgerVersion::bump((int) $entry->getOriginal('facility_id'));
            }
        };
        static::saved($bump);
        static::deleted($bump);
    }

    private function assignPostingPeriod(): void
    {
        $date = $this->entry_date->toDateString();
        $periods = AccountingPeriod::where('facility_id', $this->facility_id)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->orderBy('id')->lockForUpdate()->get();
        if (!self::$bypassPeriodLock && $periods->contains(fn ($period) => $period->status !== 'open')) {
            throw new \DomainException(__('التاريخ ضمن فترة محاسبية مغلقة أو مقفلة'));
        }
        if ($this->period_id !== null) {
            if (!$periods->contains('id', $this->period_id)) {
                throw new \DomainException(__('الفترة المختارة لا تطابق المنشأة وتاريخ القيد'));
            }
        } elseif ($periods->isNotEmpty()) {
            $this->period_id = ($periods->firstWhere('is_current', true) ?? $periods->first())->id;
        } elseif (!self::$bypassPeriodLock && AccountingPeriod::where('facility_id', $this->facility_id)->exists()) {
            throw new \DomainException(__('لا توجد فترة محاسبية مفتوحة لهذا التاريخ'));
        }
    }

    protected $fillable = [
        'journal_entry_id', // رأس القيد
        'entry_type', // 'debit', 'credit'
        'account_id', // ID from chart_of_accounts
        'account_type', // 'revenue', 'receivable', 'commission', 'liability', 'expense'
        'amount',
        'description',
        'reference_type', // 'invoice', 'payment', 'contract', 'commission'
        'reference_id',
        'contract_id',
        'facility_id',
        'cost_center_id', // مركز التكلفة
        'period_id', // accounting period
        'tax_rate_id', // tax rate applied
        'tax_amount', // calculated tax amount
        'created_by',
        'entry_date',
        'is_reversed', // if this entry is reversed
        'reversed_by', // who reversed it
        'reversed_at', // when it was reversed
        'reversal_reason', // reason for reversal
        'bank_reconciliation_id',
        'reconciled_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'entry_date' => 'date',
        'is_reversed' => 'boolean',
        'reversed_at' => 'datetime',
    ];

    // العلاقات
    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function journal()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account()
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function period()
    {
        return $this->belongsTo(AccountingPeriod::class, 'period_id');
    }

    public function taxRate()
    {
        return $this->belongsTo(TaxRate::class, 'tax_rate_id');
    }

    public function reversedBy()
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    // Scopes
    public function scopeDebit($query)
    {
        return $query->where('entry_type', 'debit');
    }

    public function scopeCredit($query)
    {
        return $query->where('entry_type', 'credit');
    }

    public function scopeByAccountType($query, $accountType)
    {
        return $query->where('account_type', $accountType);
    }

    public function scopeByAccount($query, $accountId)
    {
        return $query->where('account_id', $accountId);
    }

    public function scopeByReference($query, $type, $id)
    {
        return $query->where('reference_type', $type)->where('reference_id', $id);
    }

    public function scopeByPeriod($query, $periodId)
    {
        return $query->where('period_id', $periodId);
    }

    public function scopeByFacility($query, $facilityId)
    {
        return $query->where('facility_id', $facilityId);
    }

    /** Leave out the year-end closing journals (for profit-and-loss reports of a period). */
    public function scopeExcludingClosing($query)
    {
        $col = $query->getModel()->getTable() . '.reference_type';

        return $query->where(fn ($q) => $q->whereNull($col)->orWhere($col, '!=', 'year_close'));
    }

    public function scopeActive($query)
    {
        return $query->where('is_reversed', false);
    }

    public function scopeReversed($query)
    {
        return $query->where('is_reversed', true);
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('entry_date', [$startDate, $endDate]);
    }

    // Accessors
    public function getFormattedAmountAttribute()
    {
        return number_format($this->amount, 2) . __(' ريال');
    }

    public function getFormattedTaxAmountAttribute()
    {
        return number_format($this->tax_amount, 2) . __(' ريال');
    }

    public function getTotalAmountAttribute()
    {
        return $this->amount + $this->tax_amount;
    }

    public function getFormattedTotalAmountAttribute()
    {
        return number_format($this->total_amount, 2) . __(' ريال');
    }

    // Methods
    public function reverse($reversedBy, $reason = null)
    {
        return $this->getConnection()->transaction(function () use ($reversedBy, $reason) {
            $original = self::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($original->is_reversed) {
                return false;
            }

            $original->assignPostingPeriod();
            $original->is_reversed = true;
            $original->reversed_by = $reversedBy;
            $original->reversed_at = Carbon::now();
            $original->reversal_reason = $reason;
            $original->save();

            // إنشاء قيد معكوس
            $reversalEntry = self::create([
                'entry_type' => $original->entry_type === 'debit' ? 'credit' : 'debit',
                'account_id' => $original->account_id,
                'account_type' => $original->account_type,
                'amount' => $original->amount,
                'description' => 'إلغاء: ' . $original->description,
                'reference_type' => 'reversal',
                'reference_id' => $original->id,
                'contract_id' => $original->contract_id,
                'facility_id' => $original->facility_id,
                'period_id' => $original->period_id,
                'tax_rate_id' => $original->tax_rate_id,
                'tax_amount' => $original->tax_amount,
                'created_by' => $reversedBy,
                'entry_date' => $original->entry_date,
            ]);
            $original->account?->updateBalance($original->amount, $reversalEntry->entry_type);

            return $reversalEntry;
        });
    }

    public function canBeReversed()
    {
        return !$this->is_reversed && 
               $this->period && 
               $this->period->status === 'open';
    }

    // Static Methods
    public static function createDoubleEntry($debitAccountId, $creditAccountId, $amount, $description, $facilityId, $periodId, $referenceType = null, $referenceId = null, $contractId = null, $taxRateId = null, $createdBy = null, $entryDate = null)
    {
        return \App\Services\JournalService::record((int) $facilityId, $description, $referenceType, $referenceId, function () use ($debitAccountId, $creditAccountId, $amount, $description, $facilityId, $periodId, $referenceType, $referenceId, $contractId, $taxRateId, $createdBy, $entryDate) {
            $accounts = ChartOfAccount::where('facility_id', $facilityId)
                ->whereIn('id', [$debitAccountId, $creditAccountId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($accounts->count() !== 2) {
                throw new \DomainException(__('اختر حسابين مختلفين تابعين للمنشأة'));
            }
            if ($taxRateId && !TaxRate::where('facility_id', $facilityId)->whereKey($taxRateId)->exists()) {
                throw new \DomainException(__('معدل الضريبة لا يتبع المنشأة'));
            }
            $entries = [];
            foreach (['debit' => $debitAccountId, 'credit' => $creditAccountId] as $side => $accountId) {
                $account = $accounts->get($accountId);
                $entries[] = self::create([
                    'entry_type' => $side,
                    'account_id' => $accountId,
                    'account_type' => $account->account_type,
                    'amount' => $amount,
                    'description' => $description,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'contract_id' => $contractId,
                    'facility_id' => $facilityId,
                    'period_id' => $periodId,
                    'tax_rate_id' => $taxRateId,
                    'created_by' => $createdBy,
                    'entry_date' => $entryDate ?? today(),
                ]);
                $account->updateBalance($amount, $side);
            }
            return $entries;
        }, ['date' => $entryDate ?? today(), 'source' => $referenceType === 'manual' ? 'manual' : 'system', 'created_by' => $createdBy]);
    }

    public static function createRevenueEntry($amount, $description, $contractId, $facilityId, $referenceType = null, $referenceId = null, $accountId = null, $createdBy = null, $periodId = null)
    {
        $createdBy = $createdBy ?: \Illuminate\Support\Facades\Auth::id();
        // البحث عن حساب الإيرادات
        $revenueAccount = $accountId ? 
            ChartOfAccount::find($accountId) : 
            ChartOfAccount::forCode((int) $facilityId, '4100');

        if (!$revenueAccount) {
            throw new \Exception('Revenue account not found');
        }

        return self::create([
            'entry_type' => 'credit',
            'account_id' => $revenueAccount->id,
            'account_type' => 'revenue',
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'contract_id' => $contractId,
            'facility_id' => $facilityId,
            'period_id' => $periodId,
            'created_by' => $createdBy,
            'entry_date' => Carbon::now()->toDateString(),
        ]);
    }

    public static function createReceivableEntry($amount, $description, $contractId, $facilityId, $referenceType = null, $referenceId = null, $accountId = null, $createdBy = null, $periodId = null)
    {
        $createdBy = $createdBy ?: \Illuminate\Support\Facades\Auth::id();
        // البحث عن حساب الذمم المدينة
        $receivableAccount = $accountId ? 
            ChartOfAccount::find($accountId) : 
            ChartOfAccount::forCode((int) $facilityId, '1300');

        if (!$receivableAccount) {
            throw new \Exception('Receivable account not found');
        }

        return self::create([
            'entry_type' => 'debit',
            'account_id' => $receivableAccount->id,
            'account_type' => 'asset',
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'contract_id' => $contractId,
            'facility_id' => $facilityId,
            'period_id' => $periodId,
            'created_by' => $createdBy,
            'entry_date' => Carbon::now()->toDateString(),
        ]);
    }

    public static function createCommissionEntry($amount, $description, $contractId, $facilityId, $referenceType = null, $referenceId = null, $createdBy = null, $periodId = null)
    {
        // Both sides: commission expense against the commission owed to the platform
        ChartOfAccount::ensure((int) $facilityId, '5690', 'عمولات المنصة', 'Platform commissions', 'expense', 'operating_expense', 'debit');
        ChartOfAccount::ensure((int) $facilityId, '2240', 'عمولات مستحقة للمنصة', 'Commissions payable to the platform', 'liability', 'current_liability', 'credit');
        self::postToAccount('5690', 'debit', $amount, $description, $facilityId, $referenceType, $referenceId, $contractId, $createdBy, $periodId);

        return self::postToAccount('2240', 'credit', $amount, $description, $facilityId, $referenceType, $referenceId, $contractId, $createdBy, $periodId);
    }

    /**
     * قيد على حساب محدد بالكود — للقيود العامة (ضريبة، مصروفات، بنوك)
     */
    public static function postToAccount(string $accountCode, string $entryType, $amount, $description, $facilityId, $referenceType = null, $referenceId = null, $contractId = null, $createdBy = null, $periodId = null)
    {
        $account = ChartOfAccount::forCode((int) ($facilityId), $accountCode);

        if (!$account) {
            throw new \Exception("Account not found: {$accountCode} for facility {$facilityId}");
        }

        $createdBy = $createdBy ?: \Illuminate\Support\Facades\Auth::id();

        return self::create([
            'entry_type' => $entryType,
            'account_id' => $account->id,
            'account_type' => $account->account_type,
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'contract_id' => $contractId,
            'facility_id' => $facilityId,
            'period_id' => $periodId,
            'created_by' => $createdBy,
            'entry_date' => Carbon::now()->toDateString(),
        ]);
    }

    public static function createLiabilityEntry($amount, $description, $contractId, $facilityId, $referenceType = null, $referenceId = null, $accountId = null, $createdBy = null, $periodId = null)
    {
        $createdBy = $createdBy ?: \Illuminate\Support\Facades\Auth::id();
        // البحث عن حساب الخصوم
        $liabilityAccount = $accountId ? 
            ChartOfAccount::find($accountId) : 
            ChartOfAccount::forCode((int) $facilityId, '2100');

        if (!$liabilityAccount) {
            throw new \Exception('Liability account not found');
        }

        return self::create([
            'entry_type' => 'credit',
            'account_id' => $liabilityAccount->id,
            'account_type' => 'liability',
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'contract_id' => $contractId,
            'facility_id' => $facilityId,
            'period_id' => $periodId,
            'created_by' => $createdBy,
            'entry_date' => Carbon::now()->toDateString(),
        ]);
    }

    public static function createCashEntry($amount, $description, $facilityId, $periodId, $referenceType = null, $referenceId = null, $createdBy = null)
    {
        // البحث عن حساب النقدية
        $cashAccount = ChartOfAccount::forCode((int) $facilityId, '1100');

        if (!$cashAccount) {
            throw new \Exception('Cash account not found');
        }

        return self::create([
            'entry_type' => 'debit',
            'account_id' => $cashAccount->id,
            'account_type' => 'asset',
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'facility_id' => $facilityId,
            'period_id' => $periodId,
            'created_by' => $createdBy,
            'entry_date' => Carbon::now()->toDateString(),
        ]);
    }
}
