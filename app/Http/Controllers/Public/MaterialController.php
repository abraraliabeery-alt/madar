<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\City;
use App\Models\MaterialQuoteRequest;
use App\Models\Product;
use App\Services\MaterialCatalog;
use App\Services\NotificationService;
use Illuminate\Http\Request;

/**
 * "مواد البناء": factory and supplier products (products whose category is under MaterialCatalog::ROOT),
 * and the quote requests customers send on them. The platform stands between both sides: the customer's
 * contact details go to the admin, the factory sees the request without them.
 */
class MaterialController extends Controller
{
    public function index(Request $request)
    {
        $rootId = Category::where('system_key', MaterialCatalog::ROOT)->value('id');
        $subCategories = $rootId
            ? Category::with('translations')->where('parent_id', $rootId)->where('is_active', true)->orderBy('id')->get()
            : collect();

        $query = Product::with(['facility', 'category.translations', 'translations', 'offers'])
            ->materials()
            ->where('is_active', true)
            ->where('is_verified', true);

        if ($request->filled('category') && in_array((int) $request->input('category'), MaterialCatalog::categoryIds(), true)) {
            $query->where('category_id', (int) $request->input('category'));
        }
        if ($request->filled('city')) {
            $query->where('city_id', (int) $request->input('city'));
        }
        if ($request->filled('q')) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('q')) . '%';
            $query->where(fn ($q) => $q->whereHas('translations', fn ($t) => $t->where('title', 'like', $term)->orWhere('description', 'like', $term))
                ->orWhereHas('facility', fn ($f) => $f->where('name', 'like', $term)));
        }

        $products = $query->latest('id')->paginate(12)->withQueryString();
        $cityIds = Product::materials()->where('is_active', true)->where('is_verified', true)->distinct()->pluck('city_id');
        $cities = City::whereIn('id', $cityIds)->orderBy('name')->get();

        return view('public.materials.index', compact('products', 'subCategories', 'cities'));
    }

    public function requestQuote(Request $request, Product $product)
    {
        abort_unless($product->isMaterial() && $product->is_active && $product->is_verified, 404);

        // Honeypot: real visitors never fill this hidden field
        if (filled($request->input('website'))) {
            return redirect()->route('public.products.show', $product)->with('quote_requested', true);
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s\-]{8,20}$/'],
            'city' => 'nullable|string|max:100',
            'quantity' => 'required|numeric|min:0.01|max:999999999',
            'notes' => 'nullable|string|max:2000',
            'consent' => 'accepted',
        ], [], [
            'name' => __('الاسم'),
            'phone' => __('رقم الجوال'),
            'city' => __('المدينة'),
            'quantity' => __('الكمية'),
            'notes' => __('ملاحظات'),
            'consent' => __('الموافقة على التواصل'),
        ]);
        unset($data['consent']);

        $quote = MaterialQuoteRequest::create($data + [
            'product_id' => $product->id,
            'facility_id' => $product->facility_id,
            'user_id' => $request->user()?->id,
            'status' => 'new',
        ]);

        $title = $product->getTranslatedTitle() ?: ('#' . $product->id);
        $qty = rtrim(rtrim(number_format((float) $quote->quantity, 2, '.', ''), '0'), '.') . ' ' . MaterialCatalog::unitLabel($product->price_unit);
        NotificationService::notifyAdmins('material_quote_request', 'طلب عرض سعر على: ' . $title . ' — ' . $qty, route('admin.material-quotes.index'));
        // The factory is told about the request, without the customer's contact details
        try {
            $users = $product->facility ? $product->facility->staff()->get() : collect();
            if ($product->facility?->owner) {
                $users = collect($users)->push($product->facility->owner);
            }
            $users = collect($users)->filter()->unique('id');
            if ($users->isNotEmpty()) {
                \Illuminate\Support\Facades\Notification::send($users, new \App\Notifications\GenericNotification(
                    'material_quote_request',
                    'طلب عرض سعر جديد على منتجك: ' . $title . ' — الكمية ' . $qty,
                    ['url' => route('facility.material-quotes.index')]
                ));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('material quote: facility notification failed', ['error' => $e->getMessage()]);
        }

        return redirect()->route('public.products.show', $product)->with('quote_requested', true);
    }
}
