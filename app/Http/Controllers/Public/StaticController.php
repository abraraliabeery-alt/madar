<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class StaticController extends Controller
{
    /**
     * How it works page
     */
    public function howItWorks()
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.how-it-works');
    }

    /**
     * Suppliers page
     */
    public function suppliers(Request $request)
    {
        return $this->facilityDirectory($request, 'supplier');
    }

    /**
     * Factories page
     */
    public function factories(Request $request)
    {
        return $this->facilityDirectory($request, 'factory');
    }

    /**
     * Pricing page
     */
    public function pricing()
    {
        return view('public.static.pricing');
    }

    /**
     * Testimonials page
     */
    public function testimonials()
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.testimonials');
    }

    /**
     * Blog listing page
     */
    public function blog()
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.blog');
    }

    /**
     * Blog post page
     */
    public function blogPost($post)
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.blog-post', compact('post'));
    }

    /**
     * News listing page
     */
    public function news()
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.news');
    }

    /**
     * News article page
     */
    public function newsArticle($article)
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.news-article', compact('article'));
    }

    /**
     * Careers page
     */
    public function careers()
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.careers');
    }

    /**
     * Job details page
     */
    public function jobDetails($job)
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        return view('public.static.job-details', compact('job'));
    }

    /**
     * Apply for job
     */
    public function applyForJob(Request $request, $job)
    {
        if ($redirect = $this->hidePlaceholderPage()) {
            return $redirect;
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email',
            'phone' => 'required|string',
            'cv' => 'required|file|mimes:pdf,doc,docx|max:2048',
            'cover_letter' => 'nullable|string',
        ]);

        // Handle job application logic here

        return redirect()->back()->with('success', __('تم إرسال طلب التوظيف بنجاح'));
    }

    /**
     * Terms of service page
     */
    public function terms()
    {
        return view('public.static.terms');
    }

    /**
     * Privacy policy page
     */
    public function privacy()
    {
        return view('public.static.privacy');
    }

    /**
     * Cookie policy page
     */
    public function cookies()
    {
        return view('public.static.cookies');
    }

    /**
     * Advertising policy page
     */
    public function advertising()
    {
        return view('public.static.advertising');
    }

    /**
     * Generic dynamic page handler for any public.* route
     * This method will handle routes like public.cities.index, public.terms, etc.
     */
    public function dynamicPage($slug)
    {
        // Handle special cases for cities
        if ($slug === 'cities') {
            return $this->citiesIndex();
        }

        // Try to find a page with this slug
        $page = \App\Models\Page::where('slug', $slug)->first();
        
        if ($page) {
            // If it's a link type page, redirect to the URL
            if ($page->type === 'link' && $page->url) {
                return redirect($page->url);
            }
            
            // Otherwise, show the page content
            return view('public.static.page', compact('page'));
        }

        // If no page found, try to handle as a model index
        if ($slug === 'cities') {
            return $this->citiesIndex();
        }

        // If nothing found, return 404
        abort(404);
    }

    /**
     * Cities index page
     */
    public function citiesIndex()
    {
        $cities = \App\Models\City::active()->featured()->ordered()->take(6)->get();
        return view('public.cities.index', compact('cities'));
    }

    /**
     * These pages still hold template content (made-up team, testimonials, posts, jobs).
     * Until real content exists they redirect to the home page.
     * Set features.public_placeholder_pages = true to show them again.
     */
    private function hidePlaceholderPage()
    {
        if (config('features.public_placeholder_pages', false)) {
            return null;
        }

        return redirect()->route('public.home');
    }

    /**
     * Public directory of verified facilities whose category is a supplier or a factory.
     * Categories are matched by name (Arabic or English), since they are admin-managed data.
     */
    private function facilityDirectory(Request $request, string $type)
    {
        $keywords = $type === 'factory'
            ? ['مصنع', 'مصانع', 'factory', 'factories', 'manufactur']
            : ['مورد', 'موردين', 'موردون', 'supplier', 'vendor'];

        $categoryIds = \App\Models\FacilityCategory::query()
            ->where('is_active', true)
            ->where(function ($q) use ($keywords) {
                foreach ($keywords as $word) {
                    $q->orWhere('name', 'like', '%' . $word . '%')
                      ->orWhere('display_name', 'like', '%' . $word . '%')
                      ->orWhereHas('translations', fn ($t) => $t->where('name', 'like', '%' . $word . '%'));
                }
            })
            ->pluck('id');

        $query = \App\Models\Facility::query()
            ->with(['facilityCategory', 'city'])
            ->where('is_active', true)
            ->where('is_verified', true)
            ->whereIn('facility_category_id', $categoryIds);

        if ($search = trim((string) $request->input('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('description', 'like', '%' . $search . '%')
                  ->orWhere('address', 'like', '%' . $search . '%');
            });
        }

        if ($cityId = $request->integer('city_id')) {
            $query->where('city_id', $cityId);
        }

        $facilities = $query->orderByDesc('rating')->orderBy('name')->paginate(12)->withQueryString();

        $cities = \App\Models\City::query()
            ->whereIn('id', \App\Models\Facility::query()
                ->where('is_active', true)->where('is_verified', true)
                ->whereIn('facility_category_id', $categoryIds)
                ->whereNotNull('city_id')->pluck('city_id'))
            ->get();

        return view('public.static.directory', [
            'type' => $type,
            'facilities' => $facilities,
            'cities' => $cities,
        ]);
    }
}
