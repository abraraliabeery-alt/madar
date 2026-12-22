<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminFacilityController;
use App\Http\Controllers\Admin\AdminProductController;
use App\Http\Controllers\Admin\AdminBookingController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminContractController;
use App\Http\Controllers\Admin\AdminOfferController;
use App\Http\Controllers\Admin\AdminFinancialReportController;
use App\Http\Controllers\Admin\AdminCategoryController;

use App\Http\Controllers\Admin\AdminFeatureController;
use App\Http\Controllers\Admin\AdminAttributeController;
use App\Http\Controllers\Admin\AdminFaqController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminUploadController;
use App\Http\Controllers\Admin\AdminFinancialController;
use App\Http\Controllers\Admin\AdminPermissionController;
use App\Http\Controllers\Admin\AdminUserManagementController;
use App\Http\Controllers\Admin\AdminCityController;
use App\Http\Controllers\Admin\AdminNeighborhoodController;
use App\Http\Controllers\Admin\AdminStreetController;
use App\Http\Controllers\Admin\IconPickerController;
use App\Http\Controllers\Admin\AdminPlanLotController;
use App\Http\Controllers\Admin\MenuAdminController;
use App\Http\Controllers\Admin\ProductRequestController as AdminProductRequestController;
use App\Http\Controllers\Admin\MarketingProductRequestController as AdminMarketingProductRequestController;
use App\Http\Controllers\Admin\AdminPdfSettingsController;
use App\Http\Controllers\Admin\AdminThemeSettingsController;

Route::group([], function () {

    // Dashboard
    Route::get('/', fn () => redirect()->route('admin.dashboard'));
    Route::get('/index', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::post('/ai-assistant', [AdminController::class, 'aiAssistant'])->name('ai-assistant');
    Route::get('/statistics', [AdminController::class, 'statistics'])->name('statistics');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::post('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    // Integrations hub (platform level): API usage of every company, suspend/revoke, platform services from .env
    Route::prefix('integrations')->name('integrations.')->controller(\App\Http\Controllers\Admin\AdminIntegrationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/platform/{provider}/test', 'testPlatform')->name('platform.test');
        Route::post('/facilities/{facility}/suspend', 'suspend')->whereNumber('facility')->name('suspend');
        Route::post('/facilities/{facility}/unsuspend', 'unsuspend')->whereNumber('facility')->name('unsuspend');
        Route::post('/keys/{key}/revoke', 'revokeKey')->whereNumber('key')->name('keys.revoke');
        Route::post('/facilities/{facility}/private-webhooks', 'privateWebhooks')->whereNumber('facility')->name('private-webhooks');
    });
    // AI providers: primary provider, keys, models and automatic fallback (OpenAI / Claude / Gemini)
    Route::get('/ai-providers', [\App\Http\Controllers\Admin\AdminAiProvidersController::class, 'edit'])->name('ai-providers.edit');
    Route::post('/ai-providers', [\App\Http\Controllers\Admin\AdminAiProvidersController::class, 'update'])->name('ai-providers.update');
    Route::post('/ai-providers/{provider}/test', [\App\Http\Controllers\Admin\AdminAiProvidersController::class, 'test'])->middleware('throttle:10,1')->name('ai-providers.test');
    Route::get('/pdf-settings', [AdminPdfSettingsController::class, 'edit'])->name('pdf.settings.edit');
    Route::post('/pdf-settings', [AdminPdfSettingsController::class, 'update'])->name('pdf.settings.update');
    Route::get('/theme-settings', [AdminThemeSettingsController::class, 'edit'])->name('theme.settings.edit');
    Route::post('/theme-settings', [AdminThemeSettingsController::class, 'update'])->name('theme.settings.update');
    Route::post('/pdf-settings/ai/suggest-slides', [AdminPdfSettingsController::class, 'suggestCategorySlides'])->name('pdf.settings.ai.suggest-slides');
    Route::post('/pdf-settings/ai/audit-product', [AdminPdfSettingsController::class, 'auditProduct'])->name('pdf.settings.ai.audit-product');
    Route::post('/pdf-settings/ai/suggest-palette', [AdminPdfSettingsController::class, 'suggestPalette'])->name('pdf.settings.ai.suggest-palette');
    Route::get('/logs', [AdminController::class, 'logs'])->name('logs');
    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::post('product-requests/bulk-action', [AdminProductRequestController::class, 'bulkAction'])->name('product-requests.bulk-action');
    Route::post('product-requests/{product_request}/status', [AdminProductRequestController::class, 'updateStatus'])->name('product-requests.status');
    Route::post('product-requests/{product_request}/ai-matches', [AdminProductRequestController::class, 'aiMatches'])->name('product-requests.ai-matches');
    Route::post('product-requests/analyze-text', [AdminProductRequestController::class, 'analyzeText'])->name('product-requests.analyze-text');
    Route::post('product-requests/analyze-image', [AdminProductRequestController::class, 'analyzeImage'])->name('product-requests.analyze-image');
    Route::post('product-requests/import-whatsapp', [AdminProductRequestController::class, 'importWhatsApp'])->name('product-requests.import-whatsapp');
    Route::resource('product-requests', AdminProductRequestController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);

    Route::post('marketing-product-requests/bulk-action', [AdminMarketingProductRequestController::class, 'bulkAction'])->name('marketing-product-requests.bulk-action');
    Route::post('marketing-product-requests/{marketing_product_request}/status', [AdminMarketingProductRequestController::class, 'updateStatus'])->name('marketing-product-requests.status');
    Route::resource('marketing-product-requests', AdminMarketingProductRequestController::class)->only(['index', 'show', 'update', 'destroy']);

    // Owner-submitted projects ("اطرح مشروعك"): review, then publish to the execution marketplace
    Route::get('project-submissions', [\App\Http\Controllers\Admin\ProjectSubmissionController::class, 'index'])->name('project-submissions.index');
    Route::get('material-quotes', [\App\Http\Controllers\Admin\MaterialQuoteController::class, 'index'])->name('material-quotes.index');
    Route::get('referrals', [\App\Http\Controllers\Admin\AdminReferralController::class, 'index'])->name('referrals.index');
    Route::post('material-quotes/{materialQuote}/status', [\App\Http\Controllers\Admin\MaterialQuoteController::class, 'status'])->name('material-quotes.status');
    Route::get('project-submissions/{projectSubmission}', [\App\Http\Controllers\Admin\ProjectSubmissionController::class, 'show'])->name('project-submissions.show');
    Route::put('project-submissions/{projectSubmission}', [\App\Http\Controllers\Admin\ProjectSubmissionController::class, 'update'])->name('project-submissions.update');
    Route::post('project-submissions/{projectSubmission}/publish', [\App\Http\Controllers\Admin\ProjectSubmissionController::class, 'publish'])->name('project-submissions.publish');

    // Menus Management
    Route::get('/menus', [MenuAdminController::class, 'index'])->name('menus.index');
    Route::post('/menus', [MenuAdminController::class, 'update'])->name('menus.update');

    // Users Management
    Route::get('users/statistics', [AdminUserManagementController::class, 'statistics'])->name('users.statistics');
    Route::get('users/export', [AdminUserManagementController::class, 'export'])->name('users.export');
    Route::post('users/export-data', [AdminUserManagementController::class, 'exportData'])->name('users.export-data');
    Route::get('users/activity-logs', [AdminUserManagementController::class, 'activityLogs'])->name('users.activity-logs');
    Route::post('users/bulk-action', [AdminUserManagementController::class, 'bulkAction'])->name('users.bulk-action');
    Route::resource('users', AdminUserController::class);
    Route::post('users/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::post('users/{user}/toggle-verification', [AdminUserController::class, 'toggleVerification'])->name('users.toggle-verification');
    Route::post('users/{user}/assign-role', [AdminUserController::class, 'assignRole'])->name('users.assign-role');
    Route::post('users/{user}/assign-facility', [AdminUserController::class, 'assignFacility'])->name('users.assign-facility');
    Route::get('users/{user}/activity', [AdminUserController::class, 'activity'])->name('users.activity');
    Route::get('users/{user}/details', [AdminUserManagementController::class, 'userDetails'])->name('users.details');

    // Facilities Management
    Route::resource('facilities', AdminFacilityController::class);
    Route::post('facilities/{facility}/toggle-status', [AdminFacilityController::class, 'toggleStatus'])->name('facilities.toggle-status');
    Route::post('facilities/{facility}/toggle-verification', [AdminFacilityController::class, 'toggleVerification'])->name('facilities.toggle-verification');
    Route::post('facilities/{facility}/toggle-featured', [AdminFacilityController::class, 'toggleFeatured'])->name('facilities.toggle-featured');
    Route::post('facilities/{facility}/toggle-ai-assistant', [AdminFacilityController::class, 'toggleAiAssistant'])->name('facilities.toggle-ai-assistant');
    Route::get('facilities/{facility}/products', [AdminFacilityController::class, 'products'])->name('facilities.products');
    Route::get('facilities/{facility}/bookings', [AdminFacilityController::class, 'bookings'])->name('facilities.bookings');

    // Facility Site Management (Pages + Settings)
    Route::prefix('facilities/{facility}/site')->name('facilities.site.')->group(function(){
        // Settings
        Route::get('settings', [\App\Http\Controllers\Admin\FacilitySite\SettingAdminController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [\App\Http\Controllers\Admin\FacilitySite\SettingAdminController::class, 'update'])->name('settings.update');

        // Pages CRUD
        if (class_exists(\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class)) {
            Route::get('pages', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'index'])->name('pages.index');
            Route::get('pages/create', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'create'])->name('pages.create');
            Route::post('pages', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'store'])->name('pages.store');
            Route::get('pages/{page}/edit', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'edit'])->name('pages.edit');
            Route::put('pages/{page}', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'update'])->name('pages.update');
            Route::delete('pages/{page}', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'destroy'])->name('pages.destroy');
            Route::post('pages/{page}/set-home', [\App\Http\Controllers\Admin\FacilitySite\PageAdminController::class, 'setHome'])->name('pages.set-home');
        }
    });

    // Products Management
    Route::get('products/suggest-price', [AdminProductController::class, 'suggestPrice'])->name('products.suggest-price');
    Route::resource('products', AdminProductController::class);
    Route::post('products/{product}/toggle-status', [AdminProductController::class, 'toggleStatus'])->name('products.toggle-status');
    Route::post('products/{product}/toggle-verification', [AdminProductController::class, 'toggleVerification'])->name('products.toggle-verification');
    Route::post('products/{product}/toggle-featured', [AdminProductController::class, 'toggleFeatured'])->name('products.toggle-featured');

    // Plans - Lots management
    Route::prefix('plans/{slug}')->name('plans.')->group(function () {
        Route::get('lots', [AdminPlanLotController::class, 'index'])->name('lots.index');
        Route::post('lots/import', [AdminPlanLotController::class, 'import'])->name('lots.import');
        Route::post('lots/import-from-extraction', [AdminPlanLotController::class, 'importFromExtractionView'])->name('lots.import_from_extraction');
        Route::post('lots/{lot}', [AdminPlanLotController::class, 'update'])->name('lots.update');
    });
    Route::get('products/{product}/gallery', [AdminProductController::class, 'gallery'])->name('products.gallery');
    Route::get('products/{product}/comments', [AdminProductController::class, 'comments'])->name('products.comments');
    Route::get('products/{product}/timeline', [AdminProductController::class, 'timeline'])->name('products.timeline');

    // Bookings Management
    Route::get('bookings/statistics', [AdminBookingController::class, 'statistics'])->name('bookings.statistics');
    Route::get('bookings/export', [AdminBookingController::class, 'export'])->name('bookings.export');
    Route::resource('bookings', AdminBookingController::class);
    Route::post('bookings/{booking}/confirm', [AdminBookingController::class, 'confirm'])->name('bookings.confirm');
    Route::post('bookings/{booking}/unconfirm', [AdminBookingController::class, 'unconfirm'])->name('bookings.unconfirm');
    Route::post('bookings/{booking}/update-payment-status', [AdminBookingController::class, 'updatePaymentStatus'])->name('bookings.update-payment-status');

    // Roles Management
    Route::resource('roles', AdminRoleController::class);
    Route::get('roles/{role}/permissions', [AdminRoleController::class, 'permissions'])->name('roles.permissions');
    Route::post('roles/{role}/permissions', [AdminRoleController::class, 'updatePermissions'])->name('roles.update-permissions');

    // Permissions Management
    Route::get('permissions/statistics', [AdminPermissionController::class, 'statistics'])->name('permissions.statistics');
    Route::get('permissions/export', [AdminPermissionController::class, 'export'])->name('permissions.export');
    Route::resource('permissions', AdminPermissionController::class);
    Route::post('permissions/{permission}/toggle-status', [AdminPermissionController::class, 'toggleStatus'])->name('permissions.toggle-status');

    // Contracts Management
    Route::get('contracts/statistics', [AdminContractController::class, 'statistics'])->name('contracts.statistics');
    Route::get('contracts/export', [AdminContractController::class, 'export'])->name('contracts.export');
    Route::resource('contracts', AdminContractController::class);
    Route::post('contracts/{contract}/toggle-status', [AdminContractController::class, 'toggleStatus'])->name('contracts.toggle-status');
    Route::post('contracts/{contract}/toggle-verification', [AdminContractController::class, 'toggleVerification'])->name('contracts.toggle-verification');
    Route::post('contracts/{contract}/update-status', [AdminContractController::class, 'updateStatus'])->name('contracts.update-status');
    Route::post('contracts/{contract}/cancel', [AdminContractController::class, 'cancel'])->name('contracts.cancel');
    Route::post('contracts/{contract}/record-payment', [AdminContractController::class, 'recordPayment'])->name('contracts.record-payment');
    Route::get('contracts/{contract}/invoices', [AdminContractController::class, 'invoices'])->name('contracts.invoices');
    Route::get('contracts/{contract}/payments', [AdminContractController::class, 'payments'])->name('contracts.payments');
    Route::get('contracts/{contract}/financial-report', [AdminContractController::class, 'financialReport'])->name('contracts.financial-report');

    // Offers Management
    Route::get('offers/statistics', [AdminOfferController::class, 'statistics'])->name('offers.statistics');
    Route::get('offers/export', [AdminOfferController::class, 'export'])->name('offers.export');
    Route::resource('offers', AdminOfferController::class);
    Route::post('offers/{offer}/toggle-status', [AdminOfferController::class, 'toggleStatus'])->name('offers.toggle-status');
    Route::post('offers/{offer}/copy', [AdminOfferController::class, 'copy'])->name('offers.copy');

    // Financial Reports
    Route::prefix('financial')->name('financial.')->group(function () {
        Route::get('/', [AdminFinancialReportController::class, 'index'])->name('index');
        Route::get('/facility-summary', [AdminFinancialReportController::class, 'facilitySummary'])->name('facility-summary');
        Route::get('/revenue', [AdminFinancialReportController::class, 'revenue'])->name('revenue');
        Route::get('/receivables', [AdminFinancialReportController::class, 'receivables'])->name('receivables');
        Route::get('/commissions', [AdminFinancialReportController::class, 'commissions'])->name('commissions');
        Route::get('/payments', [AdminFinancialReportController::class, 'payments'])->name('payments');
        Route::get('/invoices', [AdminFinancialReportController::class, 'invoices'])->name('invoices');
        Route::get('/contracts', [AdminFinancialReportController::class, 'contracts'])->name('contracts');
        Route::get('/customer', [AdminFinancialReportController::class, 'customer'])->name('customer');
        Route::get('/owner', [AdminFinancialReportController::class, 'owner'])->name('owner');
        Route::get('/monthly', [AdminFinancialReportController::class, 'monthly'])->name('monthly');
        Route::get('/yearly', [AdminFinancialReportController::class, 'yearly'])->name('yearly');
        Route::get('/export', [AdminFinancialReportController::class, 'export'])->name('export');
    });

    // Categories Management
    Route::get('categories/check-parent', [AdminCategoryController::class, 'checkParent'])->name('categories.check-parent');
    Route::get('categories/statistics', [AdminCategoryController::class, 'statistics'])->name('categories.statistics');
    Route::resource('categories', AdminCategoryController::class);
    Route::post('categories/{category}/toggle-status', [AdminCategoryController::class, 'toggleStatus'])->name('categories.toggle-status');
    Route::post('categories/{category}/toggle-featured', [AdminCategoryController::class, 'toggleFeatured'])->name('categories.toggle-featured');
    Route::post('categories/reorder', [AdminCategoryController::class, 'reorder'])->name('categories.reorder');



    // Features Management
    Route::get('features/statistics', [AdminFeatureController::class, 'statistics'])->name('features.statistics');
    Route::resource('features', AdminFeatureController::class);
    Route::post('features/{feature}/toggle-status', [AdminFeatureController::class, 'toggleStatus'])->name('features.toggle-status');
    Route::post('features/reorder', [AdminFeatureController::class, 'reorder'])->name('features.reorder');

    // Attributes Management
    Route::get('attributes/statistics', [AdminAttributeController::class, 'statistics'])->name('attributes.statistics');
    Route::resource('attributes', AdminAttributeController::class);
    Route::post('attributes/{attribute}/toggle-required', [AdminAttributeController::class, 'toggleRequired'])->name('attributes.toggle-required');
    Route::post('attributes/{attribute}/toggle-status', [AdminAttributeController::class, 'toggleStatus'])->name('attributes.toggle-status');

    // Business activities catalogue (sectors companies can switch on)
    Route::get('activities', [\App\Http\Controllers\Admin\AdminActivityController::class, 'index'])->name('activities.index');
    Route::post('activities', [\App\Http\Controllers\Admin\AdminActivityController::class, 'store'])->name('activities.store');
    Route::put('activities/{activity}', [\App\Http\Controllers\Admin\AdminActivityController::class, 'update'])->name('activities.update');

    // Cities / Neighborhoods / Streets Management
    Route::resource('cities', AdminCityController::class);
    Route::resource('neighborhoods', AdminNeighborhoodController::class);
    Route::resource('streets', AdminStreetController::class);

    // FAQ Management
    Route::resource('faqs', AdminFaqController::class);
    Route::post('faqs/{faq}/toggle-status', [AdminFaqController::class, 'toggleStatus'])->name('faqs.toggle-status');
    Route::post('faqs/update-order', [AdminFaqController::class, 'updateOrder'])->name('faqs.update-order');

    // Additional Admin Routes
    Route::get('notifications', [AdminController::class, 'notifications'])->name('notifications');
    Route::post('notifications/mark-read', [AdminController::class, 'markNotificationsRead'])->name('notifications.mark-read');
    Route::post('notifications/mark-all-read', [AdminController::class, 'markAllNotificationsRead'])->name('notifications.mark-all-read');
    Route::get('notifications/settings', [AdminController::class, 'notificationSettings'])->name('notifications.settings');
    Route::post('notifications/settings', [AdminController::class, 'updateNotificationSettings'])->name('notifications.settings.update');
    Route::get('notifications/count', [AdminController::class, 'getUnreadNotificationsCount'])->name('notifications.count');
    Route::get('notifications/latest', [AdminController::class, 'getLatestNotifications'])->name('notifications.latest');

    // Search Routes
    Route::get('search/global', [AdminController::class, 'globalSearch'])->name('search.global');
    Route::get('search/results', [AdminController::class, 'searchResults'])->name('search.results');
    Route::get('change-password', [AdminController::class, 'changePassword'])->name('change-password');
    Route::post('change-password', [AdminController::class, 'updatePassword'])->name('change-password.update');

    // Profile Routes
    Route::get('profile', [AdminProfileController::class, 'edit'])->name('profile');
    Route::put('profile', [AdminProfileController::class, 'update'])->name('profile.update');
    Route::get('profile/edit', [AdminProfileController::class, 'edit'])->name('profile.edit');

    // Upload Routes
    Route::post('upload/image', [AdminUploadController::class, 'uploadImage'])->name('upload.image');

    // Icon Picker API
    Route::get('icon-picker/search', [IconPickerController::class, 'search'])->name('icon-picker.search');

    // Enhanced Financial Management System
    Route::prefix('financial')->name('financial.')->group(function () {
        // Main Dashboard
        Route::get('/dashboard', [AdminFinancialController::class, 'dashboard'])->name('dashboard');
        
        // Offers Management
        Route::get('/offers', [AdminFinancialController::class, 'offers'])->name('offers');
        Route::get('/offers/export', [AdminFinancialController::class, 'exportOffers'])->name('offers.export');
        
        // Contracts Management
        Route::get('/contracts', [AdminFinancialController::class, 'contracts'])->name('contracts');
        Route::get('/contracts/export', [AdminFinancialController::class, 'exportContracts'])->name('contracts.export');
        Route::post('/contracts/bulk-action', [AdminFinancialController::class, 'bulkContractAction'])->name('contracts.bulk-action');
        Route::get('/contracts/{id}', [AdminFinancialController::class, 'contractDetails'])->name('contract-details');
        Route::put('/contracts/{id}/status', [AdminFinancialController::class, 'updateContractStatus'])->name('contracts.update-status');
        Route::get('/contracts/{id}/download', [AdminFinancialController::class, 'downloadContract'])->name('contracts.download');
        
        // Payments Management
        Route::get('/payments', [AdminFinancialController::class, 'payments'])->name('payments');
        Route::post('/payments/{id}/confirm', [AdminFinancialController::class, 'confirmPayment'])->name('payments.confirm');
        Route::post('/payments/{id}/reject', [AdminFinancialController::class, 'rejectPayment'])->name('payments.reject');
        Route::get('/payments/export', [AdminFinancialController::class, 'exportPayments'])->name('payments.export');
        
        // Comprehensive Reports
        Route::get('/reports', [AdminFinancialController::class, 'reports'])->name('reports');
        Route::get('/reports/customers', [AdminFinancialController::class, 'customersReport'])->name('customers-report');
        Route::get('/reports/owners', [AdminFinancialController::class, 'ownersReport'])->name('owners-report');
        Route::get('/reports/facilities', [AdminFinancialController::class, 'facilitiesReport'])->name('facilities-report');
        Route::get('/reports/export', [AdminFinancialController::class, 'exportReports'])->name('reports.export');
        
        // Accounting Entries
        Route::get('/accounting-entries', [AdminFinancialController::class, 'accountingEntries'])->name('accounting-entries');
        Route::post('/accounting-entries', [AdminFinancialController::class, 'createAccountingEntry'])->name('accounting-entries.create');
        Route::get('/accounting-entries/export', [AdminFinancialController::class, 'exportAccountingEntries'])->name('accounting-entries.export');
    });
});
