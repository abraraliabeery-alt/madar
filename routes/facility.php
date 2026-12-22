<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Facility\FacilityController;
use App\Http\Controllers\Facility\FacilityProductController;
use App\Http\Controllers\Facility\FacilityBookingController;
use App\Http\Controllers\Facility\FacilityOfferController;
use App\Http\Controllers\Facility\FacilityContractController;
use App\Http\Controllers\Facility\FacilityInvoiceController;
use App\Http\Controllers\Facility\FacilityPaymentController;
use App\Http\Controllers\Facility\FacilityFinancialReportController;
use App\Http\Controllers\Facility\FacilityFinancialController;
use App\Http\Controllers\Facility\AccountingController;
use App\Http\Controllers\Facility\AccountingControlsController;
use App\Http\Controllers\Facility\ChartOfAccountController;
use App\Http\Controllers\Facility\AccountingPeriodController;
use App\Http\Controllers\Facility\TaxRateController;
use App\Http\Controllers\Facility\BudgetController;
use App\Http\Controllers\Facility\FinancialReportController;
use App\Http\Controllers\Facility\FacilityUserController;
use App\Http\Controllers\FacilityCustomizationController;
use App\Http\Controllers\Facility\FacilityTaskController;
use App\Http\Controllers\Facility\FacilityHrController;
use App\Http\Controllers\Facility\FacilityContractingController;
use App\Http\Controllers\Facility\FacilityProcurementController;

use App\Http\Controllers\Facility\FacilityAppointmentController;
use App\Http\Controllers\Facility\FacilityRentalsReportController;
use App\Http\Controllers\Facility\FacilitySmartBrokerController;
use App\Http\Controllers\Facility\ProductLifecycleController;
use App\Http\Controllers\Facility\FacilityExecutionRequestController;
use App\Http\Controllers\Facility\FacilityProjectController;
use App\Http\Controllers\Facility\FacilityVisitController;
use App\Http\Controllers\Facility\FacilityQuoteController;
use App\Http\Controllers\Facility\FacilityTenderController;

Route::group([], function () {

    // Dashboard
    Route::get('notifications/feed', function (\Illuminate\Http\Request $request) {
        $unread = $request->user()->unreadNotifications();
        $count = (clone $unread)->count();
        $items = $unread->reorder()->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get()->map(fn ($n) => [
            'id' => $n->id, 'message' => $n->data['message'] ?? __('إشعار جديد'),
            'url' => $n->data['action_url'] ?? $n->data['url'] ?? null,
            'urgent' => (bool) ($n->data['urgent'] ?? false),
        ]);
        return response()->json(compact('count', 'items'))->header('Cache-Control', 'private, no-store');
    })->middleware('throttle:60,1')->name('notifications.feed');
    Route::post('notifications/device', [\App\Http\Controllers\Facility\EmployeeDeviceController::class, 'store'])->middleware('throttle:20,1')->name('notifications.device');
    Route::delete('notifications/device', [\App\Http\Controllers\Facility\EmployeeDeviceController::class, 'destroy'])->middleware('throttle:20,1')->name('notifications.device.remove');

    Route::get('/', [FacilityController::class, 'dashboard'])->name('dashboard');
    Route::get('/index', [FacilityController::class, 'dashboard'])->name('index');
    Route::get('/home-v2', [FacilityController::class, 'homeV2'])->name('home-v2');
    Route::get('/group', [FacilityController::class, 'group'])->name('group');
    Route::get('/statistics', [FacilityController::class, 'statistics'])->name('statistics');
    // Phone-first hub for site staff (الميدان)
    Route::get('field', [\App\Http\Controllers\Facility\FacilityFieldController::class, 'index'])->name('field');
    Route::get('/settings', [FacilityController::class, 'settings'])->name('settings');
    Route::post('/settings', [FacilityController::class, 'updateSettings'])->name('settings.update');
    // Integration API (enterprise): API keys, webhooks — owner/admin only (no FacilityAccess rule → owner level)
    // Data migration wizard (Excel/CSV): template, column mapping, validation report, all-or-nothing commit, batch rollback
    Route::prefix('data-import')->name('data-import.')->controller(\App\Http\Controllers\Facility\DataImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template/{entity}', 'template')->where('entity', '[a-z_]+')->name('template');
        Route::post('/', 'store')->name('store');
        Route::get('/{token}', 'map')->where('token', '[A-Za-z0-9]{24}')->name('map');
        Route::post('/{token}/check', 'check')->where('token', '[A-Za-z0-9]{24}')->name('check');
        Route::post('/{token}/commit', 'commit')->where('token', '[A-Za-z0-9]{24}')->name('commit');
        Route::post('/batches/{batch}/rollback', 'rollback')->whereNumber('batch')->name('rollback');
    });
    if (config('features.facility_integrations_v1')) {
    Route::prefix('integrations')->name('integrations.')->controller(\App\Http\Controllers\Facility\IntegrationSettingsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/docs', 'docs')->name('docs');
        Route::post('/keys', 'storeKey')->name('keys.store');
        Route::post('/keys/{id}/revoke', 'revokeKey')->whereNumber('id')->name('keys.revoke');
        Route::post('/webhooks', 'storeEndpoint')->name('webhooks.store');
        Route::put('/webhooks/{id}', 'updateEndpoint')->whereNumber('id')->name('webhooks.update');
        Route::post('/webhooks/{id}/rotate-secret', 'rotateSecret')->whereNumber('id')->name('webhooks.rotate');
        Route::delete('/webhooks/{id}', 'destroyEndpoint')->whereNumber('id')->name('webhooks.destroy');
        Route::post('/deliveries/{id}/resend', 'resendDelivery')->whereNumber('id')->name('deliveries.resend');
        Route::get('/connections/{provider}', 'showConnection')->name('connections.show');
        Route::put('/connections/{provider}', 'saveConnection')->name('connections.save');
        Route::post('/connections/{provider}/test', 'testConnection')->name('connections.test');
        Route::post('/connections/{provider}/toggle', 'toggleConnection')->name('connections.toggle');
        Route::post('/connections/{provider}/actions/{action}', 'runAction')->name('connections.action');
    });
    // Sign-in at the service (OAuth), accounting-system import into the migration wizard, cloud-drive sync and backup
    Route::prefix('integrations')->name('integrations.')->controller(\App\Http\Controllers\Facility\IntegrationConnectController::class)->group(function () {
        Route::get('/oauth/callback', 'callback')->name('oauth.callback');
        Route::post('/connections/{provider}/oauth', 'connect')->name('oauth.connect');
        Route::post('/connections/{provider}/oauth/disconnect', 'disconnect')->name('oauth.disconnect');
        Route::post('/connections/{provider}/import/{entity}', 'import')->where('entity', '[a-z_]+')->name('import');
        Route::post('/connections/{provider}/cloud-sync', 'cloudSync')->name('cloud-sync');
    });
    }
    Route::post('/wathq/lookup', [\App\Http\Controllers\Facility\WathqController::class, 'lookup'])->name('wathq.lookup');


    // Facility Management
    Route::get('/create', [FacilityController::class, 'create'])->name('create');
    Route::post('/create', [FacilityController::class, 'store'])->name('store');
    Route::get('/edit', [FacilityController::class, 'edit'])->name('edit');
    Route::post('/edit', [FacilityController::class, 'update'])->name('update');

    // Products Management
    Route::get('products/vacant', [FacilityProductController::class, 'vacant'])->middleware('platform.mode:real_estate')->name('products.vacant');
    Route::get('products/occupancy-map', [FacilityProductController::class, 'occupancyMap'])->middleware('platform.mode:real_estate')->name('products.occupancy-map');
    Route::get('products/timeline', [FacilityProductController::class, 'timeline'])->middleware('platform.mode:real_estate')->name('products.timeline');
    Route::resource('products', FacilityProductController::class)->middleware('platform.mode:real_estate');
    Route::get('material-quotes', [\App\Http\Controllers\Facility\FacilityMaterialQuoteController::class, 'index'])->name('material-quotes.index');
    Route::post('material-quotes/{materialQuote}/status', [\App\Http\Controllers\Facility\FacilityMaterialQuoteController::class, 'status'])->name('material-quotes.status');

    Route::get('categories/{category}/products', [FacilityProductController::class, 'categoryProducts'])->middleware('platform.mode:real_estate')->name('categories.products');
    Route::get('products/{product}/manage', [FacilityProductController::class, 'manage'])->middleware('platform.mode:real_estate')->name('products.manage');
    Route::get('products/{product}/lifecycle', [FacilityProductController::class, 'lifecycle'])->middleware('platform.mode:real_estate')->name('products.lifecycle');
    Route::post('products/{product}/toggle-status', [FacilityProductController::class, 'toggleStatus'])->middleware('platform.mode:real_estate')->name('products.toggle-status');
    Route::post('products/{product}/toggle-featured', [FacilityProductController::class, 'toggleFeatured'])->middleware('platform.mode:real_estate')->name('products.toggle-featured');
    Route::get('products/{product}/gallery', [FacilityProductController::class, 'gallery'])->middleware('platform.mode:real_estate')->name('products.gallery');
    Route::post('products/{product}/gallery', [FacilityProductController::class, 'storeGallery'])->middleware('platform.mode:real_estate')->name('products.gallery.store');
    Route::delete('products/{product}/gallery/{image}', [FacilityProductController::class, 'deleteGallery'])->middleware('platform.mode:real_estate')->name('products.gallery.delete');
    Route::get('products/{product}/comments', [FacilityProductController::class, 'comments'])->middleware('platform.mode:real_estate')->name('products.comments');
    Route::post('products/{product}/comments/{comment}/reply', [FacilityProductController::class, 'replyComment'])->middleware('platform.mode:real_estate')->name('products.comments.reply');
    Route::delete('products/{product}/comments/{comment}', [FacilityProductController::class, 'deleteComment'])->middleware('platform.mode:real_estate')->name('products.comments.delete');

    // Bookings Management
    Route::get('bookings/statistics', [FacilityBookingController::class, 'statistics'])->middleware('platform.mode:real_estate')->name('bookings.statistics');
    Route::get('bookings/calendar', [FacilityBookingController::class, 'calendar'])->middleware('platform.mode:real_estate')->name('bookings.calendar');
    Route::resource('bookings', FacilityBookingController::class)->middleware('platform.mode:real_estate');
    Route::post('bookings/{booking}/confirm', [FacilityBookingController::class, 'confirm'])->middleware('platform.mode:real_estate')->name('bookings.confirm');
    Route::post('bookings/{booking}/unconfirm', [FacilityBookingController::class, 'unconfirm'])->middleware('platform.mode:real_estate')->name('bookings.unconfirm');
    Route::post('bookings/{booking}/update-payment', [FacilityBookingController::class, 'updatePaymentStatus'])->middleware('platform.mode:real_estate')->name('bookings.update-payment');

    // HR (contracting): employees, iqama/work-permit tracking, site attendance, payroll
    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('employees', [FacilityHrController::class, 'index'])->name('employees.index');
        Route::get('employees/create', [FacilityHrController::class, 'create'])->name('employees.create');
        Route::post('employees', [FacilityHrController::class, 'store'])->name('employees.store');
        Route::get('employees/{employee}', [FacilityHrController::class, 'show'])->name('employees.show');
        Route::get('employees/{employee}/edit', [FacilityHrController::class, 'edit'])->name('employees.edit');
        Route::put('employees/{employee}', [FacilityHrController::class, 'update'])->name('employees.update');
        Route::post('employees/{employee}/advances', [FacilityHrController::class, 'storeAdvance'])->name('employees.advances.store');
        Route::get('attendance', [FacilityHrController::class, 'attendance'])->name('attendance');
        Route::post('attendance', [FacilityHrController::class, 'saveAttendance'])->name('attendance.save');
        Route::get('payroll', [FacilityHrController::class, 'payroll'])->name('payroll.index');
        Route::post('payroll', [FacilityHrController::class, 'generatePayroll'])->name('payroll.generate');
        // Wage protection (WPS / Mudad): company settings and the salary file of a run
        Route::get('payroll/wps-settings', [\App\Http\Controllers\Facility\FacilityWpsController::class, 'settings'])->name('payroll.wps-settings');
        Route::post('payroll/wps-settings', [\App\Http\Controllers\Facility\FacilityWpsController::class, 'updateSettings'])->name('payroll.wps-settings.update');
        Route::get('payroll/{run}/wps', [\App\Http\Controllers\Facility\FacilityWpsController::class, 'show'])->name('payroll.wps');
        Route::get('payroll/{run}/wps/download', [\App\Http\Controllers\Facility\FacilityWpsController::class, 'download'])->name('payroll.wps.download');
        Route::get('payroll/{run}', [FacilityHrController::class, 'showPayroll'])->name('payroll.show');
        Route::patch('payroll/{run}/status', [FacilityHrController::class, 'payrollStatus'])->name('payroll.status');
        Route::get('payroll/{run}/bank-file', [FacilityHrController::class, 'payrollBankFile'])->name('payroll.bank-file');
    });

    // Tasks Management (uses existing tasks tables only)
    Route::post('tasks/quick', [FacilityTaskController::class, 'quickStore'])->name('tasks.quick');
    Route::post('tasks/generate-reminders', [FacilityTaskController::class, 'generateReminders'])->name('tasks.generate-reminders');
    Route::patch('tasks/{task}/status', [FacilityTaskController::class, 'updateStatus'])->name('tasks.status');
    Route::resource('tasks', FacilityTaskController::class);



    // Smart Real Estate Broker (AI matching)
    Route::get('smart-broker', [FacilitySmartBrokerController::class, 'index'])->name('smart-broker.index');
    Route::post('smart-broker/match', [FacilitySmartBrokerController::class, 'match'])->middleware('throttle:10,1')->name('smart-broker.match');

    // Execution Requests (generic executors / offers system)
    Route::get('execution-requests/workspace', [FacilityExecutionRequestController::class, 'workspace'])->middleware('platform.mode:contracting')->name('execution-requests.workspace');
    Route::get('execution-requests', [FacilityExecutionRequestController::class, 'index'])->middleware('platform.mode:contracting')->name('execution-requests.index');
    Route::get('execution-requests/create', [FacilityExecutionRequestController::class, 'create'])->middleware('platform.mode:contracting')->name('execution-requests.create');
    Route::post('execution-requests', [FacilityExecutionRequestController::class, 'store'])->middleware('platform.mode:contracting')->name('execution-requests.store');
    Route::get('execution-requests/{executionRequest}', [FacilityExecutionRequestController::class, 'show'])->middleware('platform.mode:contracting')->name('execution-requests.show');
    Route::get('execution-requests/{executionRequest}/edit', [FacilityExecutionRequestController::class, 'edit'])->middleware('platform.mode:contracting')->name('execution-requests.edit');
    Route::put('execution-requests/{executionRequest}', [FacilityExecutionRequestController::class, 'update'])->middleware('platform.mode:contracting')->name('execution-requests.update');
    Route::post('execution-requests/{executionRequest}/cancel', [FacilityExecutionRequestController::class, 'cancel'])->middleware('platform.mode:contracting')->name('execution-requests.cancel');
    Route::post('execution-requests/{executionRequest}/bids', [FacilityExecutionRequestController::class, 'storeBid'])->middleware('platform.mode:contracting')->name('execution-requests.bids.store');
    Route::post('execution-requests/{executionRequest}/bids/{bid}/accept', [FacilityExecutionRequestController::class, 'acceptBid'])->middleware('platform.mode:contracting')->name('execution-requests.bids.accept');

    // Contracting Projects (product-as-project lifecycle)
    Route::get('projects', [FacilityProjectController::class, 'index'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.view'])->name('projects.index');
    Route::get('projects/create', [FacilityProjectController::class, 'create'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage'])->name('projects.create');
    Route::post('projects', [FacilityProjectController::class, 'store'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage'])->name('projects.store');
    Route::get('projects-report', [FacilityProjectController::class, 'report'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.view'])->name('projects.report');
    Route::get('projects-financial', [FacilityProjectController::class, 'financialReport'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.view'])->name('projects.financial');
    Route::get('projects/{project}', [FacilityProjectController::class, 'show'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.view'])->name('projects.show');
    Route::get('projects/{project}/edit', [FacilityProjectController::class, 'edit'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage'])->name('projects.edit');
    Route::put('projects/{project}', [FacilityProjectController::class, 'update'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage'])->name('projects.update');
    Route::post('projects-ai-description', [FacilityProjectController::class, 'generateDescription'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage', 'throttle:10,1'])->name('projects.ai-description');
    Route::post('projects/{project}/advance', [FacilityProjectController::class, 'advance'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage'])->name('projects.advance');
    // Project commercial workspace: BOQ, payment certificates + retention, variations, subcontractors, schedule
    Route::prefix('projects/{project}/commercial')->middleware('platform.mode:contracting')->name('projects.')->group(function () {
        Route::get('/', [FacilityContractingController::class, 'show'])->name('commercial');
        Route::post('boq/import-quote', [FacilityContractingController::class, 'importQuote'])->name('boq.import-quote');
        Route::post('boq/import/preview', [FacilityContractingController::class, 'previewBoqImport'])->name('boq.import.preview');
        Route::post('boq/import/confirm', [FacilityContractingController::class, 'confirmBoqImport'])->name('boq.import.confirm');
        Route::get('boq/import/template', [FacilityContractingController::class, 'boqImportTemplate'])->name('boq.import.template');
        Route::post('boq', [FacilityContractingController::class, 'storeBoq'])->name('boq.store');
        Route::put('boq/{item}', [FacilityContractingController::class, 'updateBoq'])->name('boq.update');
        Route::delete('boq/{item}', [FacilityContractingController::class, 'destroyBoq'])->name('boq.destroy');
        Route::post('certificates', [FacilityContractingController::class, 'storeCertificate'])->name('certificates.store');
        Route::post('certificates/{certificate}/approve', [FacilityContractingController::class, 'approveCertificate'])->name('certificates.approve');
        Route::delete('certificates/{certificate}', [FacilityContractingController::class, 'destroyCertificate'])->name('certificates.destroy');
        Route::post('retention-release', [FacilityContractingController::class, 'releaseRetention'])->name('retention.release');
        Route::post('variations', [FacilityContractingController::class, 'storeVariation'])->name('variations.store');
        Route::post('variations/{variation}/decide', [FacilityContractingController::class, 'decideVariation'])->name('variations.decide');
        Route::post('subcontracts', [FacilityContractingController::class, 'storeSubcontract'])->name('subcontracts.store');
        Route::post('subcontracts/{subcontract}/certificates', [FacilityContractingController::class, 'storeSubcontractCertificate'])->name('subcontracts.certificates.store');
        Route::post('phases', [FacilityContractingController::class, 'storePhase'])->name('phases.store');
        Route::put('phases/{phase}', [FacilityContractingController::class, 'updatePhase'])->name('phases.update');
        Route::delete('phases/{phase}', [FacilityContractingController::class, 'destroyPhase'])->name('phases.destroy');
        // Schedule exchange: MS Project XML, Primavera XER / P6 XML (import with preview, export)
        Route::post('phases-schedule/import', [\App\Http\Controllers\Facility\ProjectScheduleTransferController::class, 'upload'])->name('phases.schedule-import');
        Route::get('phases-schedule/import/{token}', [\App\Http\Controllers\Facility\ProjectScheduleTransferController::class, 'preview'])->where('token', '[A-Za-z0-9]{24}')->name('phases.schedule-preview');
        Route::post('phases-schedule/import/{token}', [\App\Http\Controllers\Facility\ProjectScheduleTransferController::class, 'commit'])->where('token', '[A-Za-z0-9]{24}')->name('phases.schedule-commit');
        Route::get('phases-schedule/export/{format}', [\App\Http\Controllers\Facility\ProjectScheduleTransferController::class, 'export'])->whereIn('format', ['mspdi', 'xer', 'p6xml'])->name('phases.schedule-export');
        Route::post('advance-invoice/{contract}', [FacilityContractingController::class, 'issueAdvanceInvoice'])->name('advance-invoice');
        // Cost control: budget per BOQ line, direct costs / allocations, revenue by % of completion
        Route::post('budgets', [\App\Http\Controllers\Facility\FacilityCostControlController::class, 'saveBudgets'])->name('budgets.save');
        Route::post('costs', [\App\Http\Controllers\Facility\FacilityCostControlController::class, 'storeCost'])->name('costs.store');
        Route::post('costs/tag-purchases', [\App\Http\Controllers\Facility\FacilityCostControlController::class, 'tagPurchaseLines'])->name('costs.tag-purchases');
        Route::delete('costs/{cost}', [\App\Http\Controllers\Facility\FacilityCostControlController::class, 'destroyCost'])->name('costs.destroy');
        Route::post('recognition', [\App\Http\Controllers\Facility\FacilityCostControlController::class, 'recognize'])->name('recognition.store');
        // Contract administration: claims & extensions of time, delay penalties, retention release schedule, schedule logic
        Route::post('claims', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'storeClaim'])->name('claims.store');
        Route::post('claims/{claim}/decide', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'decideClaim'])->name('claims.decide');
        Route::post('delay-terms', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'storeTerms'])->name('delay.store');
        Route::post('delay-terms/{term}/apply', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'applyPenalty'])->name('delay.apply');
        Route::post('retention-plans', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'storePlan'])->name('retention-plans.store');
        Route::post('retention-plans/{plan}/release', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'releasePlan'])->name('retention-plans.release');
        Route::delete('retention-plans/{plan}', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'destroyPlan'])->name('retention-plans.destroy');
        Route::post('phases/{phase}/links', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'saveLinks'])->name('phases.links');
        Route::post('phases-sync-boq', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'syncProgress'])->name('phases.sync');
    });

    // Site operations of a project: daily reports, equipment hours, petty cash, quality & safety
    Route::prefix('projects/{project}/site')->middleware('platform.mode:contracting')->name('projects.site')->group(function () {
        $c = \App\Http\Controllers\Facility\FacilitySiteController::class;
        Route::get('/', [$c, 'show']);
        Route::post('daily', [$c, 'storeReport'])->name('.daily.store');
        Route::put('daily/{report}', [$c, 'updateReport'])->name('.daily.update');
        Route::post('daily/{report}/submit', [$c, 'submitReport'])->name('.daily.submit');
        Route::post('daily/{report}/photos', [$c, 'storePhotos'])->name('.daily.photos');
        Route::get('daily/photos/{revision}', [$c, 'photo'])->name('.daily.photo');
        Route::post('daily/{report}/approve', [$c, 'approveReport'])->name('.daily.approve');
        Route::delete('daily/{report}', [$c, 'destroyReport'])->name('.daily.destroy');
        Route::post('equipment', [$c, 'storeEquipmentLog'])->name('.equipment.store');
        Route::delete('equipment/{log}', [$c, 'destroyEquipmentLog'])->name('.equipment.destroy');
        Route::post('petty/{fund}/expense', [$c, 'storeExpense'])->name('.petty.expense');
        Route::post('petty/tx/{tx}/approve', [$c, 'approveExpense'])->name('.petty.approve');
        Route::post('petty/tx/{tx}/reject', [$c, 'rejectExpense'])->name('.petty.approve-reject');
        Route::post('hse/incidents', [$c, 'storeIncident'])->name('.hse.incidents.store');
        Route::post('hse/incidents/{incident}/close', [$c, 'closeIncident'])->name('.hse.incidents.close');
        Route::post('hse/inspections', [$c, 'storeInspection'])->name('.hse.inspections.store');
        Route::post('hse/ncrs', [$c, 'storeNcr'])->name('.hse.ncrs.store');
        Route::post('hse/ncrs/{ncr}', [$c, 'updateNcr'])->name('.hse.ncrs.update');
    });
    // Shared project workspace: main contractor, subcontractors, consultants (each company keeps its own books and prices)
    Route::prefix('workspace')->name('workspace.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'index'])->name('index');
        Route::get('{project}', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'show'])->name('show');
        Route::post('{project}/invite', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'invite'])->name('invite');
        Route::post('members/{member}/respond', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'respondInvitation'])->name('members.respond');
        Route::delete('members/{member}', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'removeMember'])->name('members.remove');
        Route::post('subcontracts/{subcontract}/respond', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'respondSubcontract'])->name('subcontracts.respond');
        Route::post('subcontracts/{subcontract}/variations', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'issueVariation'])->name('variations.store');
        Route::post('variations/{variation}/respond', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'respondVariation'])->name('variations.respond');
        Route::post('subcontracts/{subcontract}/certificates', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'submitCertificate'])->name('certificates.submit');
        Route::post('certificates/{certificate}/review', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'reviewCertificate'])->name('certificates.review');
        Route::post('{project}/rfis', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'storeRfi'])->name('rfis.store');
        Route::post('rfis/{rfi}/answer', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'answerRfi'])->name('rfis.answer');
        Route::post('rfis/{rfi}/close', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'closeRfi'])->name('rfis.close');
        Route::post('{project}/letters', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'sendLetter'])->name('letters.store');
        Route::post('letters/{letter}/acknowledge', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'acknowledge'])->name('letters.acknowledge');
        Route::post('{project}/documents', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'uploadDocument'])->name('documents.store');
        Route::post('documents/{document}/revisions', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'revise'])->name('documents.revise');
        Route::post('revisions/{revision}/review', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'reviewRevision'])->name('revisions.review');
        Route::get('revisions/{revision}/download', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'download'])->name('revisions.download');
        Route::post('phases/{phase}/assign', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'assignPhase'])->name('phases.assign');
        Route::post('phases/{phase}/progress', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'phaseProgress'])->name('phases.progress');
        Route::post('{project}/daily', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'submitDaily'])->name('daily.store');
        Route::post('{project}/safety', [\App\Http\Controllers\Facility\ProjectWorkspaceController::class, 'reportSafety'])->name('safety.store');
    });
    // Subcontractors register and the guarantees we hold from them
    Route::middleware('platform.mode:contracting')->group(function () {
        Route::get('subcontractors', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'subcontractors'])->name('subcontractors.index');
        Route::post('subcontractors/{subcontract}/guarantees', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'storeGuarantee'])->name('subcontractors.guarantees.store');
        Route::post('subcontractors/guarantees/{guarantee}', [\App\Http\Controllers\Facility\FacilityContractsController::class, 'updateGuarantee'])->name('subcontractors.guarantees.update');
    });
    // Company-level site operations
    Route::middleware('platform.mode:contracting')->group(function () {
        $c = \App\Http\Controllers\Facility\FacilitySiteOpsController::class;
        Route::get('equipment', [$c, 'equipment'])->name('equipment.index');
        Route::post('equipment', [$c, 'storeEquipment'])->name('equipment.store');
        Route::put('equipment/{equipment}', [$c, 'updateEquipment'])->name('equipment.update');
        Route::post('equipment/{equipment}/maintenance', [$c, 'storeMaintenance'])->name('equipment.maintenance.store');
        Route::get('petty-cash', [$c, 'pettyCash'])->name('petty-cash.index');
        Route::post('petty-cash', [$c, 'storeFund'])->name('petty-cash.store');
        Route::post('petty-cash/{fund}/top-up', [$c, 'topUp'])->name('petty-cash.top-up');
        Route::post('petty-cash/{fund}/return', [$c, 'returnCash'])->name('petty-cash.return');
        Route::post('petty-cash/{fund}/expense', [$c, 'storeFundExpense'])->name('petty-cash.expense');
        Route::post('petty-cash/tx/{tx}/decide', [$c, 'decideExpense'])->name('petty-cash.decide');
        Route::get('hse', [$c, 'hse'])->name('hse.index');
        Route::post('hse/templates', [$c, 'storeTemplate'])->name('hse.templates.store');
        Route::post('hse/templates/{template}/toggle', [$c, 'toggleTemplate'])->name('hse.templates.toggle');
        Route::get('warehouses', [$c, 'warehouses'])->name('warehouses.index');
        Route::post('warehouses', [$c, 'storeWarehouse'])->name('warehouses.store');
        Route::post('warehouses/transfer', [$c, 'transfer'])->name('warehouses.transfer');
        Route::post('warehouses/counts', [$c, 'startCount'])->name('warehouses.counts.store');
        Route::get('warehouses/counts/{count}', [$c, 'showCount'])->name('warehouses.counts.show');
        Route::put('warehouses/counts/{count}', [$c, 'updateCount'])->name('warehouses.counts.update');
    });

    // Bank guarantees register (bid / performance / advance payment / retention)
    Route::prefix('guarantees')->middleware('platform.mode:contracting')->name('guarantees.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'store'])->name('store');
        Route::put('{guarantee}', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'update'])->name('update');
        Route::post('{guarantee}/extend', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'extend'])->name('extend');
        Route::post('{guarantee}/reduce', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'reduce'])->name('reduce');
        Route::post('{guarantee}/release', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'release'])->name('release');
        Route::post('{guarantee}/claim', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'claim'])->name('claim');
        Route::delete('{guarantee}', [\App\Http\Controllers\Facility\FacilityGuaranteeController::class, 'destroy'])->name('destroy');
    });

    Route::post('projects/{project}/visits', [FacilityProjectController::class, 'storeVisit'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.manage'])->name('projects.visits.store');
    Route::post('projects/{project}/members', [FacilityProjectController::class, 'storeMember'])->name('projects.members.store');
    Route::delete('projects/{project}/members/{user}', [FacilityProjectController::class, 'destroyMember'])->name('projects.members.destroy');
    Route::post('projects/{project}/approvals', [FacilityProjectController::class, 'requestApproval'])->middleware(['platform.mode:contracting', 'permission:contracting.projects.manage'])->name('projects.approvals.store');
    Route::post('approvals/{approval}/decide', [FacilityProjectController::class, 'decideApproval'])->middleware(['platform.mode:contracting', 'permission:contracting.approvals.decide'])->name('approvals.decide');
    Route::get('my-visits', [FacilityVisitController::class, 'mine'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.view'])->name('visits.mine');

    // Procurement (purchase orders / vendor bills)
    Route::get('procurement', [FacilityProcurementController::class, 'index'])->middleware(['platform.mode:contracting', 'permission:procurement.view,contracting.projects.view'])->name('procurement.index');
    Route::get('procurement/create', [FacilityProcurementController::class, 'create'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.create');
    Route::post('procurement', [FacilityProcurementController::class, 'store'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.store');
    Route::get('procurement/inventory', [FacilityProcurementController::class, 'inventory'])->middleware(['platform.mode:contracting', 'permission:procurement.view,contracting.projects.view'])->name('procurement.inventory');
    Route::post('procurement/inventory/issue', [FacilityProcurementController::class, 'issue'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.issue');
    Route::get('procurement/{purchaseOrder}', [FacilityProcurementController::class, 'show'])->middleware(['platform.mode:contracting', 'permission:procurement.view,contracting.projects.view'])->name('procurement.show');
    Route::put('procurement/{purchaseOrder}/fields', [FacilityProcurementController::class, 'updateFields'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.fields');
    Route::post('procurement/{purchaseOrder}/send', [FacilityProcurementController::class, 'send'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.send');
    Route::post('procurement/{purchaseOrder}/accept', [FacilityProcurementController::class, 'accept'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.accept');
    Route::post('procurement/{purchaseOrder}/receive', [FacilityProcurementController::class, 'receive'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.receive');
    Route::post('procurement/{purchaseOrder}/pay', [FacilityProcurementController::class, 'pay'])->middleware(['platform.mode:contracting', 'permission:payments.edit'])->name('procurement.pay');
    // The company's supplier register and requests for quotation (compare suppliers, award one as a purchase order)
    Route::middleware('platform.mode:contracting')->group(function () {
        $s = \App\Http\Controllers\Facility\FacilitySupplierController::class;
        Route::get('suppliers', [$s, 'index'])->name('suppliers.index');
        Route::post('suppliers', [$s, 'store'])->name('suppliers.store');
        Route::put('suppliers/{supplier}', [$s, 'update'])->name('suppliers.update');
        Route::delete('suppliers/{supplier}', [$s, 'destroy'])->name('suppliers.destroy');
        $r = \App\Http\Controllers\Facility\FacilitySupplierRfqController::class;
        Route::get('rfqs', [$r, 'index'])->name('rfqs.index');
        Route::get('rfqs/create', [$r, 'create'])->name('rfqs.create');
        Route::post('rfqs', [$r, 'store'])->name('rfqs.store');
        Route::get('rfqs/{rfq}', [$r, 'show'])->name('rfqs.show');
        Route::post('rfqs/{rfq}/quotes', [$r, 'storeQuote'])->name('rfqs.quotes.store');
        Route::post('rfqs/{rfq}/award', [$r, 'award'])->name('rfqs.award');
        Route::post('rfqs/{rfq}/cancel', [$r, 'cancel'])->name('rfqs.cancel');
    });
    // Material submittals (اعتماد المواد): submit, review, revise & resubmit
    Route::middleware('platform.mode:contracting')->group(function () {
        $m = \App\Http\Controllers\Facility\FacilitySubmittalController::class;
        Route::get('submittals', [$m, 'index'])->name('submittals.index');
        Route::get('submittals/create', [$m, 'create'])->name('submittals.create');
        Route::post('submittals', [$m, 'store'])->name('submittals.store');
        Route::get('submittals/files/{file}', [$m, 'download'])->name('submittals.files.download');
        Route::get('submittals/{submittal}', [$m, 'show'])->name('submittals.show');
        Route::post('submittals/{submittal}/files', [$m, 'addFiles'])->name('submittals.files.store');
        Route::post('submittals/{submittal}/submit', [$m, 'submit'])->name('submittals.submit');
        Route::post('submittals/{submittal}/review', [$m, 'review'])->name('submittals.review');
        Route::post('submittals/{submittal}/resubmit', [$m, 'resubmit'])->name('submittals.resubmit');
        Route::delete('submittals/{submittal}', [$m, 'destroy'])->name('submittals.destroy');
    });
    Route::post('procurement/{purchaseOrder}/cancel', [FacilityProcurementController::class, 'cancel'])->middleware(['platform.mode:contracting', 'permission:procurement.edit,contracting.projects.manage'])->name('procurement.cancel');

    // Site Visits & Rep Tracking
    Route::get('visits', [FacilityVisitController::class, 'index'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.view'])->name('visits.index');
    Route::post('visits', [FacilityVisitController::class, 'store'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.manage'])->name('visits.store');
    Route::post('visits/{visit}/check-in', [FacilityVisitController::class, 'checkIn'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.view'])->name('visits.check-in');
    Route::post('visits/{visit}/check-out', [FacilityVisitController::class, 'checkOut'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.view'])->name('visits.check-out');
    Route::post('visits/{visit}/cancel', [FacilityVisitController::class, 'cancel'])->middleware(['platform.mode:contracting', 'permission:contracting.visits.manage'])->name('visits.cancel');

    // Quotes Management
    Route::get('quotes', [FacilityQuoteController::class, 'index'])->middleware('platform.mode:contracting')->name('quotes.index');
    Route::get('quotes/create', [FacilityQuoteController::class, 'create'])->middleware('platform.mode:contracting')->name('quotes.create');
    Route::post('quotes', [FacilityQuoteController::class, 'store'])->middleware('platform.mode:contracting')->name('quotes.store');
    Route::get('quotes/{quote}/download', [FacilityQuoteController::class, 'download'])->middleware('platform.mode:contracting')->name('quotes.download');
    Route::post('quotes/{quote}/convert', [FacilityQuoteController::class, 'convertToProject'])->middleware('platform.mode:contracting')->name('quotes.convert');
    Route::post('quotes/ai-suggest-price', [FacilityQuoteController::class, 'suggestPrice'])->middleware('platform.mode:contracting')->name('quotes.suggest-price');
    Route::resource('quotes', FacilityQuoteController::class, ['except' => ['index', 'create', 'store']])->middleware('platform.mode:contracting');

    // Client registry + unified statement — shared across activities (contracting & manufacturing)
    Route::get('clients', [\App\Http\Controllers\Facility\FacilityClientController::class, 'index'])->middleware('permission:clients.view')->name('clients.index');
    Route::get('clients/create', [\App\Http\Controllers\Facility\FacilityClientController::class, 'create'])->middleware('permission:clients.manage')->name('clients.create');
    Route::post('clients', [\App\Http\Controllers\Facility\FacilityClientController::class, 'store'])->middleware('permission:clients.manage')->name('clients.store');
    Route::get('clients/{client}', [\App\Http\Controllers\Facility\FacilityClientController::class, 'show'])->middleware('permission:clients.view')->name('clients.show');
    Route::get('clients/{client}/edit', [\App\Http\Controllers\Facility\FacilityClientController::class, 'edit'])->middleware('permission:clients.manage')->name('clients.edit');
    Route::put('clients/{client}', [\App\Http\Controllers\Facility\FacilityClientController::class, 'update'])->middleware('permission:clients.manage')->name('clients.update');
    Route::delete('clients/{client}', [\App\Http\Controllers\Facility\FacilityClientController::class, 'destroy'])->middleware('permission:clients.manage')->name('clients.destroy');

    // Tender AI Analysis
    Route::get('tenders', [FacilityTenderController::class, 'index'])->middleware('platform.mode:contracting')->name('tenders.index');
    Route::get('tenders/create', [FacilityTenderController::class, 'create'])->middleware('platform.mode:contracting')->name('tenders.create');
    Route::post('tenders', [FacilityTenderController::class, 'store'])->middleware('platform.mode:contracting')->name('tenders.store');
    Route::get('tenders/{tender}', [FacilityTenderController::class, 'show'])->middleware('platform.mode:contracting')->name('tenders.show');
    Route::post('tenders/{tender}/reanalyze', [FacilityTenderController::class, 'reanalyze'])->middleware('platform.mode:contracting')->name('tenders.reanalyze');
    Route::get('tenders/{tender}/respond', [FacilityTenderController::class, 'respond'])->middleware('platform.mode:contracting')->name('tenders.respond');
    Route::post('tenders/{tender}/respond', [FacilityTenderController::class, 'generate'])->middleware('platform.mode:contracting')->name('tenders.generate-response');
    Route::get('tenders/{tender}/respond/download', [FacilityTenderController::class, 'downloadResponse'])->middleware('platform.mode:contracting')->name('tenders.respond.download');
    Route::get('tenders/{tender}/respond/download-word', [FacilityTenderController::class, 'downloadWord'])->middleware('platform.mode:contracting')->name('tenders.respond.download-word');
    Route::delete('tenders/{tender}', [FacilityTenderController::class, 'destroy'])->middleware('platform.mode:contracting')->name('tenders.destroy');

    // Appointments Management
    Route::get('appointments', [FacilityAppointmentController::class, 'index'])->name('appointments.index');
    Route::get('appointments/{appointment}', [FacilityAppointmentController::class, 'show'])->name('appointments.show');
    Route::post('appointments/{appointment}/status', [FacilityAppointmentController::class, 'updateStatus'])->name('appointments.update-status');

    // Offers Management
    Route::get('offers/statistics', [FacilityOfferController::class, 'statistics'])->middleware('platform.mode:real_estate')->name('offers.statistics');
    Route::get('offers/export', [FacilityOfferController::class, 'export'])->middleware('platform.mode:real_estate')->name('offers.export');
    Route::resource('offers', FacilityOfferController::class)->middleware('platform.mode:real_estate');
    Route::post('offers/{offer}/toggle-status', [FacilityOfferController::class, 'toggleStatus'])->middleware('platform.mode:real_estate')->name('offers.toggle-status');
    Route::post('offers/{offer}/copy', [FacilityOfferController::class, 'copy'])->middleware('platform.mode:real_estate')->name('offers.copy');

    // Rentals Reports
    Route::get('reports/rentals/occupancy', [FacilityRentalsReportController::class, 'occupancy'])->name('reports.rentals.occupancy');
    Route::get('reports/rentals/collections', [FacilityRentalsReportController::class, 'collections'])->name('reports.rentals.collections');
    Route::get('reports/rentals/overdue', [FacilityRentalsReportController::class, 'overdue'])->name('reports.rentals.overdue');
    Route::get('reports/executive', [FacilityRentalsReportController::class, 'executive'])->name('reports.executive')->middleware('platform.mode:real_estate');
    Route::get('reports/executive/pdf', [FacilityRentalsReportController::class, 'executivePdf'])->name('reports.executive.pdf')->middleware('platform.mode:real_estate');
    Route::get('reports/portfolio', [FacilityRentalsReportController::class, 'portfolio'])->name('reports.portfolio')->middleware('platform.mode:real_estate');
    Route::get('reports/portfolio/pdf', [FacilityRentalsReportController::class, 'portfolioPdf'])->name('reports.portfolio.pdf')->middleware('platform.mode:real_estate');
    
    // Contracts Management
    Route::get('contracts/statistics', [FacilityContractController::class, 'statistics'])->name('contracts.statistics');
    Route::get('contracts/export', [FacilityContractController::class, 'export'])->name('contracts.export');
    Route::resource('contracts', FacilityContractController::class);
    Route::post('contracts/{contract}/update-status', [FacilityContractController::class, 'updateStatus'])->name('contracts.update-status');
    Route::post('contracts/{contract}/cancel', [FacilityContractController::class, 'cancel'])->name('contracts.cancel');
    Route::post('contracts/{contract}/record-payment', [FacilityContractController::class, 'recordPayment'])->name('contracts.record-payment');
    Route::post('contracts/{contract}/renew', [FacilityContractController::class, 'renew'])->name('contracts.renew');
    Route::post('contracts/{contract}/ejar', [FacilityContractController::class, 'updateEjar'])->name('contracts.ejar');
    Route::get('contracts/{contract}/ejar-data', [FacilityContractController::class, 'ejarData'])->name('contracts.ejar-data');
    Route::get('contracts/{contract}/invoices', [FacilityContractController::class, 'invoices'])->name('contracts.invoices');
    Route::get('contracts/{contract}/payments', [FacilityContractController::class, 'payments'])->name('contracts.payments');
    Route::get('contracts/{contract}/financial-report', [FacilityContractController::class, 'financialReport'])->name('contracts.financial-report');
    Route::post('contracts/{contract}/commissions', [FacilityContractController::class, 'storeCommission'])->name('contracts.commissions.store');

    // المستأجرين
    Route::resource('tenants', \App\Http\Controllers\Facility\FacilityTenantController::class)->except(['show'])->middleware('platform.mode:real_estate');

    // الملاك
    Route::post('owners/{owner}/payouts', [\App\Http\Controllers\Facility\FacilityOwnerController::class, 'storePayout'])->name('owners.payouts.store')->middleware('platform.mode:real_estate');
    Route::get('owners/{owner}/statement-pdf', [\App\Http\Controllers\Facility\FacilityOwnerController::class, 'statementPdf'])->name('owners.statement-pdf')->middleware('platform.mode:real_estate');
    Route::resource('owners', \App\Http\Controllers\Facility\FacilityOwnerController::class)->middleware('platform.mode:real_estate');

    // الصيانة
    Route::post('maintenance/{maintenance}/update-status', [\App\Http\Controllers\Facility\FacilityMaintenanceController::class, 'updateStatus'])->name('maintenance.update-status')->middleware('platform.mode:real_estate');
    Route::resource('maintenance', \App\Http\Controllers\Facility\FacilityMaintenanceController::class)->except(['show'])->middleware('platform.mode:real_estate');

    // العملاء المحتملون (CRM)
    Route::get('leads/report', [\App\Http\Controllers\Facility\FacilityLeadController::class, 'report'])->name('leads.report');
    Route::patch('leads/{lead}/stage', [\App\Http\Controllers\Facility\FacilityLeadController::class, 'updateStage'])->name('leads.update-stage');
    Route::post('leads/{lead}/activities', [\App\Http\Controllers\Facility\FacilityLeadController::class, 'storeActivity'])->name('leads.activities.store');
    Route::patch('leads/{lead}/activities/{activity}/complete', [\App\Http\Controllers\Facility\FacilityLeadController::class, 'completeActivity'])->name('leads.activities.complete');
    // Contracting: a lead becomes a draft quotation (a tender goes through tenders.create?lead_id=)
    Route::post('leads/{lead}/convert-quote', [\App\Http\Controllers\Facility\FacilityLeadController::class, 'convertToQuote'])->middleware('platform.mode:contracting')->name('leads.convert-quote');
    Route::resource('leads', \App\Http\Controllers\Facility\FacilityLeadController::class);

    // Invoices Management
    Route::get('invoices/statistics', [FacilityInvoiceController::class, 'statistics'])->name('invoices.statistics');
    Route::get('invoices/export', [FacilityInvoiceController::class, 'export'])->name('invoices.export');
    Route::post('invoices/generate', [FacilityInvoiceController::class, 'generateInvoices'])->name('invoices.generate');
    Route::get('invoices/generate', fn () => redirect()->route('facility.invoices.index'))->name('invoices.generate.form');
    Route::post('invoices/issue-bulk', [FacilityInvoiceController::class, 'issueBulk'])->name('invoices.issue-bulk');
    Route::post('invoices/{invoice}/issue', [FacilityInvoiceController::class, 'issue'])->name('invoices.issue');
    Route::post('invoices/{invoice}/cancel', [FacilityInvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::resource('invoices', FacilityInvoiceController::class);
    Route::post('invoices/{invoice}/reminder', [FacilityInvoiceController::class, 'sendReminder'])->name('invoices.reminder');

    // Payments Management
    Route::get('payments/statistics', [FacilityPaymentController::class, 'statistics'])->name('payments.statistics');
    Route::get('payments/export', [FacilityPaymentController::class, 'export'])->name('payments.export');
    Route::resource('payments', FacilityPaymentController::class);
    Route::post('payments/{payment}/confirm', [FacilityPaymentController::class, 'confirm'])->name('payments.confirm');
    Route::post('payments/{payment}/fail', [FacilityPaymentController::class, 'fail'])->name('payments.fail');
    Route::post('payments/{payment}/refund', [FacilityPaymentController::class, 'refund'])->name('payments.refund');

    // Users Management
    Route::get('users/me/dashboard', [FacilityUserController::class, 'employeeDashboard'])->name('users.employee-dashboard');
    Route::get('users/statistics', [FacilityUserController::class, 'statistics'])->name('users.statistics');
    Route::get('users/export', [FacilityUserController::class, 'export'])->name('users.export');
    // Sample requests of the company's own factory (only with the "manufacturing" activity switched on)
    Route::middleware('activity:manufacturing')->group(function () {
        $c = \App\Http\Controllers\Facility\FacilitySampleController::class;
        Route::get('samples', [$c, 'index'])->name('samples.index');
        Route::get('samples/create', [$c, 'create'])->name('samples.create');
        Route::post('samples', [$c, 'store'])->name('samples.store');
        Route::get('samples/{sample}', [$c, 'show'])->name('samples.show');
        Route::get('samples/{sample}/edit', [$c, 'edit'])->name('samples.edit');
        Route::put('samples/{sample}', [$c, 'update'])->name('samples.update');
        Route::post('samples/{sample}/transition', [$c, 'transition'])->name('samples.transition');
        Route::delete('samples/{sample}', [$c, 'destroy'])->name('samples.destroy');

        // Production orders of the same factory
        $w = \App\Http\Controllers\Facility\FacilityWorkOrderController::class;
        Route::get('work-orders', [$w, 'index'])->name('workorders.index');
        Route::get('work-orders/create', [$w, 'create'])->name('workorders.create');
        Route::post('work-orders', [$w, 'store'])->name('workorders.store');
        Route::get('work-orders/client-projects', [$w, 'clientProjects'])->name('workorders.client-projects');
        Route::get('work-orders/log', [$w, 'productionLog'])->name('workorders.log');
        Route::get('work-orders/{order}', [$w, 'show'])->name('workorders.show');
        Route::get('work-orders/{order}/pdf', [$w, 'pdf'])->name('workorders.pdf');
        Route::get('work-orders/{order}/edit', [$w, 'edit'])->name('workorders.edit');
        Route::put('work-orders/{order}', [$w, 'update'])->name('workorders.update');
        Route::post('work-orders/{order}/transition', [$w, 'transition'])->name('workorders.transition');
        Route::post('work-orders/{order}/production', [$w, 'production'])->name('workorders.production');
        Route::post('work-orders/{order}/materials', [$w, 'material'])->name('workorders.materials');
        Route::post('work-orders/{order}/items/{item}/issue-recipe', [$w, 'issueRecipe'])->name('workorders.issue-recipe');

        // External manufacturing: orders shared with a partner factory on the platform
        $x = \App\Http\Controllers\Facility\FacilityExternalOrderController::class;
        Route::get('external-orders', [$x, 'index'])->name('external-orders.index');
        Route::get('external-orders/create', [$x, 'create'])->name('external-orders.create');
        Route::post('external-orders', [$x, 'store'])->name('external-orders.store');
        Route::get('external-orders/{externalOrder}', [$x, 'show'])->name('external-orders.show');
        Route::post('external-orders/{externalOrder}/respond', [$x, 'respond'])->name('external-orders.respond');
        Route::post('external-orders/{externalOrder}/advance', [$x, 'advance'])->name('external-orders.advance');
        Route::post('external-orders/{externalOrder}/receive', [$x, 'receive'])->name('external-orders.receive');
        Route::post('external-orders/{externalOrder}/cancel', [$x, 'cancel'])->name('external-orders.cancel');

        // Production recipes (BOM) of the factory
        $r = \App\Http\Controllers\Facility\FacilityRecipeController::class;
        Route::get('recipes', [$r, 'index'])->name('recipes.index');
        Route::get('recipes/create', [$r, 'create'])->name('recipes.create');
        Route::post('recipes', [$r, 'store'])->name('recipes.store');
        Route::get('recipes/{recipe}/edit', [$r, 'edit'])->name('recipes.edit');
        Route::put('recipes/{recipe}', [$r, 'update'])->name('recipes.update');
        Route::delete('recipes/{recipe}', [$r, 'destroy'])->name('recipes.destroy');
        Route::delete('work-orders/{order}', [$w, 'destroy'])->name('workorders.destroy');

        // Delivery notes to clients
        $d = \App\Http\Controllers\Facility\FacilityDeliveryController::class;
        Route::get('deliveries', [$d, 'index'])->name('deliveries.index');
        Route::get('deliveries/create', [$d, 'create'])->name('deliveries.create');
        Route::post('deliveries', [$d, 'store'])->name('deliveries.store');
        Route::get('deliveries/{note}', [$d, 'show'])->name('deliveries.show');
        Route::post('deliveries/{note}/transition', [$d, 'transition'])->name('deliveries.transition');
        Route::delete('deliveries/{note}', [$d, 'destroy'])->name('deliveries.destroy');

        // Installation orders at client sites
        $i = \App\Http\Controllers\Facility\FacilityInstallationController::class;
        Route::get('installations', [$i, 'index'])->name('installations.index');
        Route::get('installations/create', [$i, 'create'])->name('installations.create');
        Route::post('installations', [$i, 'store'])->name('installations.store');
        Route::get('installations/{order}', [$i, 'show'])->name('installations.show');
        Route::get('installations/{order}/edit', [$i, 'edit'])->name('installations.edit');
        Route::put('installations/{order}', [$i, 'update'])->name('installations.update');
        Route::post('installations/{order}/transition', [$i, 'transition'])->name('installations.transition');
        Route::delete('installations/{order}', [$i, 'destroy'])->name('installations.destroy');
    });

    // The company's lines of business (switched on/off by the company itself)
    Route::get('activities', [\App\Http\Controllers\Facility\FacilityActivityController::class, 'index'])->name('activities.index');
    Route::put('activities', [\App\Http\Controllers\Facility\FacilityActivityController::class, 'update'])->name('activities.update');

    // The company's own product fields
    Route::get('attributes-by-category', [\App\Http\Controllers\Facility\FacilityAttributeController::class, 'byCategory'])->name('attributes.by-category');
    Route::get('attributes', [\App\Http\Controllers\Facility\FacilityAttributeController::class, 'index'])->name('attributes.index');
    Route::post('attributes', [\App\Http\Controllers\Facility\FacilityAttributeController::class, 'store'])->name('attributes.store');
    Route::put('attributes/{attribute}', [\App\Http\Controllers\Facility\FacilityAttributeController::class, 'update'])->name('attributes.update');
    Route::delete('attributes/{attribute}', [\App\Http\Controllers\Facility\FacilityAttributeController::class, 'destroy'])->name('attributes.destroy');

    // The levels of the company's project tree (names are the company's own; behaviour comes from each level's flags)
    Route::prefix('node-levels')->name('node-levels.')->controller(\App\Http\Controllers\Facility\FacilityNodeLevelController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('template', 'applyTemplate')->name('template');
        Route::get('{level}/edit', 'edit')->name('edit');
        Route::put('{level}', 'update')->name('update');
        Route::delete('{level}', 'destroy')->name('destroy');
    });

    // A project's tree: nodes of any depth under a project, each one a product at a level of the company
    Route::prefix('project-tree/{project}')->name('project-tree.')->controller(\App\Http\Controllers\Facility\FacilityProjectTreeController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('nodes/create', 'create')->name('create');
        Route::post('nodes', 'store')->name('store');
        Route::post('bulk', 'bulk')->name('bulk');
        Route::get('nodes/{node}/edit', 'edit')->name('edit');
        Route::put('nodes/{node}', 'update')->name('update');
        Route::delete('nodes/{node}', 'destroy')->name('destroy');
    });

    // The company's own roles and their permissions
    Route::get('roles', [\App\Http\Controllers\Facility\FacilityRoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [\App\Http\Controllers\Facility\FacilityRoleController::class, 'store'])->name('roles.store');
    Route::put('roles/{role}', [\App\Http\Controllers\Facility\FacilityRoleController::class, 'update'])->name('roles.update');
    Route::delete('roles/{role}', [\App\Http\Controllers\Facility\FacilityRoleController::class, 'destroy'])->name('roles.destroy');
    Route::put('roles/{role}/controls', [\App\Http\Controllers\Facility\FacilityRoleController::class, 'updateControls'])->name('roles.controls');
    // Audit trail (read-only) and amount-based approval requests
    Route::get('audit', [\App\Http\Controllers\Facility\FacilityAuditController::class, 'index'])->name('audit.index');
    Route::get('approval-requests', [\App\Http\Controllers\Facility\FacilityApprovalController::class, 'index'])->name('approval-requests.index');
    Route::post('approval-requests/{approval}/decide', [\App\Http\Controllers\Facility\FacilityApprovalController::class, 'decide'])->name('approval-requests.decide');
    Route::resource('users', FacilityUserController::class);
    Route::post('users/add-existing', [FacilityUserController::class, 'addExistingUser'])->name('users.add-existing');
    Route::delete('users/{user}/remove', [FacilityUserController::class, 'removeFromFacility'])->name('users.remove');
    Route::post('users/{user}/assign-role', [FacilityUserController::class, 'assignRole'])->name('users.assign-role');
    Route::delete('users/{user}/roles/{role}', [FacilityUserController::class, 'removeRole'])->name('users.remove-role');

    // Product Lifecycle metrics (behind feature flag)
    if (config('features.facility_lifecycle_widgets')) {
        Route::get('lifecycle/metrics', [ProductLifecycleController::class, 'metrics'])->name('lifecycle.metrics');
    }

    // Financial Reports
    Route::prefix('financial')->name('financial.')->group(function () {
        Route::get('/', [FacilityFinancialReportController::class, 'index'])->name('index');
        Route::get('/revenue', [FacilityFinancialReportController::class, 'revenue'])->name('revenue');
        Route::get('/receivables', [FacilityFinancialReportController::class, 'receivables'])->name('receivables');
        Route::get('/commissions', [FacilityFinancialReportController::class, 'commissions'])->name('commissions');
        Route::get('/payments-report', [FacilityFinancialReportController::class, 'payments'])->name('payments-report');
        Route::get('/invoices', [FacilityFinancialReportController::class, 'invoices'])->name('invoices');
        Route::get('/contracts-report', [FacilityFinancialReportController::class, 'contracts'])->name('contracts-report');
        Route::get('/customer', [FacilityFinancialReportController::class, 'customer'])->name('customer');
        Route::get('/owner', [FacilityFinancialReportController::class, 'owner'])->name('owner');
        Route::get('/monthly', [FacilityFinancialReportController::class, 'monthly'])->name('monthly');
        Route::get('/yearly', [FacilityFinancialReportController::class, 'yearly'])->name('yearly');
        Route::get('/export', [FacilityFinancialReportController::class, 'export'])->name('export');
    });

    // Additional Facility Routes
    Route::get('search', [FacilityController::class, 'globalSearch'])->name('search');
    Route::post('ai-assistant/ask', [\App\Http\Controllers\Facility\FacilityAiAssistantController::class, 'ask'])->middleware('throttle:30,1')->name('ai-assistant.ask');
    Route::post('settings/target', [FacilityController::class, 'saveTarget'])->name('settings.target');
    Route::get('notifications', [FacilityController::class, 'notifications'])->name('notifications');
    Route::post('notifications/mark-read', [FacilityController::class, 'markNotificationsRead'])->name('notifications.mark-read');
    Route::post('notifications/mark-all-read', [FacilityController::class, 'markNotificationsRead'])->name('notifications.mark-all-read');
    Route::get('profile', [FacilityController::class, 'profile'])->name('profile');
    Route::post('profile', [FacilityController::class, 'updateProfile'])->name('profile.update');
    Route::get('change-password', [FacilityController::class, 'changePassword'])->name('change-password');
    Route::post('change-password', [FacilityController::class, 'updatePassword'])->name('change-password.update');
    // Companies of a group: switch the company this user works in (only companies the user belongs to)
    Route::post('switch-company/{company}', \App\Http\Controllers\Facility\FacilityCompanySwitchController::class)->name('switch-company');
    Route::get('reports', [FacilityController::class, 'reports'])->name('reports');
    Route::get('reports/bookings', [FacilityController::class, 'bookingReports'])->name('reports.bookings');
    Route::get('reports/products', [FacilityController::class, 'productReports'])->name('reports.products');
    Route::get('reports/revenue', [FacilityController::class, 'revenueReports'])->name('reports.revenue');
    
    // Facility Customization Routes
    Route::get('customization/{facility}/edit', [FacilityCustomizationController::class, 'edit'])->name('customization.edit');
    Route::put('customization/{facility}', [FacilityCustomizationController::class, 'update'])->name('customization.update');
    Route::get('customization/{facility}/preview', [FacilityCustomizationController::class, 'preview'])->name('customization.preview');
    Route::delete('customization/{facility}/reset', [FacilityCustomizationController::class, 'reset'])->name('customization.reset');
    Route::post('customization/{facility}/preset', [FacilityCustomizationController::class, 'applyPreset'])->name('customization.preset');
    Route::post('customization/test-upload', [FacilityCustomizationController::class, 'testUpload'])->name('customization.test-upload');

    // Enhanced Financial Management System for Facilities
    Route::prefix('financial')->name('financial.')->group(function () {
        Route::get('/dashboard', [FacilityFinancialController::class, 'dashboard'])->name('dashboard');
        
        // Offers Management
        Route::get('/offers', [FacilityFinancialController::class, 'offers'])->name('offers');
        Route::get('/offers/create', [FacilityFinancialController::class, 'createOffer'])->name('create-offer');
        Route::post('/offers/create', [FacilityFinancialController::class, 'createOffer'])->name('store-offer');
        Route::get('/offers/{id}/edit', [FacilityFinancialController::class, 'updateOffer'])->name('edit-offer');
        Route::post('/offers/{id}/edit', [FacilityFinancialController::class, 'updateOffer'])->name('update-offer');
        Route::post('/offers/{id}/toggle-status', [FacilityFinancialController::class, 'toggleOfferStatus'])->name('toggle-offer-status');
        
        // Contracts Management
        Route::get('/contracts', [FacilityFinancialController::class, 'contracts'])->name('contracts');
        Route::get('/contracts/{id}', [FacilityFinancialController::class, 'contractDetails'])->name('contract-details');
        Route::put('/contracts/{id}/status', [FacilityFinancialController::class, 'updateContractStatus'])->name('update-contract-status');
        
        // Payments Management
        Route::get('/payments', [FacilityFinancialController::class, 'payments'])->name('payments');
        Route::post('/payments/{id}/confirm', [FacilityFinancialController::class, 'confirmPayment'])->name('confirm-payment');
        Route::post('/payments/{id}/reject', [FacilityFinancialController::class, 'rejectPayment'])->name('reject-payment');
    });

    // Accounting System Routes
    Route::prefix('accounting')->name('accounting.')->group(function () {
        // Main Accounting Dashboard
        Route::get('/', [AccountingController::class, 'dashboard'])->name('dashboard');
        Route::get('/setup', [AccountingController::class, 'setup'])->name('setup');
        Route::post('/setup', [AccountingController::class, 'createDefaultSetup'])->name('setup.create');
        
        // Accounting Entries
        Route::get('/entries', [AccountingController::class, 'entriesIndex'])->name('entries.index');
        Route::get('/entries/create', [AccountingController::class, 'createEntry'])->name('entries.create');
        Route::post('/entries', [AccountingController::class, 'storeEntry'])->name('entries.store');
        Route::get('/entries/export', [AccountingController::class, 'exportEntries'])->name('entries.export');
        Route::get('/entries/{entry}', [AccountingController::class, 'showEntry'])->name('entries.show');
        Route::post('/entries/{entry}/reverse', [AccountingController::class, 'reverseEntry'])->name('entries.reverse');

        // Journal entries (multi-line, gap-free numbers) and ledger integrity
        Route::get('journals/integrity', [\App\Http\Controllers\Facility\JournalEntryController::class, 'integrity'])->name('journals.integrity');
        Route::post('journals/{journal}/post', [\App\Http\Controllers\Facility\JournalEntryController::class, 'post'])->name('journals.post');
        Route::post('journals/{journal}/reverse', [\App\Http\Controllers\Facility\JournalEntryController::class, 'reverse'])->name('journals.reverse');
        Route::resource('journals', \App\Http\Controllers\Facility\JournalEntryController::class);

        // Fiscal years: year-end close, reopen, opening balances
        Route::get('fiscal-years', [\App\Http\Controllers\Facility\FiscalYearController::class, 'index'])->name('fiscal-years.index');
        Route::post('fiscal-years/opening-balances', [\App\Http\Controllers\Facility\FiscalYearController::class, 'openingBalances'])->name('fiscal-years.opening');
        Route::post('fiscal-years/{year}/close', [\App\Http\Controllers\Facility\FiscalYearController::class, 'close'])->whereNumber('year')->name('fiscal-years.close');
        Route::post('fiscal-years/{year}/reopen', [\App\Http\Controllers\Facility\FiscalYearController::class, 'reopen'])->whereNumber('year')->name('fiscal-years.reopen');

        // Fixed assets register (IAS 16)
        Route::get('fixed-assets', [\App\Http\Controllers\Facility\FixedAssetController::class, 'index'])->name('fixed-assets.index');
        Route::post('fixed-assets', [\App\Http\Controllers\Facility\FixedAssetController::class, 'store'])->name('fixed-assets.store');
        Route::post('fixed-assets/depreciation', [\App\Http\Controllers\Facility\FixedAssetController::class, 'depreciate'])->name('fixed-assets.depreciate');
        Route::put('fixed-assets/categories/{category}', [\App\Http\Controllers\Facility\FixedAssetController::class, 'updateCategory'])->name('fixed-assets.categories.update');
        Route::get('fixed-assets/{asset}', [\App\Http\Controllers\Facility\FixedAssetController::class, 'show'])->name('fixed-assets.show');
        Route::post('fixed-assets/{asset}/dispose', [\App\Http\Controllers\Facility\FixedAssetController::class, 'dispose'])->name('fixed-assets.dispose');
        // التطوير العقاري (IAS 2 / IFRS 15 / IAS 23 / وافي / ضريبة التصرفات العقارية)
        Route::get('real-estate', [\App\Http\Controllers\Facility\RealEstateController::class, 'index'])->name('real-estate.index');
        Route::post('real-estate', [\App\Http\Controllers\Facility\RealEstateController::class, 'store'])->name('real-estate.store');
        Route::post('real-estate/warranty', [\App\Http\Controllers\Facility\RealEstateController::class, 'warranty'])->name('real-estate.warranty');
        Route::get('real-estate/rett', [\App\Http\Controllers\Facility\RealEstateController::class, 'rett'])->name('real-estate.rett');
        Route::post('real-estate/loans', [\App\Http\Controllers\Facility\RealEstateController::class, 'storeLoan'])->name('real-estate.loans.store');
        Route::post('real-estate/loans/interest', [\App\Http\Controllers\Facility\RealEstateController::class, 'accrueInterest'])->name('real-estate.loans.interest');
        Route::post('real-estate/loans/{loan}/repay', [\App\Http\Controllers\Facility\RealEstateController::class, 'repayLoan'])->name('real-estate.loans.repay');
        Route::get('real-estate/{project}', [\App\Http\Controllers\Facility\RealEstateController::class, 'show'])->name('real-estate.show');
        Route::put('real-estate/{project}', [\App\Http\Controllers\Facility\RealEstateController::class, 'update'])->name('real-estate.update');
        Route::post('real-estate/{project}/units', [\App\Http\Controllers\Facility\RealEstateController::class, 'units'])->name('real-estate.units');
        Route::post('real-estate/{project}/prices', [\App\Http\Controllers\Facility\RealEstateController::class, 'prices'])->name('real-estate.prices');
        Route::post('real-estate/{project}/costs', [\App\Http\Controllers\Facility\RealEstateController::class, 'cost'])->name('real-estate.costs');
        Route::post('real-estate/{project}/stage', [\App\Http\Controllers\Facility\RealEstateController::class, 'stage'])->name('real-estate.stage');
        Route::post('real-estate/{project}/sales', [\App\Http\Controllers\Facility\RealEstateController::class, 'storeSale'])->name('real-estate.sales.store');
        Route::post('real-estate/{project}/escrow/withdraw', [\App\Http\Controllers\Facility\RealEstateController::class, 'withdraw'])->name('real-estate.escrow.withdraw');
        Route::post('real-estate/sales/{sale}/confirm', [\App\Http\Controllers\Facility\RealEstateController::class, 'confirm'])->name('real-estate.confirm');
        Route::post('real-estate/sales/{sale}/collect', [\App\Http\Controllers\Facility\RealEstateController::class, 'collect'])->name('real-estate.collect');
        Route::post('real-estate/sales/{sale}/rett', [\App\Http\Controllers\Facility\RealEstateController::class, 'payRett'])->name('real-estate.pay-rett');
        Route::post('real-estate/sales/{sale}/handover', [\App\Http\Controllers\Facility\RealEstateController::class, 'handover'])->name('real-estate.handover');
        Route::post('real-estate/sales/{sale}/cancel', [\App\Http\Controllers\Facility\RealEstateController::class, 'cancel'])->name('real-estate.cancel');

        // Chart of Accounts
        Route::get('chart-of-accounts/export', [ChartOfAccountController::class, 'export'])->name('chart-of-accounts.export');
        Route::post('chart-of-accounts/{account}/opening-balance', [ChartOfAccountController::class, 'updateOpeningBalance'])->name('chart-of-accounts.opening-balance');
        Route::post('chart-of-accounts/create-default', [ChartOfAccountController::class, 'createDefault'])->name('chart-of-accounts.create-default');
        Route::resource('chart-of-accounts', ChartOfAccountController::class);
        
        // Accounting Periods
        Route::resource('periods', AccountingPeriodController::class);
        Route::post('periods/{period}/close', [AccountingPeriodController::class, 'close'])->name('periods.close');
        Route::post('periods/{period}/lock', [AccountingPeriodController::class, 'lock'])->name('periods.lock');
        Route::post('periods/{period}/unlock', [AccountingPeriodController::class, 'unlock'])->name('periods.unlock');
        
        // Tax Rates
        Route::resource('tax-rates', TaxRateController::class);

        // Bank reconciliation, receipt/payment vouchers, VAT return
        Route::get('reconciliations', [AccountingControlsController::class, 'reconciliations'])->name('reconciliations.index');
        Route::post('reconciliations', [AccountingControlsController::class, 'startReconciliation'])->name('reconciliations.start');
        Route::get('reconciliations/{reconciliation}', [AccountingControlsController::class, 'showReconciliation'])->name('reconciliations.show');
        Route::post('reconciliations/{reconciliation}/complete', [AccountingControlsController::class, 'completeReconciliation'])->name('reconciliations.complete');
        Route::post('reconciliations/{reconciliation}/adjust', [AccountingControlsController::class, 'adjustReconciliation'])->name('reconciliations.adjust');
        Route::delete('reconciliations/{reconciliation}', [AccountingControlsController::class, 'destroyReconciliation'])->name('reconciliations.destroy');
        Route::get('vouchers', [AccountingControlsController::class, 'vouchers'])->name('vouchers.index');
        Route::post('vouchers', [AccountingControlsController::class, 'storeVoucher'])->name('vouchers.store');
        Route::post('vouchers/backfill', [AccountingControlsController::class, 'backfillVouchers'])->name('vouchers.backfill');
        Route::get('vouchers/payment/{payment}', [AccountingControlsController::class, 'paymentVoucher'])->name('vouchers.payment');
        Route::get('vouchers/{voucher}', [AccountingControlsController::class, 'showVoucher'])->name('vouchers.show');
        Route::post('vouchers/{voucher}/void', [AccountingControlsController::class, 'voidVoucher'])->name('vouchers.void');
        Route::get('vat-return', [AccountingControlsController::class, 'vat'])->name('vat');
        Route::post('vat-return', [AccountingControlsController::class, 'fileVat'])->name('vat.file');
        Route::get('vat-return/export', [AccountingControlsController::class, 'exportVat'])->name('vat.export');

        // Zakat return (الزكاة): compute from the ledger, review, post, export
        Route::get('zakat', [\App\Http\Controllers\Facility\ZakatController::class, 'index'])->name('zakat.index');
        Route::post('zakat', [\App\Http\Controllers\Facility\ZakatController::class, 'compute'])->name('zakat.compute');
        Route::post('zakat/{assessment}/post', [\App\Http\Controllers\Facility\ZakatController::class, 'post'])->name('zakat.post');
        Route::post('zakat/{assessment}/unpost', [\App\Http\Controllers\Facility\ZakatController::class, 'unpost'])->name('zakat.unpost');
        Route::get('zakat/{assessment}/export', [\App\Http\Controllers\Facility\ZakatController::class, 'export'])->name('zakat.export');

        // ربط الحسابات: per-company posting account map and cash/bank list
        Route::get('posting-accounts', [\App\Http\Controllers\Facility\PostingAccountController::class, 'index'])->name('posting-accounts.index');
        Route::put('posting-accounts', [\App\Http\Controllers\Facility\PostingAccountController::class, 'update'])->name('posting-accounts.update');

        // Payments to non-residents & imports: withholding tax, reverse charge, customs VAT
        Route::get('foreign-payments', [\App\Http\Controllers\Facility\ForeignPaymentController::class, 'index'])->name('foreign-payments.index');
        Route::post('foreign-payments', [\App\Http\Controllers\Facility\ForeignPaymentController::class, 'store'])->name('foreign-payments.store');
        Route::post('foreign-payments/rates', [\App\Http\Controllers\Facility\ForeignPaymentController::class, 'rates'])->name('foreign-payments.rates');
        Route::post('foreign-payments/settle', [\App\Http\Controllers\Facility\ForeignPaymentController::class, 'settle'])->name('foreign-payments.settle');
        Route::get('foreign-payments/export', [\App\Http\Controllers\Facility\ForeignPaymentController::class, 'export'])->name('foreign-payments.export');
        Route::post('foreign-payments/{payment}/reverse', [\App\Http\Controllers\Facility\ForeignPaymentController::class, 'reverse'])->name('foreign-payments.reverse');

        // Management accounting: cost centres & branches, revenue by % of completion
        Route::get('cost-centers', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'costCenters'])->name('cost-centers.index');
        Route::post('cost-centers', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'storeCenter'])->name('cost-centers.store');
        Route::put('cost-centers/{center}', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'updateCenter'])->name('cost-centers.update');
        Route::post('branches', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'storeBranch'])->name('cost-centers.branches.store');
        Route::put('branches/{branch}', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'updateBranch'])->name('cost-centers.branches.update');
        Route::get('revenue-recognition', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'revenueRecognition'])->middleware('platform.mode:contracting')->name('revenue-recognition.index');
        Route::post('revenue-recognition', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'postAllRecognition'])->middleware('platform.mode:contracting')->name('revenue-recognition.post');
        
        // Budgets
        Route::resource('budgets', BudgetController::class);
        Route::post('budgets/{budget}/approve', [BudgetController::class, 'approve'])->name('budgets.approve');
        Route::post('budgets/{budget}/activate', [BudgetController::class, 'activate'])->name('budgets.activate');
        Route::post('budgets/{budget}/complete', [BudgetController::class, 'complete'])->name('budgets.complete');
        Route::post('budgets/{budget}/cancel', [BudgetController::class, 'cancel'])->name('budgets.cancel');
        
        // Financial Reports
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [FinancialReportController::class, 'index'])->name('index');
            Route::get('/income-statement', [FinancialReportController::class, 'incomeStatement'])->name('income-statement');
            Route::get('/balance-sheet', [FinancialReportController::class, 'balanceSheet'])->name('balance-sheet');
            Route::get('/cash-flow', [FinancialReportController::class, 'cashFlow'])->name('cash-flow');
            Route::get('/budget-report', [FinancialReportController::class, 'budgetReport'])->name('budget-report');
            Route::get('/trial-balance', [FinancialReportController::class, 'trialBalance'])->name('trial-balance');
            Route::get('/account-details', [FinancialReportController::class, 'accountDetails'])->name('account-details');
            Route::get('/custom', [FinancialReportController::class, 'customReport'])->name('custom');
            Route::get('/cash-forecast', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'cashForecast'])->name('cash-forecast');
            Route::get('/consolidated', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'consolidated'])->name('consolidated');
            Route::post('/consolidated/intercompany', [\App\Http\Controllers\Facility\FacilityManagementAccountingController::class, 'intercompany'])->name('consolidated.intercompany');
            Route::get('/export-all', [FinancialReportController::class, 'exportAll'])->name('export-all');
            Route::get('/export-income-statement', [FinancialReportController::class, 'exportIncomeStatement'])->name('export-income-statement');
            Route::get('/export-balance-sheet', [FinancialReportController::class, 'exportBalanceSheet'])->name('export-balance-sheet');
            Route::get('/export-cash-flow', [FinancialReportController::class, 'exportCashFlow'])->name('export-cash-flow');
            Route::get('/export-budget-report', [FinancialReportController::class, 'exportBudgetReport'])->name('export-budget-report');
            Route::get('/export-trial-balance', [FinancialReportController::class, 'exportTrialBalance'])->name('export-trial-balance');
            Route::get('/export-account-details', [FinancialReportController::class, 'exportAccountDetails'])->name('export-account-details');
            Route::get('/export-custom', [FinancialReportController::class, 'exportCustomReport'])->name('export-custom');
            Route::get('/download/{file}', [FinancialReportController::class, 'download'])->name('download');
            // Heavy reports prepared in the background (queue), downloaded when ready
            Route::get('/runs', [\App\Http\Controllers\Facility\ReportRunController::class, 'index'])->name('runs.index');
            Route::post('/runs', [\App\Http\Controllers\Facility\ReportRunController::class, 'store'])->name('runs.store');
            Route::get('/runs/{run}/download', [\App\Http\Controllers\Facility\ReportRunController::class, 'download'])->whereNumber('run')->name('runs.download');
            Route::get('/runs/{run}/status', [\App\Http\Controllers\Facility\ReportRunController::class, 'status'])->whereNumber('run')->name('runs.status');
        });
        
        // Reports and Analytics (moved to nested reports group above)
        // Route::get('/reports', [FacilityFinancialController::class, 'reports'])->name('reports');
        Route::get('/reports/export', [FacilityFinancialController::class, 'exportReports'])->name('export-reports');
        
        // Accounting Entries
        Route::get('/accounting-entries', [FacilityFinancialController::class, 'accountingEntries'])->name('accounting-entries');
    });
});
