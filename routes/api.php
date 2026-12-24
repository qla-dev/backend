<?php

use App\Http\Controllers\Api\AiCallLogController;
use App\Http\Controllers\Api\AircraftController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BulkLoadScanController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CompanyInvitationController;
use App\Http\Controllers\Api\CompanyMembershipController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\CustomsDocumentController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DispatchChatController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\EmailCampaignController;
use App\Http\Controllers\Api\EmailCampaignRecipientController;
use App\Http\Controllers\Api\EmailTemplateController;
use App\Http\Controllers\Api\FleetAccessController;
use App\Http\Controllers\Api\FuelStationController;
use App\Http\Controllers\Api\HsCodeController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\InvoiceItemController;
use App\Http\Controllers\Api\LenaGuidedAnswerController;
use App\Http\Controllers\Api\LandingStatsController;
use App\Http\Controllers\Api\LoadController;
use App\Http\Controllers\Api\LoadDraftController;
use App\Http\Controllers\Api\LoadInvoiceDocumentController;
use App\Http\Controllers\Api\LoadNoteController;
use App\Http\Controllers\Api\LoadScanController;
use App\Http\Controllers\Api\LoadStopController;
use App\Http\Controllers\Api\MessageAttachmentController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\OfferController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentInvoiceDocumentController;
use App\Http\Controllers\Api\PublicTrackingController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\RouteController;
use App\Http\Controllers\Api\RouteStopController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\ShipmentWorkspaceController;
use App\Http\Controllers\Api\ShipmentInvoiceDocumentController;
use App\Http\Controllers\Api\SubscriptionPackageController;
use App\Http\Controllers\Api\TrackingEventController;
use App\Http\Controllers\Api\UsageController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserSubscriptionController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VehicleLocationController;
use App\Http\Controllers\Api\VehicleReturnInspectionController;
use App\Http\Controllers\Api\VesselController;
use App\Http\Controllers\Api\WarehouseController;
use App\Http\Controllers\Api\WarehouseMovementController;
use Illuminate\Support\Facades\Route;

Route::post('lena-guest/session', [\App\Http\Controllers\Api\LenaGuestController::class, 'store'])->middleware('throttle:5,1');

Route::get('health', fn () => response()->json(['message' => 'Freightbook.ai API is healthy.', 'data' => ['status' => 'ok', 'timestamp' => now()->toIso8601String()], 'meta' => [], 'errors' => []]));

// Static JSON reports kept in resources/reports, viewable in the browser.
Route::get('reports/{slug}', fn (string $slug) => is_file($path = resource_path("reports/$slug.json"))
    ? response()->file($path, ['Content-Type' => 'application/json; charset=utf-8'])
    : abort(404))->where('slug', '[a-z0-9\-]+');

// Shared, non-personalized questions and translations for web and mobile.
Route::get('lena/catalog',[\App\Http\Controllers\Api\LenaCatalogController::class, 'show']);

// Curated laws cited by Lena's consultation mode. They contain no account-specific data and open
// directly in a new browser tab from the source card.
Route::get('legal-sources/{source}', [\App\Http\Controllers\Api\LegalSourceController::class, 'show'])
    ->where('source', '[a-z0-9-]+');

// Public: the social-registration screen needs to list roles before the user has a session token.
Route::get('role-options', [RoleController::class, 'options']);

// Public landing-page preview. This returns only safe summary fields for currently posted loads.
Route::get('public-loads', [LoadController::class, 'publicIndex']);

// Public landing-page pricing table - same active packages the in-app Pricing screen shows.
Route::get('public-subscription-packages', [SubscriptionPackageController::class, 'index']);

// Public landing-page module counts. Aggregate values only; no customer or tariff data is exposed.
Route::get('public-module-counts', [LandingStatsController::class, 'index'])->middleware('throttle:60,1');

// Exact-number public shipment lookup used by the landing-page Lena tracking flow.
Route::get('public-tracking/{trackingNumber}', [PublicTrackingController::class, 'show'])
    ->where('trackingNumber', 'FB-[CRLZS]-[0-9]{5}')
    ->middleware('throttle:30,1');

Route::prefix('auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('google', [AuthController::class, 'google']);
    Route::post('apple', [AuthController::class, 'apple']);
    Route::middleware(['auth:sanctum', 'lena.guest', \App\Http\Middleware\EnsureFleetResourceScope::class, \App\Http\Middleware\GuardFormDraftSubmission::class])->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::put('profile', [AuthController::class, 'updateProfile']);
        Route::post('profile/image', [AuthController::class, 'uploadImage']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'lena.guest', \App\Http\Middleware\EnsureFleetResourceScope::class, \App\Http\Middleware\GuardFormDraftSubmission::class])->group(function (): void {
    Route::prefix('accounting/{company}')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\OperationalComplianceController::class)->group(function () {
        Route::get('ops/today', 'today');
        Route::get('ops/operational-overview', 'overview');
        Route::patch('ops/orders/{order}/transport-flow', [\App\Http\Controllers\Api\TransportFlowController::class, 'save'])->whereNumber('order');
        Route::get('ops/checklist-versions', 'templates');
        Route::post('ops/checklist-versions', 'templates');
        Route::match(['get','post'],'ops/orders/{order}/cargo-review','cargoReview')->whereNumber('order');
        Route::post('ops/orders/{order}/optional-tasks','optionalTasks')->whereNumber('order');
        Route::get('ops/orders/{order}/compliance', 'show')->whereNumber('order');
        Route::patch('ops/orders/{order}/checklist', 'checklist')->whereNumber('order');
        Route::post('ops/orders/{order}/inspections', 'inspection')->whereNumber('order');
        Route::post('ops/orders/{order}/compliance-documents', 'linkDocument')->whereNumber('order');
        Route::get('country-profile', 'profile');
        Route::put('country-profile', 'profile');
        Route::post('verifications', 'verification');
        Route::patch('verifications/{verification}/review', 'review')->whereNumber('verification');
        Route::get('verification-documents/{document}', 'evidence')->whereNumber('document');
    });

    Route::prefix('transport-orders')->controller(\App\Http\Controllers\Api\OpsPortalController::class)->group(function(){
        Route::get('by-load/{load}', 'showForLoad')->whereNumber('load');
        Route::get('','index');Route::post('sync-bookings','syncMine');Route::get('{order}','show')->whereNumber('order');
        Route::post('{order}/prepare','prepare')->whereNumber('order');Route::post('{order}/link-customer','linkCustomer')->whereNumber('order');Route::post('{order}/documents','documents')->whereNumber('order');Route::get('{order}/documents/{document}','download')->whereNumber('order')->whereNumber('document');
        Route::match(['get','post'],'{order}/supply-chain','supplyChain')->whereNumber('order');Route::post('{order}/assign-documents','assignDocuments')->whereNumber('order');Route::post('{order}/receive','receive')->whereNumber('order');Route::post('{order}/invite','invite')->whereNumber('order');
        Route::post('{order}/accept','accept')->whereNumber('order');Route::post('{order}/revoke','revoke')->whereNumber('order');Route::get('{order}/participants','participants')->whereNumber('order');
        Route::match(['get','post'],'{order}/cargo-review','review')->whereNumber('order');
    });
    Route::get('shipment-workspaces/{shipmentWorkspace}/ops-today',[\App\Http\Controllers\Api\ShipmentWorkspaceController::class,'opsToday'])->whereNumber('shipmentWorkspace');
    Route::get('accounting/workspaces', [\App\Http\Controllers\Api\AccountingController::class, 'workspaces']);
    Route::get('accounting/companies', [\App\Http\Controllers\Api\AccountingController::class, 'companies']);
    Route::prefix('accounting/{company}')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\AccountingController::class)->group(function (): void {
        Route::get('context', 'context');
        Route::get('overview', 'overview');
        Route::get('permissions', 'permissionMembers');
        Route::post('permissions', 'permissions');
        Route::post('settings', 'settings');
        Route::post('accounts', 'account');
        Route::post('accounts/import', 'importAccounts');
        Route::post('periods', 'period');
        Route::post('periods/{period}/status', 'periodStatus')->whereNumber('period');
        Route::post('rules', 'rule');
        Route::post('rules/{rule}/approve', 'approveRule')->whereNumber('rule');
        Route::post('invoices', 'createInvoice');
        Route::put('invoices/{invoice}', 'updateInvoice')->whereNumber('invoice');
        Route::post('invoices/{invoice}/preview', 'preview')->whereNumber('invoice');
        Route::post('invoices/{invoice}/corrective', 'corrective')->whereNumber('invoice');
        Route::get('invoices/{invoice}/print', 'printInvoice')->whereNumber('invoice');
        Route::post('invoices/{invoice}/deliver', 'deliver')->whereNumber('invoice');
        Route::post('invoices/{invoice}/documents', 'attachDocuments')->whereNumber('invoice');
        Route::post('invoices/{invoice}/{action}', 'invoiceAction')->whereNumber('invoice')->where('action', 'submit|approve|reject|issue|post');
        Route::post('bank', 'bank');
        Route::post('allocations', 'allocate');
        Route::post('allocations/{allocation}/reverse', 'reverseAllocation')->whereNumber('allocation');
        Route::post('advances', 'advance');
        Route::post('estimates', 'estimate');
        Route::post('journal', 'journal');
        Route::post('entries/{entry}/reverse', 'reverse')->whereNumber('entry');
        Route::get('vat', 'vat');
        Route::get('reports', 'reports');
        Route::post('partners', 'partner');
        Route::post('jobs/invoice', 'fromJob');
    });
    Route::prefix('accounting/{company}')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\SmartPosController::class)->group(function (): void {
        Route::get('pos/status', 'status');
        Route::get('pos/operations', 'operations');
        Route::get('pos/duplicate-options', 'duplicateOptions');
        Route::get('pos/summary', 'summary');
        Route::post('pos/invoices/{invoice}/fiscalise', 'fiscalise')->whereNumber('invoice');
        Route::post('pos/invoices/{invoice}/refund', 'refund')->whereNumber('invoice');
        Route::post('pos/invoices/{invoice}/confirm', 'confirm')->whereNumber('invoice');
        Route::post('pos/reports/{type}', 'report')->where('type', 'daily|snapshot|periodic|duplicate|text');
        Route::get('pantheon', 'pantheon');
        Route::post('pantheon', 'savePantheon');
        Route::post('pantheon/test', 'testPantheon');
        Route::get('pantheon/preview', 'previewPantheon');
        Route::post('pantheon/sync', 'syncPantheon');
        Route::post('pantheon/export', 'exportPantheon');
    });
    Route::prefix('accounting/{company}/crm')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\CrmController::class)->group(function (): void {
        Route::get('', 'overview');
        Route::get('report', 'report');
        Route::post('sync', 'sync');
        Route::post('pantheon/push', 'push');
        Route::match(['get', 'post'], 'pantheon/settings', 'pushSettings');
        Route::post('documents', 'store');
        Route::get('documents/{document}', 'show')->whereNumber('document');
        Route::get('documents/{document}/logistics',[\App\Http\Controllers\Api\CrmLogisticsController::class,'index'])->whereNumber('document');
        Route::post('documents/{document}/logistics',[\App\Http\Controllers\Api\CrmLogisticsController::class,'save'])->whereNumber('document');
        Route::post('documents/{document}/logistics/suppliers',[\App\Http\Controllers\Api\CrmLogisticsController::class,'supplier'])->whereNumber('document');
        Route::post('documents/{document}/logistics/versions',[\App\Http\Controllers\Api\CrmLogisticsController::class,'version'])->whereNumber('document');
        Route::post('documents/{document}/logistics/versions/{version}/accept',[\App\Http\Controllers\Api\CrmLogisticsController::class,'accept'])->whereNumber(['document','version']);
        Route::post('documents/{document}/logistics/reopen',[\App\Http\Controllers\Api\CrmLogisticsController::class,'reopen'])->whereNumber('document');
        Route::patch('documents/{document}', 'update')->whereNumber('document');
        Route::post('follow-ups', 'followUp');
        Route::post('follow-ups/{followUp}/done', 'completeFollowUp')->whereNumber('followUp');
    });
    // Product/service catalogue (CRM, templates, POS); PANTHEON tHE_SetItem only through catalog/pantheon/sync.
    Route::prefix('accounting/{company}/catalog')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\CatalogController::class)->group(function (): void {
        Route::get('', 'index');
        Route::post('', 'save');
        Route::match(['get', 'post'], 'pantheon/settings', 'pantheonSettings');
        Route::post('pantheon/sync', 'syncPantheon');
    });
    // FreightBook Ops work orders: local data only; PANTHEON is reached through ops/pantheon/sync.
    Route::prefix('accounting/{company}/ops')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\OpsController::class)->group(function (): void {
        Route::get('', 'overview');
        Route::post('orders', 'store');
        Route::post('sync-bookings','syncBookings');
        Route::get('intake-options', 'intakeOptions');
        Route::post('intake-scan', 'scanIntake')->middleware('throttle:10,1');
        Route::post('orders/{order}/confirm', 'confirmInquiry')->whereNumber('order');
        Route::get('orders/{order}', 'show')->whereNumber('order');
        Route::get('loads/{load}/order', 'showForLoad')->whereNumber('load');
        Route::patch('orders/{order}', 'update')->whereNumber('order');
        Route::post('orders/{order}/work', 'work')->whereNumber('order');
        Route::post('orders/{order}/events', 'event')->whereNumber('order');
        Route::post('orders/{order}/close', 'close')->whereNumber('order');
        Route::post('orders/{order}/reopen', 'reopen')->whereNumber('order');
    });
    Route::prefix('accounting/{company}/integrations/ops-pantheon')->whereNumber('company')->middleware(\App\Http\Middleware\InitializePersonalWorkspace::class)->controller(\App\Http\Controllers\Api\OpsController::class)->group(function (): void {
        Route::get('', 'pantheon');
        Route::post('', 'savePantheon');
        Route::post('sync', 'syncPantheon');
    });
    Route::get('lena-guest/current', [\App\Http\Controllers\Api\LenaGuestController::class, 'current']);
    Route::post('lena-guest/publish', [\App\Http\Controllers\Api\LenaGuestController::class, 'publish'])->middleware('throttle:5,1');
    Route::middleware('role:superadmin,master')->group(function (): void {
        Route::get('lena-guest/conversations', [\App\Http\Controllers\Api\LenaGuestController::class, 'index']);
        Route::get('lena-guest/conversations/{conversation}', [\App\Http\Controllers\Api\LenaGuestController::class, 'show']);
    });
    Route::get('fuel-stations', [FuelStationController::class, 'index'])->middleware('throttle:120,1');
    Route::get('vehicles/{vehicle}/return-inspections', [VehicleReturnInspectionController::class, 'index']);
    Route::get('vehicle-return-photos/{photo}', [VehicleReturnInspectionController::class, 'photo']);
    Route::get('fleet-operations/companies', [\App\Http\Controllers\Api\FleetOperationsController::class, 'companies']);
    Route::get('fleet-operations/notifications', [\App\Http\Controllers\Api\FleetOperationsController::class, 'notifications']);
    Route::prefix('fleet-operations/{company}')->whereNumber('company')->controller(\App\Http\Controllers\Api\FleetOperationsController::class)->group(function (): void {
        Route::get('vehicle-workflow/{id}',[\App\Http\Controllers\Api\FleetWorkflowController::class,'index'])->whereNumber('id');
        Route::get('workflow-alerts',[\App\Http\Controllers\Api\FleetWorkflowController::class,'alerts']);
        Route::post('vehicle-workflow/{id}/review',[\App\Http\Controllers\Api\FleetWorkflowController::class,'review'])->whereNumber('id');
        Route::post('vehicle-workflow/{id}/tasks',[\App\Http\Controllers\Api\FleetWorkflowController::class,'storeTask'])->whereNumber('id');
        Route::post('vehicle-workflow/{id}/tasks/{task}',[\App\Http\Controllers\Api\FleetWorkflowController::class,'updateTask'])->whereNumber(['id','task']);
        Route::get('vehicle-couplings/{id}', [\App\Http\Controllers\Api\FleetCouplingController::class,'index'])->whereNumber('id');
        Route::post('vehicle-couplings/{id}', [\App\Http\Controllers\Api\FleetCouplingController::class,'attach'])->whereNumber('id');
        Route::post('vehicle-couplings/{id}/{coupling}/detach', [\App\Http\Controllers\Api\FleetCouplingController::class,'detach'])->whereNumber(['id','coupling']);
        Route::get('depots', [\App\Http\Controllers\Api\FleetDepotController::class,'index']);
        Route::post('depots', [\App\Http\Controllers\Api\FleetDepotController::class,'save']);
        Route::patch('depots/{id}', [\App\Http\Controllers\Api\FleetDepotController::class,'save'])->whereNumber('id');
        Route::get('permissions', [\App\Http\Controllers\Api\FleetDepotController::class,'permissions']);
        Route::put('permissions/{user}', [\App\Http\Controllers\Api\FleetDepotController::class,'grant'])->whereNumber('user');
        Route::get('overview', [\App\Http\Controllers\Api\FleetDepotController::class,'overview']);
        Route::patch('vehicle-service/{id}', [\App\Http\Controllers\Api\FleetDepotController::class,'service'])->whereNumber('id');
        Route::get('vehicle-details/{id}', [\App\Http\Controllers\Api\FleetDepotController::class,'detail'])->whereNumber('id');
        Route::patch('vehicle-depots/{id}', [\App\Http\Controllers\Api\FleetDepotController::class,'assignDepot'])->whereNumber('id');
        Route::get('context', 'context');
        Route::get('handovers', 'handovers');
        Route::post('handovers', 'createHandover');
        Route::get('handovers/{id}', 'handoverDetail')->whereNumber('id');
        Route::post('handovers/{id}/review', 'review')->whereNumber('id');
        Route::get('damages', 'damages');
        Route::get('damages/{id}', 'damageDetail')->whereNumber('id');
        Route::patch('damages/{id}', 'updateDamage')->whereNumber('id');
        Route::post('damages/{id}/files', 'upload')->whereNumber('id');
        Route::get('files/{id}', 'file')->whereNumber('id');
        Route::patch('vehicles/{id}', 'vehicle')->whereNumber('id');
        Route::get('tours', 'tourList');
        Route::post('tours/import', 'importTours');
        Route::post('import-mapping', 'mapping')->middleware('throttle:20,1');
        Route::get('tours/{id}', 'tourDetail')->whereNumber('id');
        Route::get('tour-load-options', 'tourLoadOptions');
        Route::post('tours/{id}/{action}', 'tourAction')->whereNumber('id')->where('action','assign|loads|lock|reopen|complete');
        Route::post('notifications/{id}/read', 'readNotification')->whereNumber('id');
    });
    Route::get('reviews', [ReviewController::class, 'index']);
    Route::post('reviews', [ReviewController::class, 'store'])->middleware('throttle:20,1');
    Route::get('loads/{load}/invoice/{document}', LoadInvoiceDocumentController::class)
        ->where('document', 'predracun|a4-faktura');
    Route::get('shipments/{shipment}/invoice/{document}', ShipmentInvoiceDocumentController::class)
        ->where('document', 'predracun|a4-faktura');
    Route::post('load-scans/bulk', [BulkLoadScanController::class, 'store'])->middleware('throttle:5,1');
    Route::post('load-scans/bulk/text', [BulkLoadScanController::class, 'scanText'])->middleware('throttle:5,1');
    Route::get('loads/tracking-status-counts', [LoadController::class, 'trackingStatusCounts']);
    Route::get('loads/profile-status-counts', [LoadController::class, 'profileStatusCounts']);
    // The load planner's rack rows, a page at a time: current tracking loads, and (below) warehouse stock.
    Route::get('load-planning/racks/tracking', [LoadController::class, 'rackLoads']);

    // Customers, independent drivers, and logistics companies can post loads; superadmin/master keep their usual override.
    Route::middleware('role:user,driver,company,manager,dispatcher,customs_officer,superadmin,master')->group(function (): void {
        Route::post('loads', [LoadController::class, 'store']);
        Route::post('loads/bulk', [LoadController::class, 'bulkStore']);
    });

    // Warehouses are user-owned facilities. These roles may create and manage their own rows;
    // protected admins may additionally manage any facility in the network.
    Route::middleware('role:user,driver,company,manager,dispatcher,customs_officer,warehouse,superadmin,master')->group(function (): void {
        Route::get('warehouse/overview', [WarehouseController::class, 'overview']);
        Route::get('load-planning/racks/warehouse', [WarehouseController::class, 'rackStock']);
        Route::get('warehouses/{warehouse}/status', [WarehouseController::class, 'status']);
        Route::patch('warehouses/{warehouse}/company', [WarehouseController::class, 'linkCompany']);
        Route::post('warehouses', [WarehouseController::class, 'store']);
        Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update']);
        Route::delete('warehouses/{warehouse}', [WarehouseController::class, 'destroy']);
    });

    // Fixed-price booking creates a reservation request; the load owner approves it separately.
    Route::middleware('role:driver,company,manager,dispatcher,customs_officer,superadmin,master')->group(function (): void {
        Route::post('loads/{load}/book', [LoadController::class, 'book']);
    });

    Route::get('form-drafts', [\App\Http\Controllers\Api\FormDraftController::class, 'index']);
    Route::get('form-drafts/current', [\App\Http\Controllers\Api\FormDraftController::class, 'current']);
    Route::put('form-drafts/{id}', [\App\Http\Controllers\Api\FormDraftController::class, 'save']);
    Route::delete('form-drafts/{id}', [\App\Http\Controllers\Api\FormDraftController::class, 'close']);
    Route::post('form-drafts/{id}/complete', [\App\Http\Controllers\Api\FormDraftController::class, 'close']);
    Route::post('form-drafts/{id}/rebase', [\App\Http\Controllers\Api\FormDraftController::class, 'rebase']);
    Route::get('vehicle-drafts/current', [\App\Http\Controllers\Api\VehicleDraftController::class, 'show']);
    Route::put('vehicle-drafts/{id}', [\App\Http\Controllers\Api\VehicleDraftController::class, 'save']);
    Route::delete('vehicle-drafts/{id}', [\App\Http\Controllers\Api\VehicleDraftController::class, 'destroy']);
    Route::post('documents/{document}/replace', [DocumentController::class, 'replace'])->whereNumber('document');
    Route::post('documents/upload', [DocumentController::class, 'upload']);
    Route::get('documents/{document}/download', [DocumentController::class, 'download']);

    // A tracked shipment hands over the positions it sampled while driving, in runs rather than one
    // row per request. Registered ahead of the resource below, whose show route would otherwise
    // match 'bulk' as a record id.
    Route::post('vehicle-locations/bulk', [VehicleLocationController::class, 'bulkStore'])
        ->middleware('throttle:120,1');

    Route::post('support-conversation', [ConversationController::class, 'support']);
    Route::apiResources([
        'vehicles' => VehicleController::class,
        'vehicle-locations' => VehicleLocationController::class,
        'load-stops' => LoadStopController::class,
        'offers' => OfferController::class,
        'shipments' => ShipmentController::class,
        'routes' => RouteController::class,
        'route-stops' => RouteStopController::class,
        'tracking-events' => TrackingEventController::class,
        'load-notes' => LoadNoteController::class,
        'load-drafts' => LoadDraftController::class,
        'documents' => DocumentController::class,
        'conversations' => ConversationController::class,
        'messages' => MessageController::class,
    ]);
    Route::apiResource('loads', LoadController::class)->except(['store']);
    Route::apiResource('warehouses', WarehouseController::class)->only(['index', 'show']);
    // The dock ledger a warehouse account works its day from - see WarehouseMovementController.
    Route::apiResource('warehouse-movements', WarehouseMovementController::class);
    Route::apiResource('drivers', DriverController::class)->only(['index', 'show']);
    Route::get('customers/mine', [CustomerController::class, 'index'])->name('customers.mine');
    Route::apiResource('customers', CustomerController::class)->only(['index', 'show']);
    Route::get('customer-options', [CustomerController::class, 'options']);
    Route::post('dispatch-chat/skills', [DispatchChatController::class, 'skills'])->middleware('throttle:60,1');
    Route::post('dispatch-chat/speech', [\App\Http\Controllers\Api\LenaSpeechController::class, 'store'])->middleware('throttle:30,1');
    // The ear to dispatch-chat/speech's mouth: a held mic button sends one recording per turn, so
    // the limit tracks the speech one rather than the stricter per-reply limits below.
    Route::post('dispatch-chat/transcribe', [\App\Http\Controllers\Api\LenaTranscriptionController::class, 'store'])->middleware('throttle:30,1');
    // Lena's live call. The session route mints a single-use ephemeral OpenAI credential; the
    // status route only reports whether a key is configured, so the app can hide the call button
    // on a deployment that has not been given one.
    Route::get('lena-realtime/status', [\App\Http\Controllers\Api\LenaRealtimeController::class, 'status'])->middleware('throttle:60,1');
    Route::post('lena-realtime/session', [\App\Http\Controllers\Api\LenaRealtimeController::class, 'store'])->middleware('throttle:10,1');
    // Reported when a call ends: the realtime API bills per token, and a call's tokens do not
    // exist until it is over, so the mint's log row is completed here rather than at mint time.
    Route::post('lena-realtime/usage', [\App\Http\Controllers\Api\LenaRealtimeController::class, 'usage'])->middleware('throttle:30,1');
    // Both sides of a spoken turn, saved as ordinary messages. A call in free conversation never
    // reaches dispatch-chat, so without this the thread it belongs to would stay empty.
    Route::post('lena-realtime/transcript', [\App\Http\Controllers\Api\LenaRealtimeController::class, 'transcript'])->middleware('throttle:120,1');
    // The skills behind a mode, fetched when a call enters one so they can be pushed into the live
    // realtime session. The text chat selects skills per message; a call is reconfigured instead.
    Route::post('lena-realtime/mode-skills', [\App\Http\Controllers\Api\LenaRealtimeController::class, 'modeSkills'])->middleware('throttle:60,1');
    Route::post('dispatch-chat', [DispatchChatController::class, 'store'])->middleware('throttle:20,1');
    Route::post('lena-guided-answer', [LenaGuidedAnswerController::class, 'store'])->middleware('throttle:30,1');
    Route::post('load-scans', [LoadScanController::class, 'store'])->middleware('throttle:10,1');
    Route::post('load-scans/text', [LoadScanController::class, 'scanText'])->middleware('throttle:10,1');
    Route::post('container-recommendations', \App\Http\Controllers\Api\ContainerRecommendationController::class)->middleware('throttle:60,1');
    Route::post('message-attachments', [MessageAttachmentController::class, 'store'])->middleware('throttle:20,1');
    Route::get('message-attachments/{conversation}/{filename}', [MessageAttachmentController::class, 'show'])
        ->where('filename', '[a-f0-9\-]+\.[a-zA-Z0-9]+');
    Route::get('tariffs/categories', [HsCodeController::class, 'categories'])->middleware('throttle:60,1');
    Route::get('tariffs/catalog', [HsCodeController::class, 'catalog'])->middleware('throttle:60,1');
    Route::get('hs-codes', [HsCodeController::class, 'index'])->middleware('throttle:60,1');
    Route::post('hs-codes/bulk', [HsCodeController::class, 'bulk'])->middleware('throttle:60,1');
    Route::get('customs-documents', [CustomsDocumentController::class, 'index'])->middleware('throttle:60,1');
    Route::post('customs-documents/match', [CustomsDocumentController::class, 'match'])->middleware('throttle:60,1');
    Route::post('loads/{load}/customs-documents/{code}/download', [CustomsDocumentController::class, 'download'])
        ->where('code', '[A-Za-z0-9 ]+');

    // Pricing is visible to every role - only managing the catalog/assignments is admin-only below.
    Route::get('subscription-packages', [SubscriptionPackageController::class, 'index']);
    Route::get('subscription-packages/{id}', [SubscriptionPackageController::class, 'show']);
    Route::get('my-subscription', [UserSubscriptionController::class, 'me']);
    Route::post('my-subscription', [UserSubscriptionController::class, 'selectMine']);
    Route::get('my-usage', [UsageController::class, 'mine']);
    Route::get('payments', [PaymentController::class, 'index']);
    Route::get('payments/{payment}/invoice', PaymentInvoiceDocumentController::class);
    Route::post('payments', [PaymentController::class, 'store'])->middleware('throttle:20,1');

    Route::group([], function (): void {
        Route::post('company-invitations/accept', [CompanyInvitationController::class, 'accept'])->middleware('throttle:20,1');
        Route::get('team-role-options', [RoleController::class, 'teamOptions']);
        Route::get('company-memberships/licences', [CompanyMembershipController::class, 'licences']);
        Route::get('company-invitations/available-users', [CompanyInvitationController::class, 'availableUsers']);
        Route::apiResources([
            'company-memberships' => CompanyMembershipController::class,
            'company-invitations' => CompanyInvitationController::class,

        ]);
    });

    // Workforce / HR suite (leave, time, shifts, payroll, hiring). Every row is company-scoped and
    // authorised inside WorkforceController; the role gate here is the cheap first filter.
    Route::middleware('role:company,manager,dispatcher,customs_officer,superadmin,master')->group(function (): void {
        Route::post('leave-requests/{id}/approve', [\App\Http\Controllers\Api\LeaveRequestController::class, 'approve'])->whereNumber('id');
        Route::post('leave-requests/{id}/reject', [\App\Http\Controllers\Api\LeaveRequestController::class, 'reject'])->whereNumber('id');
        Route::post('payroll-runs/{id}/execute', [\App\Http\Controllers\Api\PayrollRunController::class, 'execute'])->whereNumber('id');
        Route::post('hiring-workflows/{id}/advance', [\App\Http\Controllers\Api\HiringWorkflowController::class, 'advance'])->whereNumber('id');
        Route::post('hiring-workflows/{id}/approve', [\App\Http\Controllers\Api\HiringWorkflowController::class, 'approve'])->whereNumber('id');
        Route::post('hiring-workflows/{id}/reject', [\App\Http\Controllers\Api\HiringWorkflowController::class, 'reject'])->whereNumber('id');
        Route::post('offboarding-cases/{id}/advance', [\App\Http\Controllers\Api\OffboardingCaseController::class, 'advance'])->whereNumber('id');
        Route::post('offboarding-cases/{id}/complete', [\App\Http\Controllers\Api\OffboardingCaseController::class, 'complete'])->whereNumber('id');
        Route::post('offboarding-cases/{id}/cancel', [\App\Http\Controllers\Api\OffboardingCaseController::class, 'cancel'])->whereNumber('id');
        Route::apiResources([
            'leave-types' => \App\Http\Controllers\Api\LeaveTypeController::class,
            'leave-requests' => \App\Http\Controllers\Api\LeaveRequestController::class,
            'time-entries' => \App\Http\Controllers\Api\TimeEntryController::class,
            'shift-types' => \App\Http\Controllers\Api\ShiftTypeController::class,
            'shift-assignments' => \App\Http\Controllers\Api\ShiftAssignmentController::class,
            'payroll-runs' => \App\Http\Controllers\Api\PayrollRunController::class,
            'payroll-items' => \App\Http\Controllers\Api\PayrollItemController::class,
            'hiring-workflows' => \App\Http\Controllers\Api\HiringWorkflowController::class,
            'offboarding-cases' => \App\Http\Controllers\Api\OffboardingCaseController::class,
        ]);
    });

    Route::apiResource('fleet-access', FleetAccessController::class)->middleware('role:company,manager,superadmin,master');

    // The access table owns this one outright: finance and the superadmin work the ledger, a company
    // and its manager may read it, and the middleware refuses their writes rather than trusting the
    // browser to have hidden the buttons. `role:` stays in front as the cheap first gate.
    Route::middleware(['role:finance,company,manager,superadmin,master', 'feature:finance'])->group(function (): void {
        Route::apiResources([
            'invoices' => InvoiceController::class,
            'invoice-items' => InvoiceItemController::class,
        ]);
    });

    Route::patch('loads/{load}/status', [LoadController::class, 'updateStatus'])
        ->middleware('role:user,driver,company,manager,dispatcher,customs_officer,warehouse,superadmin,master');

    Route::post('loads/{load}/vehicle-return', [VehicleReturnInspectionController::class, 'store'])
        ->middleware('role:driver,company,manager,dispatcher,customs_officer,superadmin,master');

    // Every role that may post a load (see the group above) has to be able to accept an offer or a
    // reservation request on the load it posted - a company that posts freight was previously
    // blocked here by the role gate before OfferController::approve could run, so its own
    // reservations could be rejected but never accepted. Ownership is what actually authorizes this
    // action, and approve() enforces it itself: load owner, or superadmin/master.
    Route::post('offers/{offer}/approve', [OfferController::class, 'approve'])
        ->middleware('role:user,driver,company,manager,dispatcher,customs_officer,superadmin,master');
    Route::get('shipment-workspaces', [ShipmentWorkspaceController::class, 'index']);
    Route::get('shipment-workspaces/{shipmentWorkspace}', [ShipmentWorkspaceController::class, 'show']);
    Route::match(['get','post'],'shipment-workspaces/{shipmentWorkspace}/cargo-review',[ShipmentWorkspaceController::class,'cargoReview']);
    Route::patch('shipment-workspaces/{shipmentWorkspace}', [ShipmentWorkspaceController::class, 'update']);

    // Workspace checklist searches are available to every authenticated role.
    Route::get('aircraft', [AircraftController::class, 'index'])->middleware('throttle:30,1');
    Route::get('vessels', [VesselController::class, 'index'])->middleware('throttle:30,1');

    Route::middleware('role:superadmin,master')->group(function (): void {
        Route::get('aircraft/{hex}/trace', [AircraftController::class, 'trace'])->middleware('throttle:30,1');
        Route::get('aircraft/{hex}/details', [AircraftController::class, 'details'])->middleware('throttle:30,1');
        Route::get('vessels/{mmsi}/details', [VesselController::class, 'details'])->middleware('throttle:30,1');
        Route::post('companies/onboard', [CompanyController::class, 'onboard']);
        Route::post('warehouses/onboard', [WarehouseController::class, 'onboard']);
        Route::post('customers/{customer}/authorize', [CustomerController::class, 'authorizeCustomer']);
        Route::post('users/customer', [CustomerController::class, 'store']);
        Route::post('users/driver', [DriverController::class, 'store']);
        Route::post('drivers', [DriverController::class, 'store'])->name('drivers.store');
        Route::post('subscription-packages', [SubscriptionPackageController::class, 'store']);
        Route::put('subscription-packages/{id}', [SubscriptionPackageController::class, 'update']);
        Route::delete('subscription-packages/{id}', [SubscriptionPackageController::class, 'destroy']);
        Route::get('user-subscriptions', [UserSubscriptionController::class, 'index']);
        // The legal-source manifest behind Lena's citations, listed for the "Zakoni" screen.
        Route::get('legal-sources', [\App\Http\Controllers\Api\LegalSourceController::class, 'index']);
        Route::get('lena-skills', [\App\Http\Controllers\Api\LenaSkillController::class, 'index']);
        Route::get('lena-skills/file', [\App\Http\Controllers\Api\LenaSkillController::class, 'file']);
        Route::post('user-subscriptions/{user}', [UserSubscriptionController::class, 'store']);
        Route::delete('user-subscriptions/{userSubscription}', [UserSubscriptionController::class, 'destroy']);
        Route::apiResources([
            'roles' => RoleController::class,
            'users' => UserController::class,
            'companies' => CompanyController::class,
            'email-templates' => EmailTemplateController::class,
            'email-campaigns' => EmailCampaignController::class,
            'email-campaign-recipients' => EmailCampaignRecipientController::class,
        ]);
        Route::apiResource('customers', CustomerController::class)->except(['index', 'show']);
    });

    // AI Stats is viewable by superadmin too, but permanently purging a conversation stays
    // master-exclusive.
    Route::middleware('role:master,superadmin')->group(function (): void {
        Route::apiResource('ai-call-logs', AiCallLogController::class)->only(['index', 'show']);
    });
    Route::middleware('role:master')->group(function (): void {
        Route::delete('ai-call-logs/conversation/{conversation}', [AiCallLogController::class, 'purgeConversation']);
    });
});
