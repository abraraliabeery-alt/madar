<?php

namespace App\Http\Controllers\Integration\V1;

use App\Http\Resources\Integration\AccountResource;
use App\Http\Resources\Integration\CustomerResource;
use App\Http\Resources\Integration\EmployeeResource;
use App\Http\Resources\Integration\JournalEntryResource;
use App\Http\Resources\Integration\PaymentCertificateResource;
use App\Http\Resources\Integration\ProjectResource;
use App\Http\Resources\Integration\SupplierResource;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use Illuminate\Http\Request;

/** Read-only resources of the integration API. */
class ReadController extends Controller
{
    // ---------------------------------------------------------------- customers / tenants
    public function customers(Request $request)
    {
        $query = $this->scoped($request, Tenant::class)->with('translations');

        return $this->listResponse($request, $query, CustomerResource::class);
    }

    public function customer(Request $request, $id)
    {
        $m = $this->scoped($request, Tenant::class)->with('translations')->whereKey((int) $id)->first();

        return $m ? $this->one($m, CustomerResource::class) : $this->notFound();
    }

    // ---------------------------------------------------------------- suppliers
    public function suppliers(Request $request)
    {
        return $this->listResponse($request, $this->scoped($request, Supplier::class), SupplierResource::class);
    }

    public function supplier(Request $request, $id)
    {
        $m = $this->scoped($request, Supplier::class)->whereKey((int) $id)->first();

        return $m ? $this->one($m, SupplierResource::class) : $this->notFound();
    }

    // ---------------------------------------------------------------- projects (top-level products)
    public function projects(Request $request)
    {
        $query = $this->scoped($request, Product::class)->projects()->with('translations');

        return $this->listResponse($request, $query, ProjectResource::class);
    }

    public function project(Request $request, $id)
    {
        $facilityId = $this->facilityId($request);
        $project = $this->scoped($request, Product::class)->projects()->with('translations')->whereKey((int) $id)->first();
        if (!$project) {
            return $this->notFound();
        }

        $contractIds = Contract::where('facility_id', $facilityId)->where('product_id', $project->id)->pluck('id');
        $invoices = Invoice::where('facility_id', $facilityId)->whereIn('contract_id', $contractIds)
            ->whereNotIn('status', ['draft', 'cancelled'])->where('invoice_type', '!=', 'purchase');
        $project->integration_financials = [
            'contract_value' => number_format((float) Contract::whereIn('id', $contractIds)->sum('total_amount'), 2, '.', ''),
            'invoiced' => number_format((float) (clone $invoices)->sum('net_amount'), 2, '.', ''),
            'collected' => number_format((float) (clone $invoices)->sum('paid_amount'), 2, '.', ''),
            'outstanding' => number_format((float) (clone $invoices)->sum('remaining_amount'), 2, '.', ''),
            'contracts_count' => $contractIds->count(),
        ];

        return $this->one($project, ProjectResource::class);
    }

    // ---------------------------------------------------------------- payment certificates
    public function certificates(Request $request)
    {
        $this->validateInput($request, ['status' => 'nullable|string|max:20', 'project_id' => 'nullable|integer']);

        return $this->listResponse($request, $this->scoped($request, PaymentCertificate::class), PaymentCertificateResource::class, function ($q) use ($request) {
            $q->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
              ->when($request->filled('project_id'), fn ($q) => $q->where('product_id', (int) $request->input('project_id')));
        });
    }

    public function certificate(Request $request, $id)
    {
        $m = $this->scoped($request, PaymentCertificate::class)->with('items')->whereKey((int) $id)->first();

        return $m ? $this->one($m, PaymentCertificateResource::class) : $this->notFound();
    }

    // ---------------------------------------------------------------- journal entries (read-only)
    public function journals(Request $request)
    {
        $this->validateInput($request, ['from' => 'nullable|date', 'to' => 'nullable|date', 'status' => 'nullable|in:draft,posted,reversed', 'include_lines' => 'nullable|boolean']);
        $query = $this->scoped($request, JournalEntry::class);
        if ($request->boolean('include_lines')) {
            $query->with('lines.account:id,account_code');
        }

        return $this->listResponse($request, $query, JournalEntryResource::class, function ($q) use ($request) {
            $q->when($request->filled('from'), fn ($q) => $q->whereDate('entry_date', '>=', $request->input('from')))
              ->when($request->filled('to'), fn ($q) => $q->whereDate('entry_date', '<=', $request->input('to')))
              ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
        });
    }

    public function journal(Request $request, $id)
    {
        $m = $this->scoped($request, JournalEntry::class)->with('lines.account:id,account_code')->whereKey((int) $id)->first();

        return $m ? $this->one($m, JournalEntryResource::class) : $this->notFound();
    }

    // ---------------------------------------------------------------- chart of accounts (read-only)
    public function accounts(Request $request)
    {
        return $this->listResponse($request, $this->scoped($request, ChartOfAccount::class), AccountResource::class);
    }

    // ---------------------------------------------------------------- employees (read-only)
    public function employees(Request $request)
    {
        return $this->listResponse($request, $this->scoped($request, Employee::class)->with('translations'), EmployeeResource::class);
    }

    public function employee(Request $request, $id)
    {
        $m = $this->scoped($request, Employee::class)->with('translations')->whereKey((int) $id)->first();

        return $m ? $this->one($m, EmployeeResource::class) : $this->notFound();
    }
}
