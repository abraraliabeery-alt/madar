<?php

namespace App\Support;

use App\Models\ExecutionRequest;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One rule for every record opened through a URL: it must involve one of the signed-in user's
 * companies. Controllers still scope their own lists; this is the safety net behind them, so a
 * forgotten check in one page can't show another company's record.
 */
class CompanyIsolation
{
    /** Open by design (public tenders), or checked by their own controllers (accounts and company switching). */
    private const SHARED = [ExecutionRequest::class, User::class, Facility::class];

    private static array $companyColumns = [];

    /**
     * Companies the user really works in: owned by them, holding a job role there, employed there, or
     * (older accounts) a member of a company with no recorded owner. A bare facility_user row isn't enough:
     * saving a company as a favorite used to create one.
     *
     * @return array<int>
     */
    public static function companyIds(User $user): array
    {
        $memberOf = DB::table('facility_user')->where('user_id', $user->id)->pluck('facility_id');

        return DB::table('facilities')
            ->where(fn ($q) => $q
                ->where('owner_user_id', $user->id)
                ->orWhereIn('id', DB::table('user_facility_role')->join('roles', 'roles.id', '=', 'user_facility_role.role_id')
                    ->where('user_facility_role.user_id', $user->id)->whereNotNull('roles.facility_id')->select('roles.facility_id'))
                ->orWhereIn('id', DB::table('user_facility_role')->where('user_id', $user->id)->whereNotNull('facility_id')->select('facility_id'))
                ->orWhereIn('id', DB::table('employees')->where('user_id', $user->id)->select('facility_id'))
                ->orWhere(fn ($q) => $q->whereNull('owner_user_id')->whereIn('id', $memberOf)))
            ->pluck('id')->push($user->facility_id)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function allows(User $user, Model $record): bool
    {
        if (in_array($record::class, self::SHARED, true) || $user->hasRole('admin')) {
            return true;
        }

        // facility_id plus the other sides of shared work (partner_facility_id, to_facility_id, …)
        $companies = array_filter(array_map(fn ($column) => $record->getAttribute($column), self::companyColumns($record->getTable())));
        if (!$companies || $record->getAttribute('facility_id') === null) {
            return true;   // no owning company (or a shared workspace item): its controller decides
        }

        $mine = self::companyIds($user);
        if (array_intersect(array_map('intval', $companies), $mine)) {
            return true;
        }

        // Shared projects: the company that owns the project and the partners invited to it work on the same records
        $projectId = $record instanceof \App\Models\Product ? ($record->projectRoot()?->id ?? $record->id) : $record->getAttribute('product_id');

        return $projectId && $mine && (
            DB::table('products')->where('id', $projectId)->whereIn('facility_id', $mine)->exists()
            || DB::table('project_members')->where('product_id', $projectId)->whereIn('member_facility_id', $mine)->exists()
        );
    }

    /** The person is the customer, the owner or the author of this record. */
    public static function isParty(User $user, Model $record): bool
    {
        foreach (['user_id', 'owner_id', 'created_by'] as $column) {
            if (Schema::hasColumn($record->getTable(), $column) && (int) $record->getAttribute($column) === (int) $user->id) {
                return true;
            }
        }

        return false;
    }

    private static function companyColumns(string $table): array
    {
        return self::$companyColumns[$table] ??= array_values(array_filter(
            Schema::getColumnListing($table),
            fn ($column) => $column === 'facility_id' || str_ends_with($column, '_facility_id')
        ));
    }
}
