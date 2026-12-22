<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\MaterialQuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Quote requests customers sent on this facility's building-material products. The customer's name and phone stay
 * with the platform (admin); the facility sees what was asked and answers through the platform.
 */
class FacilityMaterialQuoteController extends Controller
{
    private function facility()
    {
        $facility = Auth::user()->mainFacility();
        abort_unless($facility, 404);

        return $facility;
    }

    public function index(Request $request)
    {
        $facility = $this->facility();
        $query = MaterialQuoteRequest::with(['product.translations'])->where('facility_id', $facility->id);
        if ($request->filled('status') && isset(MaterialQuoteRequest::STATUSES[$request->input('status')])) {
            $query->where('status', $request->input('status'));
        }
        $quotes = $query->latest('id')->paginate(20)->withQueryString();
        $stats = MaterialQuoteRequest::where('facility_id', $facility->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $statuses = MaterialQuoteRequest::STATUSES;

        return view('facility.material-quotes.index', compact('quotes', 'stats', 'statuses'));
    }

    public function status(Request $request, MaterialQuoteRequest $materialQuote)
    {
        abort_unless($materialQuote->facility_id === $this->facility()->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(MaterialQuoteRequest::STATUSES))]]);
        $materialQuote->update($data);

        return back()->with('success', __('تم تحديث حالة الطلب'));
    }
}
