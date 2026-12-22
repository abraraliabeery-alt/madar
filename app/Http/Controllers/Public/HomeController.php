<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Facility;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Status;
use App\Models\Feature;
use App\Models\City;
use App\Models\Page;
use App\Models\ExecutionRequest;

class HomeController extends Controller
{
    /**
     * عرض الصفحة الرئيسية
     */
    public function index(Request $request)
    {
        $featuredProducts = Product::with(['facility', 'category'])->withoutMaterials()
            ->where('is_featured', true)
            ->where('is_active', true)
            ->latest()
            ->take(8)
            ->get();

        $featuredFacilities = Facility::with(['facilityCategory'])
            ->where('is_featured', true)
            ->where('is_active', true)
            ->latest()
            ->take(6)
            ->get();

        $categories = Category::where('is_active', true)
            ->whereNotIn('id', \App\Services\MaterialCatalog::categoryIds())
            ->whereNotNull('parent_id')
            ->withCount(['products' => function ($query) {
                $query->where('is_active', true);
            }])
            ->take(8)
            ->get();

        $searchCategories = Category::where('is_active', true)
            ->whereNotIn('id', \App\Services\MaterialCatalog::categoryIds())
            ->with('translations')
            ->get();
        $searchFeatures = Feature::where('is_active', true)
            ->with('translations')
            ->get();

        $selectedCategoryId = $request->input('category_id');
        $latestProductsQuery = Product::with(['facility', 'category'])->withoutMaterials()
            ->where('is_active', true)
            ->latest();

        if ($selectedCategoryId) {
            $selectedCategory = Category::find($selectedCategoryId);
            if ($selectedCategory) {
                if ($selectedCategory->parent_id === null && $selectedCategory->children()->exists()) {
                    $latestProductsQuery->whereIn('category_id', $selectedCategory->children()->pluck('id'));
                } else {
                    $latestProductsQuery->where('category_id', $selectedCategoryId);
                }
            }
        }

        $latestProducts = $latestProductsQuery->take(12)->get();

        $latestExecutionRequests = ExecutionRequest::query()
            ->with(['translations'])
            ->where('status', 'open')
            ->latest()
            ->take(8)
            ->get();

        // Coming soon products: available in the future
        $comingSoonProducts = Product::with(['facility', 'category'])->withoutMaterials()
            ->where('is_active', true)
            ->where('available_from', '>', now())
            ->orderBy('available_from')
            ->take(6)
            ->get();

        $stats = [
            'total_products' => Product::where('is_active', true)->count(),
            'total_facilities' => Facility::where('is_active', true)->count(),
            'total_categories' => Category::count(),
            'featured_products' => Product::where('is_featured', true)->where('is_active', true)->count(),
        ];

        // Get all active cities with products count
        $featuredCities = City::withCount(['products' => function ($query) {
            $query->where('is_active', true);
        }])
        ->where('is_active', true)
        ->ordered()
        ->get();

        // Get footer links
        $footerLinks = Page::ofType('footer')
            ->active()
            ->ordered()
            ->get();

        // Get main navigation links
        $navLinks = Page::ofType('link')
            ->active()
            ->ordered()
            ->get();

        return view('public.home', compact(
            'featuredProducts',
            'featuredFacilities',
            'categories',
            'searchCategories',
            'searchFeatures',
            'latestProducts',
            'selectedCategoryId',
            'latestExecutionRequests',
            'stats',
            'comingSoonProducts',
            'featuredCities',
            'footerLinks',
            'navLinks'
        ));
    }

    /**
     * عرض صفحة حول الموقع
     */
    public function about()
    {
        return view('public.about');
    }

    /**
     * عرض صفحة الخدمات
     */
    public function services()
    {
        $services = [
            [
                'title' => 'طرح المشاريع والمنافسات',
                'description' => 'أنشئ منافستك وحدد نطاق الأعمال والميزانية والمدة',
                'icon' => 'fas fa-gavel',
                'features' => [
                    'إنشاء منافسة وربطها بالفئة والمدينة',
                    'تحديد الميزانية والمدة والموعد النهائي',
                    'نشر تفاصيل النطاق والمتطلبات',
                    'تحديثات وإشعارات للمنافسات'
                ]
            ],
            [
                'title' => 'استقبال العروض والمقارنة',
                'description' => 'استقبل عروض المقاولين وقارن السعر والمدة والضمان',
                'icon' => 'fas fa-file-invoice-dollar',
                'features' => [
                    'جمع العروض في صفحة واحدة',
                    'مقارنة سعر إجمالي ومدد التنفيذ',
                    'ملاحظات ومرفقات لكل عرض',
                    'تتبع حالات العروض'
                ]
            ],
            [
                'title' => 'التأهيل والاعتماد',
                'description' => 'تأهيل مبدئي والتحقق من جاهزية المقاول قبل الترسية',
                'icon' => 'fas fa-user-check',
                'features' => [
                    'متطلبات تأهيل قابلة للتخصيص',
                    'سجل اعتمادات وخبرات المقاول',
                    'قوائم مختصرة للمنافسات',
                    'شفافية في قرارات التأهيل'
                ]
            ],
            [
                'title' => 'الترسية والعقود والمتابعة',
                'description' => 'ترسية واضحة ثم متابعة التنفيذ عبر مراحل ومحاضر',
                'icon' => 'fas fa-file-contract',
                'features' => [
                    'توثيق قرار الترسية',
                    'بنود وملاحق العقود',
                    'متابعة مراحل التنفيذ',
                    'إدارة التغييرات والتسليمات'
                ]
            ]
        ];

        return view('public.services', compact('services'));
    }

    /**
     * عرض صفحة الفريق
     */
    public function team()
    {
        // Template content with made-up names: hidden until real team data exists.
        if (!config('features.public_placeholder_pages', false)) {
            return redirect()->route('public.home');
        }

        $team = [
            [
                'name' => 'أحمد محمد',
                'position' => 'المدير التنفيذي',
                'description' => 'خبرة 15 عام في إدارة المشاريع',
                'image' => 'team/ceo.jpg',
                'social' => [
                    'linkedin' => '#',
                    'twitter' => '#',
                    'email' => 'ahmed@example.com'
                ]
            ],
            [
                'name' => 'فاطمة علي',
                'position' => 'مدير المبيعات',
                'description' => 'متخصصة في تطوير الأعمال والشراكات',
                'image' => 'team/sales.jpg',
                'social' => [
                    'linkedin' => '#',
                    'twitter' => '#',
                    'email' => 'fatima@example.com'
                ]
            ],
            [
                'name' => 'محمد حسن',
                'position' => 'مدير العمليات',
                'description' => 'خبرة في تشغيل منصات المشاريع والمنافسات',
                'image' => 'team/operations.jpg',
                'social' => [
                    'linkedin' => '#',
                    'twitter' => '#',
                    'email' => 'mohamed@example.com'
                ]
            ],
            [
                'name' => 'سارة أحمد',
                'position' => 'مدير التسويق',
                'description' => 'متخصصة في التسويق الرقمي للمنصات والخدمات',
                'image' => 'team/marketing.jpg',
                'social' => [
                    'linkedin' => '#',
                    'twitter' => '#',
                    'email' => 'sara@example.com'
                ]
            ]
        ];

        return view('public.team', compact('team'));
    }

    /**
     * عرض صفحة الشروط والأحكام
     */
    public function terms()
    {
        return view('public.terms');
    }

    /**
     * عرض صفحة سياسة الخصوصية
     */
    public function privacy()
    {
        return view('public.privacy');
    }

    /**
     * عرض صفحة الأسئلة الشائعة
     */
    public function faq()
    {
        $faqs = [
            [
                'question' => 'ما هي منصة مدار التفاوض؟',
                'answer' => 'منصة سعودية تدير دورة حياة العقار في مكان واحد: الطلبات وعروض الأسعار والعقود والتنفيذ والمشتريات والفواتير والتحصيل والمحاسبة، ثم إدارة الوحدات والصيانة بعد التسليم.'
            ],
            [
                'question' => 'لمن صممت المنصة؟',
                'answer' => 'لشركات المقاولات والمطورين العقاريين وشركات إدارة الأملاك والوساطة والمصانع والموردين. تختار نشاط شركتك فتظهر لك الأقسام التي تخصك فقط.'
            ],
            [
                'question' => 'كم يستغرق تسجيل منشأتي؟',
                'answer' => 'دقيقة واحدة: تدخل برقم جوالك، ثم تكتب اسم المنشأة وتختار نشاطها، وتنتقل مباشرة إلى لوحة التحكم.'
            ],
            [
                'question' => 'هل الفواتير متوافقة مع المتطلبات الضريبية في السعودية؟',
                'answer' => 'تصدر المنصة فاتورة ضريبية مبسطة برمز QR، وتجهز إقرار ضريبة القيمة المضافة وإقرار الزكاة وضريبة الاستقطاع.'
            ],
            [
                'question' => 'هل أستطيع نقل بياناتي من إكسل أو من نظام محاسبة آخر؟',
                'answer' => 'نعم. في لوحة المنشأة أداة لاستيراد البيانات، ويمكن ربط المنصة بأنظمة محاسبة مثل قيود ووافق وأودو.'
            ],
            [
                'question' => 'كيف أتحكم فيما يراه موظفي؟',
                'answer' => 'تحدد لكل موظف دوره وصلاحياته، وتقيده بمشاريع معينة، وتضع حدود اعتماد بالمبالغ تصعد الطلب تلقائيا لمن يملك الصلاحية.'
            ],
            [
                'question' => 'كم سعر الاشتراك؟',
                'answer' => 'يبنى السعر على نشاط شركتك وعدد المستخدمين وعدد الشركات. اطلب عرض سعر من صفحة الباقات ونرسل لك ما يناسبك.'
            ],
            [
                'question' => 'كيف أبحث عن عقار أو مشروع منفذ أو منافسة؟',
                'answer' => 'من الصفحة الرئيسية: بحث سريع بكلمة، أو بحث متقدم بالمدينة والنوع والسعر، أو البحث على الخريطة، أو تصفح سوق التنفيذ.'
            ],
        ];

        return view('public.faq', compact('faqs'));
    }

    /**
     * عرض صفحة خريطة الموقع
     */
    public function sitemap()
    {
        $sitemap = [
            'الرئيسية' => [
                'url' => route('home'),
                'pages' => [
                    'المنتجات المميزة' => route('products.featured'),
                    'المنشآت المميزة' => route('facilities.featured'),
                    'آخر المنتجات' => route('products.latest'),
                ]
            ],
            'المنتجات' => [
                'url' => route('products.index'),
                'pages' => [
                    'البحث' => route('search'),
                    'الفئات' => route('categories.index'),
                    'المناطق' => route('areas.index'),
                ]
            ],
            'المنشآت' => [
                'url' => route('facilities.index'),
                'pages' => [
                    'البحث' => route('facilities.search'),
                    'الفئات' => route('facility.categories.index'),
                ]
            ],
            'الخدمات' => [
                'url' => route('services'),
                'pages' => [
                    'بيع العقارات' => route('services.sale'),
                    'تأجير العقارات' => route('services.rent'),
                    'إدارة المنشآت' => route('services.management'),
                    'الاستشارات' => route('services.consulting'),
                ]
            ],
            'حول الموقع' => [
                'url' => route('about'),
                'pages' => [
                    'الفريق' => route('team'),
                    'الأسئلة الشائعة' => route('faq'),
                    'الشروط والأحكام' => route('terms'),
                    'سياسة الخصوصية' => route('privacy'),
                ]
            ],
            'التواصل' => [
                'url' => route('contact'),
                'pages' => [
                    'طلب عرض سعر' => route('contact.quote'),
                    'الشكاوى والاقتراحات' => route('contact.feedback'),
                ]
            ]
        ];

        return view('public.sitemap', compact('sitemap'));
    }

    public function investmentProperties(Request $request)
    {
        $searchCategories = Category::where('is_active', true)
            ->whereNotIn('id', \App\Services\MaterialCatalog::categoryIds())
            ->with('translations')
            ->get();
        $searchFeatures = Feature::where('is_active', true)
            ->with('translations')
            ->get();

        $investmentCategoryId = CategoryTranslation::query()
            ->where(function ($q) {
                $q->where(function ($q) {
                    $q->where('name', 'like', '%أراضي%')
                        ->where('name', 'like', '%استثمار%');
                })->orWhere(function ($q) {
                    $q->where('name', 'like', '%اراضي%')
                        ->where('name', 'like', '%استثمار%');
                });
            })
            ->value('category_id');

        // Collect root + all descendants (not only direct children)
        $investmentCategoryIds = collect();
        if ($investmentCategoryId) {
            $investmentCategoryIds = collect([$investmentCategoryId]);

            $queue = collect([$investmentCategoryId]);
            while ($queue->isNotEmpty()) {
                $children = Category::whereIn('parent_id', $queue)->pluck('id');
                $new = $children->diff($investmentCategoryIds);
                if ($new->isEmpty()) {
                    break;
                }
                $investmentCategoryIds = $investmentCategoryIds->merge($new);
                $queue = $new;
            }
        }

        // Also include the specific category id=7 (requested for this page)
        if (Category::where('id', 7)->where('is_active', true)->exists()) {
            $investmentCategoryIds = $investmentCategoryIds->merge([7])->unique()->values();
        }

        // Hard stop: do not show unrelated products if the investment category wasn't found
        if ($investmentCategoryIds->isEmpty()) {
            $featuredInvestmentProperties = collect();
            $latestInvestmentProperties = collect();
            $stats = [
                'properties' => 0,
                'developers' => 0,
                'offers' => 0,
            ];

            return view('public.investment-properties', compact(
                'searchCategories',
                'searchFeatures',
                'featuredInvestmentProperties',
                'latestInvestmentProperties',
                'stats'
            ));
        }

        $baseInvestmentProductsQuery = Product::query()
            ->where('is_active', true)
            ->where('is_verified', true)
            ->withActiveOffers()
            ->whereIn('category_id', $investmentCategoryIds);

        $featuredInvestmentProperties = (clone $baseInvestmentProductsQuery)
            ->with(['facility', 'category', 'offers'])
            ->where('is_featured', true)
            ->latest()
            ->take(8)
            ->get();

        $latestInvestmentProperties = (clone $baseInvestmentProductsQuery)
            ->with(['facility', 'category', 'offers'])
            ->latest()
            ->take(12)
            ->get();

        $investmentProductIds = (clone $baseInvestmentProductsQuery)->pluck('id');
        $investmentFacilityIds = Product::whereIn('id', $investmentProductIds)->pluck('facility_id')->filter()->unique();

        $stats = [
            'properties' => $investmentProductIds->count(),
            'developers' => Facility::whereIn('id', $investmentFacilityIds)->where('is_active', true)->where('is_verified', true)->count(),
            'offers' => \App\Models\Offer::whereIn('product_id', $investmentProductIds)->where('is_active', true)->count(),
        ];

        return view('public.investment-properties', compact(
            'searchCategories',
            'searchFeatures',
            'featuredInvestmentProperties',
            'latestInvestmentProperties',
            'stats'
        ));
    }
}
