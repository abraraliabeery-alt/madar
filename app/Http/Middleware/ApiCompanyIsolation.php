<?php

namespace App\Http\Middleware;

use App\Models\Facility;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Support\CompanyIsolation;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Signed-in API calls see only their own records: those of the user's companies, or those the
 * user is a party to. Lists and financial reports are pinned to the user's own company.
 */
class ApiCompanyIsolation
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user || $user->hasRole('admin')) {
            return $next($request);
        }

        foreach ($request->route()->parameters() as $record) {
            if ($record instanceof Model && !$this->allowed($request, $user, $record)) {
                return $this->deny();
            }
        }

        $path = preg_replace('#^api/v1/(facility/)?#', '', $request->path());
        if (str_starts_with($path, 'financial/') || in_array($path, ['contracts', 'legacy-contracts', 'offers/statistics', 'offers/export', 'legacy-offers/statistics', 'legacy-offers/export'], true)) {
            $companies = CompanyIsolation::companyIds($user);
            $asked = $request->input('facility_id');
            if ($asked !== null && !in_array((int) $asked, $companies, true)) {
                return $this->deny();
            }
            if ($companies) {
                $request->merge(['facility_id' => $asked !== null ? (int) $asked : (\App\Support\FacilityAccess::facilityFor($user)?->id ?? $companies[0])]);
            } elseif ($path === 'contracts' && $request->isMethod('GET')) {
                $request->merge(['user_id' => $user->id]);   // a customer lists their own contracts
            } else {
                return $this->deny();
            }
        }

        return $next($request);
    }

    private function allowed(Request $request, User $user, Model $record): bool
    {
        // Listings and company pages are public to read, rate and save; only their company edits them
        if ($record instanceof Facility || $record instanceof User) {
            return true;
        }
        if ($record instanceof Product && !$request->is('api/v1/facility/*')) {
            return true;
        }
        if ($record instanceof Offer && $request->isMethod('GET')) {
            return true;
        }

        if (CompanyIsolation::isParty($user, $record)) {
            return true;
        }

        // A comment or ticket has only an author; anything else needs a company of the user
        return array_key_exists('facility_id', $record->getAttributes()) && $record->getAttribute('facility_id') !== null
            && !$record instanceof \App\Models\Comment
            && CompanyIsolation::allows($user, $record);
    }

    private function deny()
    {
        return response()->json(['success' => false, 'message' => __('غير مصرح لك بالوصول لهذا السجل')], 403);
    }
}
