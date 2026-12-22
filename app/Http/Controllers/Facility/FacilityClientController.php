<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The company's client registry + unified account statement. */
class FacilityClientController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(Client $client): Client
    {
        abort_unless((int) $client->facility_id === (int) $this->facility()->id, 404);

        return $client;
    }

    private function rules($facility, ?Client $client = null): array
    {
        return \App\Support\Translations::rules(['name']) + [
            'name' => ['required_without:translations', 'nullable', 'string', 'max:255',
                Rule::unique('clients', 'name')->where('facility_id', $facility->id)->ignore($client?->id)],
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
            'contact_person' => 'nullable|string|max:255',
            'tax_number' => 'nullable|string|max:40',
            'commercial_register_number' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:2000',
            'user_id' => ['nullable', Rule::exists('users', 'id')],
        ];
    }

    public function index(Request $request)
    {
        $facility = $this->facility();

        $clients = Client::where('facility_id', $facility->id)
            ->withCount(['quotes', 'contracts', 'invoices', 'workOrders'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%' . $request->search . '%')
                ->orWhere('phone', 'like', '%' . $request->search . '%')
                ->orWhere('email', 'like', '%' . $request->search . '%')))
            ->latest('id')->paginate(20)->withQueryString();

        return view('facility.clients.index', compact('clients'));
    }

    public function create()
    {
        return view('facility.clients.form', ['client' => new Client()]);
    }

    public function store(Request $request)
    {
        $facility = $this->facility();
        $data = $request->validate($this->rules($facility));
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first();
        // The name may come in any language tab; with none filled the form shows an error instead of failing to save
        if (blank($data['name'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => __('validation.required', ['attribute' => __('validation.attributes.name')])]);
        }

        $client = Client::create($data + ['facility_id' => $facility->id]);
        \App\Support\Translations::syncFromRequest($client, $request, ['name']);

        return redirect()->route('facility.clients.show', $client)->with('success', __('تم إضافة العميل'));
    }

    /** Unified statement: everything the client has with the company. */
    public function show(Client $client)
    {
        $this->own($client);
        $client->load(['user']);

        $quotes = $client->quotes()->latest('id')->limit(20)->get();
        $contracts = $client->contracts()->latest('id')->limit(20)->get();
        $invoices = $client->invoices()->latest('id')->limit(20)->get();
        $workOrders = $client->workOrders()->latest('id')->limit(20)->get();
        $deliveries = $client->deliveryNotes()->latest('id')->limit(20)->get();
        $installations = $client->installationOrders()->latest('id')->limit(20)->get();

        $totals = [
            'contracts' => (float) $client->contracts()->sum('total_amount'),
            'invoiced' => (float) $client->invoices()->where('status', '!=', 'cancelled')->sum('net_amount'),
            'paid' => (float) $client->invoices()->sum('paid_amount'),
            'outstanding' => (float) $client->invoices()->where('status', '!=', 'cancelled')->sum('remaining_amount'),
            'work_orders' => $client->workOrders()->count(),
        ];

        return view('facility.clients.show', compact('client', 'quotes', 'contracts', 'invoices', 'workOrders', 'deliveries', 'installations', 'totals'));
    }

    public function edit(Client $client)
    {
        $this->own($client);

        return view('facility.clients.form', compact('client'));
    }

    public function update(Request $request, Client $client)
    {
        $this->own($client);
        $data = $request->validate($this->rules($this->facility(), $client));
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first() ?? $client->name;
        // The name may come in any language tab; with none filled the form shows an error instead of failing to save
        if (blank($data['name'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => __('validation.required', ['attribute' => __('validation.attributes.name')])]);
        }

        $client->update($data);
        \App\Support\Translations::syncFromRequest($client, $request, ['name']);

        return redirect()->route('facility.clients.show', $client)->with('success', __('تم حفظ بيانات العميل'));
    }

    public function destroy(Client $client)
    {
        $this->own($client);

        $hasDocuments = $client->quotes()->exists() || $client->contracts()->exists()
            || $client->invoices()->exists() || $client->workOrders()->exists()
            || $client->deliveryNotes()->exists() || $client->installationOrders()->exists()
            || $client->sampleOrders()->exists();
        if ($hasDocuments) {
            return back()->withErrors(__('لا يحذف عميل له مستندات — عدل بياناته بدل الحذف'));
        }

        $client->delete();

        return redirect()->route('facility.clients.index')->with('success', __('تم حذف العميل'));
    }
}
