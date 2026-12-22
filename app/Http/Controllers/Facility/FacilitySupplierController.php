<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The company's own supplier register. */
class FacilitySupplierController extends Controller
{
    private function facility()
    {
        return Auth::user()->mainFacility() ?? abort(404);
    }

    private function own(Supplier $supplier): Supplier
    {
        abort_unless((int) $supplier->facility_id === (int) $this->facility()->id, 404);

        return $supplier;
    }

    private function rules(): array
    {
        return \App\Support\Translations::rules(['name']) + [
            'name' => 'required_without:translations|nullable|string|max:255',
            'category' => 'nullable|string|max:100',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'vat_number' => ['nullable', 'regex:/^3\d{13}3$/'],
            'cr_number' => 'nullable|string|max:20',
            'iban' => ['nullable', 'regex:/^SA\d{22}$/'],
            'address' => 'nullable|string|max:1000',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string|max:2000',
            'is_active' => 'nullable|boolean',
        ];
    }

    private function clean(Request $request): array
    {
        $request->merge([
            'iban' => $request->filled('iban') ? strtoupper(preg_replace('/\s+/', '', (string) $request->iban)) : null,
            'vat_number' => $request->filled('vat_number') ? preg_replace('/\s+/', '', (string) $request->vat_number) : null,
        ]);

        return $request->validate($this->rules(), [
            'vat_number.regex' => __('الرقم الضريبي 15 رقما يبدأ وينتهي بـ 3'),
            'iban.regex' => __('الآيبان السعودي يبدأ بـ SA ويتبعه 22 رقما'),
        ]);
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $suppliers = Supplier::where('facility_id', $facility->id)
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%' . $request->search . '%')
                ->orWhere('category', 'like', '%' . $request->search . '%')
                ->orWhere('phone', 'like', '%' . $request->search . '%')))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->withCount('purchaseOrders')
            ->withSum(['purchaseOrders as purchased_total' => fn ($q) => $q->whereNotIn('status', ['draft', 'cancelled'])], 'total')
            ->orderBy('name')->paginate(20)->withQueryString();
        $editing = $request->filled('edit') ? Supplier::where('facility_id', $facility->id)->find($request->edit) : null;

        return view('facility.suppliers.index', compact('suppliers', 'editing'));
    }

    public function store(Request $request)
    {
        $data = $this->clean($request);
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first();
        $supplier = Supplier::create($data + ['facility_id' => $this->facility()->id, 'is_active' => true]);
        \App\Support\Translations::syncFromRequest($supplier, $request, ['name']);

        return redirect()->route('facility.suppliers.index')->with('success', __('تمت إضافة المورد'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $this->own($supplier);
        $data = $this->clean($request);
        $data['name'] ??= collect($data['translations'] ?? [])->pluck('name')->filter()->first() ?? $supplier->name;
        $supplier->update($data + ['is_active' => $request->boolean('is_active')]);
        \App\Support\Translations::syncFromRequest($supplier, $request, ['name']);

        return redirect()->route('facility.suppliers.index')->with('success', __('تم حفظ المورد'));
    }

    public function destroy(Supplier $supplier)
    {
        $this->own($supplier);
        if ($supplier->isUsed()) {
            $supplier->update(['is_active' => false]);

            return redirect()->route('facility.suppliers.index')->with('success', __('المورد مرتبط بأوامر أو عروض، فتم إيقافه بدل حذفه'));
        }
        $supplier->delete();

        return redirect()->route('facility.suppliers.index')->with('success', __('تم حذف المورد'));
    }
}
