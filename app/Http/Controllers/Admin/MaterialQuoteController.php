<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaterialQuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** All quote requests on building-material products, with the customer's contact details. */
class MaterialQuoteController extends Controller
{
    public function index(Request $request)
    {
        $query = MaterialQuoteRequest::with(['product.translations', 'facility']);
        if ($request->filled('status') && isset(MaterialQuoteRequest::STATUSES[$request->input('status')])) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('search')) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('search')) . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('city', 'like', $term)
                ->orWhereHas('facility', fn ($f) => $f->where('name', 'like', $term)));
        }
        $quotes = $query->latest('id')->paginate(25)->withQueryString();
        $stats = MaterialQuoteRequest::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $statuses = MaterialQuoteRequest::STATUSES;

        return view('admin.material-quotes.index', compact('quotes', 'stats', 'statuses'));
    }

    public function status(Request $request, MaterialQuoteRequest $materialQuote)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(MaterialQuoteRequest::STATUSES))]]);
        $materialQuote->update($data);

        return back()->with('success', 'تم تحديث حالة الطلب');
    }
}
