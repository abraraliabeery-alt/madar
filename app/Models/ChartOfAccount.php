<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChartOfAccount extends Model
{
    use \App\Models\Concerns\Auditable;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'account_code',
        'account_name_ar',
        'account_name_en',
        'account_type',
        'account_category',
        'normal_balance',
        'parent_account_id',
        'level',
        'is_active',
        'is_system',
        'description',
        'opening_balance',
        'current_balance',
        'facility_id',
        'created_by',
        'is_intercompany',
        'counterparty_facility_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_system' => 'boolean',
        'opening_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
    ];

    // العلاقات
    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parentAccount()
    {
        return $this->belongsTo(ChartOfAccount::class, 'parent_account_id');
    }

    public function childAccounts()
    {
        return $this->hasMany(ChartOfAccount::class, 'parent_account_id');
    }

    public function accountingEntries()
    {
        return $this->hasMany(AccountingEntry::class, 'account_id');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('account_type', $type);
    }

    public function scopeByCategory($query, $category)
    {
        return $query->where('account_category', $category);
    }

    public function scopeByFacility($query, $facilityId)
    {
        return $query->where('facility_id', $facilityId);
    }

    public function scopeParentAccounts($query)
    {
        return $query->whereNull('parent_account_id');
    }

    public function scopeChildAccounts($query)
    {
        return $query->whereNotNull('parent_account_id');
    }

    // Accessors
    public function getAccountNameAttribute()
    {
        return app()->getLocale() === 'ar' ? $this->account_name_ar : $this->account_name_en;
    }

    public function getFormattedBalanceAttribute()
    {
        return number_format($this->current_balance, 2) . ' ريال';
    }

    public function getAccountPathAttribute()
    {
        $path = $this->account_code . ' - ' . $this->account_name;
        
        if ($this->parentAccount) {
            $path = $this->parentAccount->account_path . ' > ' . $path;
        }
        
        return $path;
    }

    // Methods
    public function updateBalance($amount, $entryType)
    {
        if ($this->normal_balance === 'debit') {
            if ($entryType === 'debit') {
                $this->current_balance += $amount;
            } else {
                $this->current_balance -= $amount;
            }
        } else {
            if ($entryType === 'credit') {
                $this->current_balance += $amount;
            } else {
                $this->current_balance -= $amount;
            }
        }
        
        $this->save();
    }

    public function getBalanceForPeriod($startDate, $endDate)
    {
        // Summed in SQL (same result as walking every line, without loading them)
        $normal = $this->normal_balance === 'debit' ? 'debit' : 'credit';
        $movement = (float) $this->accountingEntries()->toBase()
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->selectRaw('COALESCE(SUM(CASE WHEN entry_type = ? THEN amount ELSE -amount END), 0) AS m', [$normal])
            ->value('m');

        return $this->opening_balance + $movement;
    }

    public function canBeDeleted()
    {
        return !$this->is_system && 
               $this->accountingEntries()->count() === 0 && 
               $this->childAccounts()->count() === 0;
    }

    // Static Methods
    public static function getAccountTypes()
    {
        return [
            'asset' => __('الأصول'),
            'liability' => __('الخصوم'),
            'equity' => __('حقوق الملكية'),
            'revenue' => __('الإيرادات'),
            'expense' => __('المصروفات'),
            'cost_of_sales' => __('تكلفة المبيعات'),
        ];
    }

    public static function getAccountCategories()
    {
        return [
            'current_asset' => __('الأصول المتداولة'),
            'fixed_asset' => __('الأصول الثابتة'),
            'current_liability' => __('الخصوم المتداولة'),
            'long_term_liability' => __('الخصوم طويلة الأجل'),
            'equity' => __('حقوق الملكية'),
            'operating_revenue' => __('إيرادات التشغيل'),
            'other_revenue' => __('إيرادات أخرى'),
            'operating_expense' => __('مصروفات التشغيل'),
            'administrative_expense' => __('مصروفات إدارية'),
            'financial_expense' => __('مصروفات مالية'),
            'cost_of_sales' => __('تكلفة المبيعات'),
        ];
    }

    /**
     * Is this the company's inventory account? Inventory is a current asset whatever its code,
     * so the "15xx = fixed assets" fallback of the statements must never catch it.
     */
    public static function isInventoryAccount(?string $category, string $code, int $facilityId): bool
    {
        return $category === 'inventory'
            || $code === \App\Support\PostingAccounts::code($facilityId, \App\Support\PostingAccounts::defaultCode('inventory'));
    }

    /**
     * The account an automatic posting with this default code goes to: the company's mapped
     * account (ربط الحسابات) when it set one, otherwise the account with that code.
     */
    public static function forCode(int $facilityId, string $code): ?self
    {
        return \App\Support\PostingAccounts::mappedAccount($facilityId, $code)
            ?? static::where('facility_id', $facilityId)->where('account_code', $code)->first();
    }

    public static function forCodeOrFail(int $facilityId, string $code): self
    {
        return static::forCode($facilityId, $code)
            ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(static::class, [$code]);
    }

    /** System accounts and accounts used by automatic postings keep their code, type and side. */
    public function isPostingProtected(): bool
    {
        if ($this->is_system) {
            return true;
        }
        $facilityId = (int) $this->facility_id;

        return in_array((int) $this->id, array_values(\App\Support\PostingAccounts::mapFor($facilityId)), true)
            || in_array((int) $this->id, \App\Support\PostingAccounts::cashAccountIds($facilityId) ?? [], true)
            || (\App\Support\PostingAccounts::purposeForCode((string) $this->account_code) !== null && $this->accountingEntries()->exists());
    }

    /** Find (or add under its root) an account the app posts to automatically, e.g. retention accounts. */
    public static function ensure(int $facilityId, string $code, string $nameAr, string $nameEn, string $type, string $category, string $normal): self
    {
        $existing = static::forCode($facilityId, $code);
        if ($existing) {
            return $existing;
        }
        $root = static::where('facility_id', $facilityId)->where('account_code', substr($code, 0, 1) . '000')->first();

        return static::create([
            'facility_id' => $facilityId,
            'account_code' => $code,
            'account_name_ar' => $nameAr,
            'account_name_en' => $nameEn,
            'account_type' => $type,
            'account_category' => $category,
            'normal_balance' => $normal,
            'parent_account_id' => $root?->id,
            'level' => 2,
            'is_active' => true,
            'is_system' => true,
            'opening_balance' => 0,
            'current_balance' => 0,
            'created_by' => \Illuminate\Support\Facades\Auth::id() ?? Facility::whereKey($facilityId)->value('owner_user_id'),
        ]);
    }

    public static function createDefaultAccounts($facilityId, $createdBy)
    {
        $defaultAccounts = [
            // الأصول
            [
                'account_code' => '1000',
                'account_name_ar' => 'الأصول',
                'account_name_en' => 'Assets',
                'account_type' => 'asset',
                'account_category' => 'current_asset',
                'normal_balance' => 'debit',
                'level' => 1,
                'is_system' => true,
            ],
            [
                'account_code' => '1100',
                'account_name_ar' => 'النقدية',
                'account_name_en' => 'Cash',
                'account_type' => 'asset',
                'account_category' => 'current_asset',
                'normal_balance' => 'debit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '1200',
                'account_name_ar' => 'البنوك',
                'account_name_en' => 'Banks',
                'account_type' => 'asset',
                'account_category' => 'current_asset',
                'normal_balance' => 'debit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '1300',
                'account_name_ar' => 'الذمم المدينة',
                'account_name_en' => 'Accounts Receivable',
                'account_type' => 'asset',
                'account_category' => 'current_asset',
                'normal_balance' => 'debit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '1140',
                'account_name_ar' => 'ضريبة مدخلات مستردة',
                'account_name_en' => 'Input VAT Recoverable',
                'account_type' => 'asset',
                'account_category' => 'current_asset',
                'normal_balance' => 'debit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            // الخصوم
            [
                'account_code' => '2000',
                'account_name_ar' => 'الخصوم',
                'account_name_en' => 'Liabilities',
                'account_type' => 'liability',
                'account_category' => 'current_liability',
                'normal_balance' => 'credit',
                'level' => 1,
                'is_system' => true,
            ],
            [
                'account_code' => '2100',
                'account_name_ar' => 'الذمم الدائنة',
                'account_name_en' => 'Accounts Payable',
                'account_type' => 'liability',
                'account_category' => 'current_liability',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '2110',
                'account_name_ar' => 'ضريبة مخرجات مستحقة',
                'account_name_en' => 'Output VAT Payable',
                'account_type' => 'liability',
                'account_category' => 'current_liability',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '2210',
                'account_name_ar' => 'رواتب مستحقة',
                'account_name_en' => 'Salaries Payable',
                'account_type' => 'liability',
                'account_category' => 'current_liability',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            // حقوق الملكية
            [
                'account_code' => '3000',
                'account_name_ar' => 'حقوق الملكية',
                'account_name_en' => 'Equity',
                'account_type' => 'equity',
                'account_category' => 'equity',
                'normal_balance' => 'credit',
                'level' => 1,
                'is_system' => true,
            ],
            [
                'account_code' => '3100',
                'account_name_ar' => 'رأس المال',
                'account_name_en' => 'Capital',
                'account_type' => 'equity',
                'account_category' => 'equity',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '3200',
                'account_name_ar' => 'الأرباح المبقاة (المرحلة)',
                'account_name_en' => 'Retained earnings',
                'account_type' => 'equity',
                'account_category' => 'equity',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '3300',
                'account_name_ar' => 'أرباح (خسائر) العام الحالي — ملخص الدخل',
                'account_name_en' => 'Current year earnings (income summary)',
                'account_type' => 'equity',
                'account_category' => 'equity',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            // الإيرادات
            [
                'account_code' => '4000',
                'account_name_ar' => 'الإيرادات',
                'account_name_en' => 'Revenue',
                'account_type' => 'revenue',
                'account_category' => 'operating_revenue',
                'normal_balance' => 'credit',
                'level' => 1,
                'is_system' => true,
            ],
            [
                'account_code' => '4100',
                'account_name_ar' => 'إيرادات المبيعات',
                'account_name_en' => 'Sales Revenue',
                'account_type' => 'revenue',
                'account_category' => 'operating_revenue',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '4200',
                'account_name_ar' => 'إيرادات الإيجار',
                'account_name_en' => 'Rental Revenue',
                'account_type' => 'revenue',
                'account_category' => 'operating_revenue',
                'normal_balance' => 'credit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            // المصروفات
            [
                'account_code' => '5000',
                'account_name_ar' => 'المصروفات',
                'account_name_en' => 'Expenses',
                'account_type' => 'expense',
                'account_category' => 'operating_expense',
                'normal_balance' => 'debit',
                'level' => 1,
                'is_system' => true,
            ],
            [
                'account_code' => '5100',
                'account_name_ar' => 'مصروفات التشغيل',
                'account_name_en' => 'Operating Expenses',
                'account_type' => 'expense',
                'account_category' => 'operating_expense',
                'normal_balance' => 'debit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
            [
                'account_code' => '5200',
                'account_name_ar' => 'رواتب وأجور',
                'account_name_en' => 'Salaries & Wages',
                'account_type' => 'expense',
                'account_category' => 'operating_expense',
                'normal_balance' => 'debit',
                'parent_account_id' => null,
                'level' => 2,
                'is_system' => true,
            ],
        ];

        foreach ($defaultAccounts as $account) {
            self::create(array_merge($account, [
                'facility_id' => $facilityId,
                'created_by' => $createdBy,
            ]));
        }
    }
}