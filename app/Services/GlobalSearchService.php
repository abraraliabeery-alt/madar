<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Lead;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ReProject;
use App\Models\ReSale;
use App\Models\ReUnit;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * One search box for the whole company (Ctrl+K): projects, units and properties (by title or any attribute value — a Wafi
 * licence, a unit number, a plot number), contracts, invoices, journal entries, unit sales, purchase orders, employees,
 * leads and fixed assets. A result is offered only when the user may open its page.
 */
class GlobalSearchService
{
    public const PER_TYPE = 5;

    /** @return array<int, array{type:string,label:string,sub:string,url:string,icon:string}> */
    public function search(User $user, int $facilityId, string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $out = [];
        // a member limited to their assigned projects only finds records of those projects
        $add = function (string $route, $params, string $type, string $label, string $sub, string $icon, $projectId = null) use (&$out, $user) {
            if (!Route::has($route) || !FacilityAccess::allows($user, $route, 'GET')
                || ($projectId && !FacilityAccess::canSeeProject($user, $projectId))) {
                return;
            }
            $out[] = ['type' => $type, 'label' => $label, 'sub' => $sub, 'url' => route($route, $params), 'icon' => $icon];
        };

        // Products: title, or any attribute value (Wafi licence, unit number, area...)
        $products = Product::with('translations')->where('facility_id', $facilityId)
            ->where(fn ($w) => $w->whereHas('translations', fn ($t) => $t->where('title', 'like', $like))
                ->orWhereIn('id', DB::table('attribute_values')->where('entity_type', 'product')->whereRaw(\App\Support\ProductAttributes::valueSql() . ' like ?', [$like])->select('entity_id')))
            ->limit(self::PER_TYPE * 2)->get();
        $reProjects = ReProject::whereIn('product_id', $products->pluck('id'))->pluck('product_id')->flip();
        $reUnits = ReUnit::whereIn('unit_product_id', $products->pluck('id'))->pluck('product_id', 'unit_product_id');
        foreach ($products->take(self::PER_TYPE * 2) as $p) {
            $title = $p->getTranslatedTitle() ?: ('#' . $p->id);
            if (FacilityAccess::projectScoped($user) && !FacilityAccess::canSeeProject($user, $p->projectRoot()?->id ?? $p->id)) {
                continue;
            }
            if (isset($reProjects[$p->id])) {
                $add('facility.accounting.real-estate.show', $p->id, __('مشروع تطوير'), $title, '', 'fa-city');
            } elseif (isset($reUnits[$p->id])) {
                $add('facility.accounting.real-estate.show', $reUnits[$p->id], __('وحدة'), $title, optional(Product::find($reUnits[$p->id]))->title ?? '', 'fa-door-open');
            } elseif (\App\Support\ContractingLedger::isContractor($facilityId) && $p->isProject()) {
                $add('facility.projects.show', $p->id, __('مشروع'), $title, '', 'fa-helmet-safety');
            } else {
                $add('facility.products.show', $p->id, __('عقار'), $title, '', 'fa-building');
            }
        }

        foreach (Contract::where('facility_id', $facilityId)->where('contract_number', 'like', $like)->limit(self::PER_TYPE)->get() as $c) {
            $add('facility.contracts.show', $c->id, __('عقد'), $c->contract_number, '', 'fa-file-signature', $c->product_id);
        }
        foreach (Invoice::where('facility_id', $facilityId)->where('invoice_number', 'like', $like)->limit(self::PER_TYPE)->get() as $i) {
            $add('facility.invoices.show', $i->id, __('فاتورة'), $i->invoice_number, number_format((float) $i->net_amount, 2), 'fa-file-invoice', $i->contract?->product_id);
        }
        foreach (JournalEntry::where('facility_id', $facilityId)->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('description', 'like', $like))->latest('id')->limit(self::PER_TYPE)->get() as $j) {
            $add('facility.accounting.journals.show', $j->id, __('قيد'), (string) $j->number, \Illuminate\Support\Str::limit((string) $j->description, 60), 'fa-book');
        }
        foreach (ReSale::with('project.product.translations')->where('facility_id', $facilityId)
            ->where(fn ($w) => $w->where('contract_number', 'like', $like)->orWhere('buyer_name', 'like', $like)->orWhere('buyer_id_number', 'like', $like))
            ->limit(self::PER_TYPE)->get() as $s) {
            $add('facility.accounting.real-estate.show', $s->product_id, __('عقد بيع وحدة'), $s->contract_number . ' — ' . $s->buyer_name, $s->project?->name ?? '', 'fa-handshake', $s->product_id);
        }
        foreach (PurchaseOrder::where('facility_id', $facilityId)->where(fn ($w) => $w->where('reference', 'like', $like)->orWhere('supplier_name', 'like', $like))->limit(self::PER_TYPE)->get() as $po) {
            $add('facility.procurement.show', $po->id, __('أمر شراء'), (string) ($po->reference ?: ('#' . $po->id)), (string) $po->supplier_name, 'fa-cart-shopping', $po->product_id);
        }
        foreach (Employee::with('user')->where('facility_id', $facilityId)
            ->where(fn ($w) => $w->where('employee_number', 'like', $like)->orWhere('id_number', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)))
            ->limit(self::PER_TYPE)->get() as $e) {
            $add('facility.hr.employees.show', $e->id, __('موظف'), (string) ($e->user?->name ?: $e->employee_number), (string) $e->employee_number, 'fa-id-badge');
        }
        foreach (Lead::where('facility_id', $facilityId)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like))->limit(self::PER_TYPE)->get() as $l) {
            $add('facility.leads.show', $l->id, __('عميل محتمل'), (string) $l->name, (string) $l->phone, 'fa-user-plus');
        }
        foreach (FixedAsset::where('facility_id', $facilityId)->where(fn ($w) => $w->where('asset_number', 'like', $like)->orWhere('serial_number', 'like', $like))->limit(self::PER_TYPE)->get() as $a) {
            $add('facility.accounting.fixed-assets.show', $a->id, __('أصل ثابت'), (string) $a->asset_number, (string) $a->serial_number, 'fa-truck-monster');
        }

        return $out;
    }
}
