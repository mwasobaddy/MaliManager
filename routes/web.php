<?php

use App\Http\Controllers\Auth\SuspendedController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnterpriseInquiryController;
use App\Http\Controllers\Guest\GuestController;
use App\Http\Controllers\Guest\LandlordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\Platform\AssistantController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\PlatformController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Searcher\InspectionController as SearcherInspectionController;
use App\Http\Controllers\Searcher\LeaseController;
use App\Http\Controllers\Searcher\MoveOutNoticeController as SearcherMoveOutNoticeController;
use App\Http\Controllers\Searcher\MyMaintenanceController;
use App\Http\Controllers\Searcher\PaymentReceiptController;
use App\Http\Controllers\Searcher\ProfileController as SearcherProfileController;
use App\Http\Controllers\Searcher\RentPaymentController;
use App\Http\Controllers\Searcher\SearcherAssistantController;
use App\Http\Controllers\Searcher\TenantPaymentsController;
use App\Http\Controllers\SharedDocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

require __DIR__.'/auth.php';

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    // Legacy /admin dashboard URL retired with /platform: the content
    // lives in the central /dashboard platform tabs. Assistant routes stay.
    Route::post('admin/impersonate/{organization}/{user}', [PlatformController::class, 'impersonate'])
        ->name('admin.impersonate');
    Route::get('admin/assistant', [AssistantController::class, 'page'])
        ->middleware('can:aiUse')
        ->name('admin.assistant.page');
    Route::post('admin/assistant/ask', [AssistantController::class, 'ask'])
        ->middleware('can:aiUse')
        ->name('admin.assistant.ask');

    // Assistant conversation history.
    Route::get('admin/assistant/history', [AssistantController::class, 'history'])
        ->middleware('can:aiUse')
        ->name('admin.assistant.history');
    Route::get('admin/assistant/conversations/{id}', [AssistantController::class, 'showConversation'])
        ->middleware('can:aiUse')
        ->name('admin.assistant.conversation');
    Route::delete('admin/assistant/conversations/{id}', [AssistantController::class, 'destroyConversation'])
        ->middleware('can:aiUse')
        ->name('admin.assistant.conversation.destroy');
});

// Platform-wide audit, user management and organization management all live in
// routes/platform.php. They used to be declared here as well, and since this
// file requires that one, every route was registered twice — with the older
// copy here silently losing by load order. `require __DIR__.'/platform.php';`
// further down covers all three modules.

// Central plan management module, gated by central plan.* permissions.
Route::middleware(['auth', 'verified', 'can:managePlans'])->group(function () {
    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store')->middleware('can:createPlans');
    Route::patch('plans/{plan}', [PlanController::class, 'update'])->name('plans.update')->middleware('can:editPlans');
    Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy')->middleware('can:deletePlans');
});

// Revocable public document links a landlord can send over WhatsApp. The
// token is the authorization; these routes never read tenancy context.
Route::get('share/{token}', [SharedDocumentController::class, 'show'])
    ->name('shared.documents.show');
Route::get('share/{token}/pdf', [SharedDocumentController::class, 'pdf'])
    ->name('shared.documents.pdf');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard')
        ->middleware('onboarded');

    Route::post('property-picker/acknowledge', [DashboardController::class, 'acknowledge'])
        ->name('property-picker.acknowledge');

    Route::get('setup/first-asset', [OnboardingController::class, 'firstAsset'])
        ->name('onboarding.first-asset')
        ->middleware('onboarded');

    Route::get('setup/plan', [OnboardingController::class, 'plan'])
        ->name('onboarding.plan')
        ->middleware('onboarded');
    Route::post('setup/plan', [OnboardingController::class, 'storePlan'])
        ->name('onboarding.plan.store')
        ->middleware('onboarded');

    // Enterprise is a concierge tier: no checkout, just a callback
    // request that ops triages with enterprise:inquiries.
    Route::post('setup/enterprise-inquiry', [EnterpriseInquiryController::class, 'store'])
        ->name('onboarding.enterprise-inquiry.store')
        ->middleware('onboarded');

    // Searchers (and any user with a linked person) can review their own
    // rental history across every organization.
    Route::get('searcher/rentals', [LeaseController::class, 'index'])
        ->name('searcher.rentals');

    Route::get('searcher/inspections', [SearcherInspectionController::class, 'index'])
        ->name('searcher.inspections.index');
    Route::post('searcher/inspections/{inspection}/acknowledge', [SearcherInspectionController::class, 'acknowledge'])
        ->whereNumber('inspection')
        ->name('searcher.inspections.acknowledge');

    // Guest home: public unit browsing, saved searches and own leases. The
    // central-domain landing for anyone without a property context.
    Route::get('home', [GuestController::class, 'home'])
        ->name('guest.home');
    Route::get('listings/{unit}', [GuestController::class, 'show'])
        ->whereNumber('unit')
        ->name('guest.listings.show');
    Route::post('saved-searches', [GuestController::class, 'storeSearch'])
        ->name('guest.saved-searches.store');
    Route::delete('saved-searches/{search}', [GuestController::class, 'destroySearch'])
        ->name('guest.saved-searches.destroy');

    // Landlord upgrade: the relocated half of the old signup branch.
    Route::get('become-landlord', [LandlordController::class, 'show'])
        ->name('guest.become-landlord.show');
    Route::post('become-landlord', [LandlordController::class, 'store'])
        ->name('guest.become-landlord');

    // Occupant-side move-out notices: active-lease holders file 30-day
    // notice here; withdrawing is their own DELETE below.
    Route::post('searcher/move-out-notices', [SearcherMoveOutNoticeController::class, 'store'])
        ->name('searcher.move-out-notices.store');
    Route::delete('searcher/move-out-notices/{notice}', [SearcherMoveOutNoticeController::class, 'destroy'])
        ->whereNumber('notice')
        ->name('searcher.move-out-notices.destroy');

    Route::post('searcher/leases/{lease}/stk', [RentPaymentController::class, 'store'])
        ->whereNumber('lease')
        ->name('searcher.rent-stk.store');

    Route::get('searcher/receipts/{payment}', [PaymentReceiptController::class, 'show'])
        ->whereNumber('payment')
        ->name('searcher.receipts.show');

    Route::get('searcher/payments', [TenantPaymentsController::class, 'index'])
        ->name('searcher.payments.index');

    Route::get('searcher/profile', [SearcherProfileController::class, 'edit'])
        ->name('searcher.profile.edit');
    Route::patch('searcher/profile', [SearcherProfileController::class, 'update'])
        ->name('searcher.profile.update');

    // Occupant-side maintenance requests (active-lease holders only; the
    // service enforces the lease requirement).
    Route::get('searcher/maintenance', [MyMaintenanceController::class, 'index'])
        ->name('searcher.maintenance.index');
    Route::post('searcher/maintenance', [MyMaintenanceController::class, 'store'])
        ->name('searcher.maintenance.store');

    // Occupant AI assistant (own-data scoped).
    Route::get('searcher/assistant', [SearcherAssistantController::class, 'page'])
        ->middleware('can:aiUse')
        ->name('searcher.assistant.page');
    Route::post('searcher/assistant/ask', [SearcherAssistantController::class, 'ask'])
        ->middleware('can:aiUse')
        ->name('searcher.assistant.ask');

    // Assistant conversation history.
    Route::get('searcher/assistant/history', [SearcherAssistantController::class, 'history'])
        ->middleware('can:aiUse')
        ->name('searcher.assistant.history');
    Route::get('searcher/assistant/conversations/{id}', [SearcherAssistantController::class, 'showConversation'])
        ->middleware('can:aiUse')
        ->name('searcher.assistant.conversation');
    Route::delete('searcher/assistant/conversations/{id}', [SearcherAssistantController::class, 'destroyConversation'])
        ->middleware('can:aiUse')
        ->name('searcher.assistant.conversation.destroy');
});

// Global command-palette search. Tenant-aware on tenant domains (resolved
// from the hostname inside the service), cross-organization for platform
// admins on the central domain.
Route::middleware(['auth'])->group(function () {
    Route::get('search', [SearchController::class, 'index'])->name('search');
});

Route::get('suspended', [SuspendedController::class, 'show'])->name('suspended');

require __DIR__.'/platform.php';
require __DIR__.'/settings.php';
