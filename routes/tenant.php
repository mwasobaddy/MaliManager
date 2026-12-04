<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AgreementTemplateController;
use App\Http\Controllers\Tenant\AiSettingsController;
use App\Http\Controllers\Tenant\AssistantController;
use App\Http\Controllers\Tenant\AuditController;
use App\Http\Controllers\Tenant\BillingController;
use App\Http\Controllers\Tenant\BranchController;
use App\Http\Controllers\Tenant\C2bController;
use App\Http\Controllers\Tenant\CashHandoverController;
use App\Http\Controllers\Tenant\DepositRefundController;
use App\Http\Controllers\Tenant\DocumentShareController;
use App\Http\Controllers\Tenant\DraftingController;
use App\Http\Controllers\Tenant\EditorImageController;
use App\Http\Controllers\Tenant\ExpenseController;
use App\Http\Controllers\Tenant\ImpersonationController;
use App\Http\Controllers\Tenant\InspectionController;
use App\Http\Controllers\Tenant\LandParcelController;
use App\Http\Controllers\Tenant\LandParcelSectionController;
use App\Http\Controllers\Tenant\LeaseAdditionalChargeController;
use App\Http\Controllers\Tenant\LeaseController;
use App\Http\Controllers\Tenant\MaintenanceController;
use App\Http\Controllers\Tenant\MaintenanceNoteController;
use App\Http\Controllers\Tenant\MeterReadingController;
use App\Http\Controllers\Tenant\MeterServiceController;
use App\Http\Controllers\Tenant\MoveOutNoticeController;
use App\Http\Controllers\Tenant\MpesaCallbackController;
use App\Http\Controllers\Tenant\NotificationController;
use App\Http\Controllers\Tenant\OccupantController;
use App\Http\Controllers\Tenant\OrganizationDashboardController;
use App\Http\Controllers\Tenant\OrganizationSecurityController;
use App\Http\Controllers\Tenant\OwnerStatementController;
use App\Http\Controllers\Tenant\PaymentController;
use App\Http\Controllers\Tenant\PaymentPlanController;
use App\Http\Controllers\Tenant\PropertyController;
use App\Http\Controllers\Tenant\RentStkCallbackController;
use App\Http\Controllers\Tenant\ReportController;
use App\Http\Controllers\Tenant\SetupController;
use App\Http\Controllers\Tenant\SimpleChargeController;
use App\Http\Controllers\Tenant\SimplePaymentSetupController;
use App\Http\Controllers\Tenant\SimpleSettingsController;
use App\Http\Controllers\Tenant\SimpleTenantController;
use App\Http\Controllers\Tenant\StaffController;
use App\Http\Controllers\Tenant\SubRoleController;
use App\Http\Controllers\Tenant\TenantStatementController;
use App\Http\Controllers\Tenant\TrashController;
use App\Http\Controllers\Tenant\UnitController;
use App\Http\Controllers\Tenant\UtilityChargeController;
use App\Http\Controllers\Tenant\UtilityReadingController;
use App\Support\TenancyContext;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Real tenant routes (organization dashboard, tenant portal) are wired up
| in Phase 2 (Auth & Onboarding). Until then this file stays intentionally
| minimal so it never shadows central routes in the route collection.
|
*/

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    // Real tenant routes (organization dashboard, tenant portal) are wired up
    // in Phase 2 (Auth & Onboarding). The status route below exists to verify
    // that domain-based tenant identification and scoping work end to end.

    Route::get('/tenant/status', function () {
        return response()->json([
            'initialized' => TenancyContext::initialized(),
            'tenant_id' => TenancyContext::tenantId(),
            'organization' => TenancyContext::organization()?->only('id', 'name', 'slug'),
            'domain' => TenancyContext::domain()?->domain,
        ]);
    })->name('tenant.status');

    Route::get('/impersonate/{token}', [ImpersonationController::class, 'login'])
        ->name('tenant.impersonate');

    // Funnel steps 3 and 4 live outside the first-property gate: inviting the
    // team and reviewing the setup happen before or right after the first
    // asset exists. They are owner-only; SetupController redirects staff.
    Route::middleware(['auth', 'organization.active'])->group(function () {
        Route::get('/setup/team', [SetupController::class, 'team'])
            ->name('tenant.setup.team');
        Route::post('/setup/team', [SetupController::class, 'storeTeam'])
            ->name('tenant.setup.team.store');
        Route::get('/setup/review', [SetupController::class, 'review'])
            ->name('tenant.setup.review');

        // Workspace settings: language is per user, the rest are links to
        // the existing owner pages. Reachable without a property so it can
        // always be changed from the Simple menu.
        Route::get('/settings/workspace', [SimpleSettingsController::class, 'edit'])
            ->name('tenant.settings.edit');
        Route::put('/settings/workspace/locale', [SimpleSettingsController::class, 'updateLocale'])
            ->name('tenant.settings.locale');

        Route::get('/payments/setup', [SimplePaymentSetupController::class, 'show'])
            ->name('tenant.payments.setup');
        Route::put('/payments/setup', [SimplePaymentSetupController::class, 'update'])
            ->name('tenant.payments.setup.update');
        Route::put('/payments/setup/mpesa', [SimplePaymentSetupController::class, 'updateMpesa'])
            ->name('tenant.payments.setup.mpesa');
        Route::post('/payments/setup/mpesa/register', [SimplePaymentSetupController::class, 'registerC2b'])
            ->name('tenant.payments.setup.mpesa.register');

        // Self-serve billing for the organization's plan. Owner-only;
        // BillingController redirects staff. Kept outside has-property so
        // a lapsed organization can always reach the page that unblocks
        // it. The M-Pesa callback carries no session, so it sits outside
        // auth (and is CSRF-exempt in bootstrap/app.php).
        Route::get('/billing', [BillingController::class, 'show'])
            ->name('tenant.billing.show');
        Route::put('/billing/payment-details', [BillingController::class, 'updatePaymentDetails'])
            ->name('tenant.billing.payment-details');
        Route::post('/billing/mpesa', [BillingController::class, 'initiateMpesa'])
            ->name('tenant.billing.mpesa');
        Route::post('/billing/card', [BillingController::class, 'initiateCard'])
            ->name('tenant.billing.card');
        Route::get('/billing/card/callback', [BillingController::class, 'verifyCard'])
            ->name('tenant.billing.card.callback');
        Route::post('/billing/mpesa/callback', [MpesaCallbackController::class, 'store'])
            ->withoutMiddleware(['auth', 'organization.active'])
            ->middleware('throttle:60,1')
            ->name('tenant.billing.mpesa.callback');
    });

    Route::middleware(['auth', 'organization.active', 'has-property'])->group(function () {
        Route::get('/overview', [OrganizationDashboardController::class, 'index'])
            ->name('tenant.overview');

        // Simple workspace: the tenant book across every house the actor
        // can see. Pro keeps the property-scoped occupants pages.
        Route::get('/tenants', [SimpleTenantController::class, 'index'])
            ->name('tenant.tenants.index');

        Route::middleware('sub-permission:lease.manage')->group(function () {
            Route::get('/charges', [SimpleChargeController::class, 'index'])
                ->name('tenant.charges.index');
            Route::post('/charges', [SimpleChargeController::class, 'store'])
                ->name('tenant.charges.store');
            Route::put('/charges/{leaseAdditionalCharge}', [SimpleChargeController::class, 'update'])
                ->whereNumber('leaseAdditionalCharge')
                ->name('tenant.charges.update');
            Route::delete('/charges/{leaseAdditionalCharge}', [SimpleChargeController::class, 'destroy'])
                ->whereNumber('leaseAdditionalCharge')
                ->name('tenant.charges.destroy');
        });

        Route::middleware('sub-permission:lease.manage')->group(function () {
            Route::get('/meter-readings', [MeterReadingController::class, 'index'])
                ->name('tenant.meter-readings.index');
            Route::get('/meter-readings/template', [MeterReadingController::class, 'template'])
                ->name('tenant.meter-readings.template');
            Route::post('/meter-readings/import', [MeterReadingController::class, 'import'])
                ->name('tenant.meter-readings.import');
            Route::get('/meter-readings/export', [MeterReadingController::class, 'export'])
                ->name('tenant.meter-readings.export');
            Route::post('/meter-readings', [MeterReadingController::class, 'store'])
                ->name('tenant.meter-readings.store');
            Route::put('/meter-readings/{reading}', [MeterReadingController::class, 'update'])
                ->whereNumber('reading')
                ->name('tenant.meter-readings.update');
            Route::delete('/meter-readings/{reading}', [MeterReadingController::class, 'destroy'])
                ->whereNumber('reading')
                ->name('tenant.meter-readings.destroy');
        });

        Route::put('/meter-services', [MeterServiceController::class, 'update'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.meter-services.update');
        Route::put('/meter-services/overrides', [MeterServiceController::class, 'updateOverrides'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.meter-services.overrides.update');

        // Owner-created instalment plan for a lease's outstanding balance.
        Route::post('/payment-plans', [PaymentPlanController::class, 'store'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.payment-plans.store');

        // Notification centre: every user reads their own deliveries.
        // No module key — the rows are already scoped to the recipient.
        Route::get('/notifications', [NotificationController::class, 'index'])
            ->name('tenant.notifications.index');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
            ->whereNumber('notification')
            ->name('tenant.notifications.read');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
            ->name('tenant.notifications.read-all');

        // Organization-wide, because a refund is a decision about money held,
        // not a property-level listing.
        Route::middleware('sub-permission:lease.manage')->group(function () {
            Route::get('/deposit-refunds', [DepositRefundController::class, 'index'])
                ->name('tenant.deposit-refunds.index');
            Route::post('/deposit-refunds', [DepositRefundController::class, 'store'])
                ->name('tenant.deposit-refunds.store');

            // Inspecting a refund: photo-backed damage line items and the
            // submit that sends them for review. Still the inspector's job,
            // so it stays on the request-side permission.
            Route::post('/deposit-refunds/{refund}/deductions', [DepositRefundController::class, 'storeDeduction'])
                ->whereNumber('refund')
                ->name('tenant.deposit-refunds.deductions.store');
            Route::delete('/deposit-refunds/{refund}/deductions/{deduction}', [DepositRefundController::class, 'destroyDeduction'])
                ->whereNumber(['refund', 'deduction'])
                ->name('tenant.deposit-refunds.deductions.destroy');
            Route::post('/deposit-refunds/{refund}/submit', [DepositRefundController::class, 'submit'])
                ->whereNumber('refund')
                ->name('tenant.deposit-refunds.submit');
        });

        Route::patch('/deposit-refunds/{refund}', [DepositRefundController::class, 'update'])
            ->middleware('sub-permission:deposit.manage,deposit.approve')
            ->whereNumber('refund')
            ->name('tenant.deposit-refunds.update');
        Route::post('/deposit-refunds/{refund}/pay', [DepositRefundController::class, 'pay'])
            ->middleware('sub-permission:deposit.manage')
            ->whereNumber('refund')
            ->name('tenant.deposit-refunds.pay');
        Route::post('/deposit-refunds/{refund}/approve-and-pay', [DepositRefundController::class, 'approveAndPay'])
            ->middleware('sub-permission:deposit.manage')
            ->whereNumber('refund')
            ->name('tenant.deposit-refunds.approve-and-pay');
        Route::post('/deposit-refunds/{refund}/inspection-summary', [DepositRefundController::class, 'inspectionSummary'])
            ->middleware('sub-permission:lease.manage')
            ->whereNumber('refund')
            ->name('tenant.deposit-refunds.inspection-summary');
        Route::put('/deposit-refunds/settings', [DepositRefundController::class, 'updateSettings'])
            ->middleware('sub-permission:deposit.manage')
            ->name('tenant.deposit-refunds.settings.update');
        Route::post('/deposit-refunds/{refund}/review', [DepositRefundController::class, 'review'])
            ->middleware('sub-permission:deposit.review')
            ->whereNumber('refund')
            ->name('tenant.deposit-refunds.review');
        Route::get('/properties', [PropertyController::class, 'index'])
            ->middleware('sub-permission:property.manage')
            ->name('tenant.properties.index');
        Route::get('/properties/create', [PropertyController::class, 'create'])
            ->middleware('sub-permission:property.create')
            ->name('tenant.properties.create');
        Route::post('/properties', [PropertyController::class, 'store'])
            ->middleware('sub-permission:property.create')
            ->name('tenant.properties.store');
        Route::get('/{property:slug}/dashboard', [PropertyController::class, 'dashboard'])
            ->name('tenant.properties.dashboard');
        Route::post('/{property:slug}/units', [UnitController::class, 'store'])
            ->name('tenant.properties.units.store');
        Route::post('/{property:slug}/units/bulk', [UnitController::class, 'bulkStore'])
            ->middleware('sub-permission:unit.create')
            ->name('tenant.units.bulk-store');

        // Units are browsable across the whole organization, not only from
        // inside a property — photos are stored per unit and until now there
        // was nowhere to actually see them. Kept inside `has-property`, because
        // a unit only exists under a property.
        Route::middleware('sub-permission:unit.manage')->group(function () {
            Route::get('/units', [UnitController::class, 'index'])
                ->name('tenant.units.index');
            // Before the show route: otherwise `export` binds as {unit}.
            Route::get('/units/export', [UnitController::class, 'export'])
                ->name('tenant.units.export');
            Route::post('/units/import', [UnitController::class, 'import'])
                ->middleware(['sub-permission:unit.create', 'sub-permission:unit.edit'])
                ->name('tenant.units.import');
            // The record is a sheet on the index, not a page of its own. This
            // URL is kept for links and bookmarks; the controller validates
            // the id and redirects to the query form the page already reads.
            //
            // `whereNumber` is load-bearing: without it an unconstrained
            // `{unit}` would swallow future string segments under /units.
            Route::get('/units/{unit}', [UnitController::class, 'show'])
                ->whereNumber('unit')
                ->name('tenant.units.show');

            // Utility meters on a unit. Reads are org-wide because a
            // caretaker walks a route across properties, not one unit at a time.
            Route::get('/utilities', [UtilityReadingController::class, 'index'])
                ->name('tenant.utilities.index');
            // Before the /{reading} routes: there are none today, but a
            // bare segment would swallow `export` if one is ever added.
            Route::get('/utilities/export', [UtilityReadingController::class, 'export'])
                ->name('tenant.utilities.export');
            Route::post('/utilities', [UtilityReadingController::class, 'store'])
                ->name('tenant.utilities.store');
            // One row per walked meter: the grid posts only filled rows, one
            // shared date. Same gate as single readings, so a caretaker with
            // unit.manage records the route while rates stay landlord-set.
            Route::post('/utilities/bulk-readings', [UtilityReadingController::class, 'bulkStore'])
                ->name('tenant.utilities.bulk-store');

            Route::middleware('sub-permission:utility.manage')->group(function () {
                // Landlord-configured charges: metered rates, fixed per-unit
                // fees and shared bills, assigned to the units that pay them.
                Route::post('/utilities/charges', [UtilityChargeController::class, 'store'])
                    ->name('tenant.utilities.charges.store');
                Route::put('/utilities/charges/{charge}', [UtilityChargeController::class, 'update'])
                    ->whereNumber('charge')
                    ->name('tenant.utilities.charges.update');
                Route::delete('/utilities/charges/{charge}', [UtilityChargeController::class, 'destroy'])
                    ->whereNumber('charge')
                    ->name('tenant.utilities.charges.destroy');
                // Per-property meters toggle: the advanced metered engine
                // shows only where the landlord said meters exist.
                Route::put('/utilities/metering', [UtilityReadingController::class, 'updateMetering'])
                    ->name('tenant.utilities.metering.update');
            });
        });

        Route::put('/units/{unit}', [UnitController::class, 'update'])
            ->middleware('sub-permission:unit.edit')
            ->name('tenant.units.update');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])
            ->middleware('sub-permission:unit.delete')
            ->name('tenant.units.destroy');

        Route::middleware('sub-permission:occupant.manage')->group(function () {
            Route::get('/{property:slug}/occupants', [OccupantController::class, 'index'])
                ->name('tenant.occupants.index');

            // The record is a sheet on the index, not a page of its own. This URL
            // is kept for links and bookmarks; the controller validates the id
            // and redirects to the query form the page already reads, the same
            // shape the platform modules use.
            //
            // `whereNumber` is load-bearing: `/occupants/create` is registered
            // in a later group, so an unconstrained `{occupant}` would match it
            // first and 404 the create form.
            Route::get('/{property:slug}/occupants/{occupant}', [OccupantController::class, 'show'])
                ->whereNumber('occupant')
                ->name('tenant.occupants.show');
        });

        Route::middleware('sub-permission:occupant.create')->group(function () {
            Route::get('/{property:slug}/occupants/create', [OccupantController::class, 'create'])
                ->name('tenant.occupants.create');
            Route::post('/{property:slug}/occupants', [OccupantController::class, 'store'])
                ->name('tenant.occupants.store');
            // Property-scoped like the form: units resolve within this
            // property, so the file never has to name one.
            Route::post('/{property:slug}/occupants/import', [OccupantController::class, 'import'])
                ->name('tenant.occupants.import');
        });

        Route::middleware('sub-permission:inspection.manage')->group(function () {
            Route::get('/{property:slug}/inspections', [InspectionController::class, 'index'])
                ->name('tenant.inspections.index');
            Route::get('/{property:slug}/inspections/create', [InspectionController::class, 'create'])
                ->name('tenant.inspections.create');
            Route::post('/{property:slug}/inspections', [InspectionController::class, 'store'])
                ->name('tenant.inspections.store');
            Route::get('/{property:slug}/inspections/{inspection}', [InspectionController::class, 'show'])
                ->name('tenant.inspections.show');
            Route::post('/{property:slug}/inspections/{inspection}/report', [InspectionController::class, 'generateReport'])
                ->name('tenant.inspections.report');
            Route::get('/{property:slug}/inspections/{inspection}/report.pdf', [InspectionController::class, 'reportPdf'])
                ->name('tenant.inspections.report-pdf');
            Route::post('/{property:slug}/inspections/{inspection}/send', [InspectionController::class, 'sendReport'])
                ->name('tenant.inspections.send');
            Route::post('/{property:slug}/inspections/{inspection}/deliveries/{delivery}/retry', [InspectionController::class, 'retryReportDelivery'])
                ->whereNumber('delivery')
                ->name('tenant.inspections.deliveries.retry');
            Route::post('/{property:slug}/inspections/{inspection}/acknowledge', [InspectionController::class, 'acknowledge'])
                ->name('tenant.inspections.acknowledge');
            Route::post('/{property:slug}/inspections/{inspection}/runs/{run}/resend', [InspectionController::class, 'resendInspectionRun'])
                ->where('run', '[A-Za-z0-9]+')
                ->name('tenant.inspections.runs.resend');
            Route::put('/{property:slug}/inspections/{inspection}/photos', [InspectionController::class, 'updatePhotos'])
                ->name('tenant.inspections.photos.update');
            Route::delete('/{property:slug}/inspections/{inspection}', [InspectionController::class, 'destroy'])
                ->name('tenant.inspections.destroy');
        });

        Route::middleware('sub-permission:lease.manage')->group(function () {
            Route::get('/{property:slug}/leases', [LeaseController::class, 'index'])
                ->name('tenant.leases.index');
            // Before the /{lease} routes: an unconstrained {lease} would
            // otherwise swallow `export` as a lease id.
            Route::get('/{property:slug}/leases/export', [LeaseController::class, 'export'])
                ->name('tenant.leases.export');
            Route::get('/{property:slug}/leases/{lease}/schedule.pdf', [LeaseController::class, 'schedulePdf'])
                ->whereNumber('lease')
                ->name('tenant.leases.schedule-pdf');
            // Registered before /{lease}/remind: an unconstrained {lease}
            // would otherwise swallow remind-bulk as a lease id.
            Route::post('/{property:slug}/leases/remind-bulk', [LeaseController::class, 'remindBulk'])
                ->name('tenant.leases.remind-bulk');
            // Fixed segment before any /{lease} routes: an unconstrained
            // {lease} would otherwise swallow bulk-additional-charges.
            Route::post('/{property:slug}/leases/bulk-additional-charges', [LeaseController::class, 'bulkStoreAdditionalCharges'])
                ->name('tenant.leases.additional-charges.bulk-store');
            // One bill across the occupied leases: fixed segment for the
            // same reason — {lease} must never swallow utility-bill.
            Route::post('/{property:slug}/leases/utility-bill', [LeaseController::class, 'storeUtilityBill'])
                ->name('tenant.leases.utility-bill.store');
            Route::post('/{property:slug}/leases/{lease}/remind', [LeaseController::class, 'remind'])
                ->name('tenant.leases.remind');
            // A dated rent change: history keeps every rate, so earlier
            // periods stay priced at their own rent.
            Route::post('/{property:slug}/leases/{lease}/amend-rent', [LeaseController::class, 'amendRent'])
                ->name('tenant.leases.amend-rent');
            // Free-form extras on one lease: parking, pets and other
            // tenant-specific fees the property template cannot express.
            Route::post('/{property:slug}/leases/{lease}/additional-charges', [LeaseAdditionalChargeController::class, 'store'])
                ->name('tenant.leases.additional-charges.store');
            Route::put('/{property:slug}/leases/{lease}/additional-charges/{extra}', [LeaseAdditionalChargeController::class, 'update'])
                ->whereNumber('extra')
                ->name('tenant.leases.additional-charges.update');
            Route::delete('/{property:slug}/leases/{lease}/additional-charges/{extra}', [LeaseAdditionalChargeController::class, 'destroy'])
                ->whereNumber('extra')
                ->name('tenant.leases.additional-charges.destroy');

            // Landlord-side acknowledgement of tenant move-out notices.
            // Org-level like refunds: the notice already carries its lease.
            Route::post('/move-out-notices/{notice}/acknowledge', [MoveOutNoticeController::class, 'acknowledge'])
                ->whereNumber('notice')
                ->name('tenant.move-out-notices.acknowledge');
        });

        Route::middleware('sub-permission:lease.delete')->group(function () {
            Route::post('/{property:slug}/leases/{lease}/end', [LeaseController::class, 'end'])
                ->name('tenant.leases.end');
        });

        Route::get('/{property:slug}/leases/{lease}/renewal-suggestion', [LeaseController::class, 'renewalSuggestion'])
            ->middleware('sub-permission:lease.edit')
            ->name('tenant.leases.renewal-suggestion');

        Route::middleware('sub-permission:lease.manage_templates,audit.view')->group(function () {
            // Organization reports (CSV + print-to-PDF). Auditors read
            // every dataset; the controller still owns the write-free
            // guarantee, and board-pack settings stay owner-or-manager.
            Route::get('/reports', [ReportController::class, 'index'])
                ->name('tenant.reports.index');
            Route::get('/reports/data', [ReportController::class, 'data'])
                ->name('tenant.reports.data');
            Route::get('/reports/csv', [ReportController::class, 'csv'])
                ->name('tenant.reports.csv');
            Route::get('/reports/print', [ReportController::class, 'print'])
                ->name('tenant.reports.print');
            Route::put('/reports/settings', [ReportController::class, 'updateSettings'])
                ->name('tenant.reports.settings.update');
        });

        Route::middleware('sub-permission:lease.manage_templates')->group(function () {
            // Ask-your-data assistant.
            Route::get('/assistant', [AssistantController::class, 'page'])
                ->middleware('sub-permission:ai.use')
                ->name('tenant.assistant.page');
            Route::post('/assistant/ask', [AssistantController::class, 'ask'])
                ->middleware('sub-permission:ai.use')
                ->name('tenant.assistant.ask');

            // Assistant conversation history.
            Route::get('/assistant/history', [AssistantController::class, 'history'])
                ->middleware('sub-permission:ai.use')
                ->name('tenant.assistant.history');
            Route::get('/assistant/conversations/{id}', [AssistantController::class, 'showConversation'])
                ->middleware('sub-permission:ai.use')
                ->name('tenant.assistant.conversation');
            Route::delete('/assistant/conversations/{id}', [AssistantController::class, 'destroyConversation'])
                ->middleware('sub-permission:ai.use')
                ->name('tenant.assistant.conversation.destroy');

            // Content drafting studio.
            Route::get('/drafting', [DraftingController::class, 'page'])
                ->name('tenant.drafting.page');
            Route::post('/drafting/generate', [DraftingController::class, 'generate'])
                ->name('tenant.drafting.generate');

            // Organization AI settings (owner-only).
            Route::get('/ai-settings', [AiSettingsController::class, 'edit'])
                ->name('tenant.ai-settings.edit');
            Route::put('/ai-settings', [AiSettingsController::class, 'update'])
                ->name('tenant.ai-settings.update');
            Route::delete('/ai-settings/key', [AiSettingsController::class, 'destroyKey'])
                ->name('tenant.ai-settings.destroy');
        });

        // Organization-level expense records (target properties or land parcels).
        Route::get('/expenses', [ExpenseController::class, 'index'])
            ->middleware('sub-permission:expense.manage')
            ->name('tenant.expenses.index');
        // Recording is the narrow grant (expense.record, caretaker-held);
        // everything else stays behind expense.manage.
        Route::get('/expenses/create', [ExpenseController::class, 'create'])
            ->middleware('sub-permission:expense.manage,expense.record')
            ->name('tenant.expenses.create');
        Route::post('/expenses', [ExpenseController::class, 'store'])
            ->middleware('sub-permission:expense.manage,expense.record')
            ->name('tenant.expenses.store');
        Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])
            ->middleware('sub-permission:expense.manage')
            ->whereNumber('expense')
            ->name('tenant.expenses.edit');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])
            ->middleware('sub-permission:expense.manage')
            ->whereNumber('expense')
            ->name('tenant.expenses.update');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])
            ->middleware('sub-permission:expense.manage')
            ->whereNumber('expense')
            ->name('tenant.expenses.destroy');
        // Release and pay live on the record id: fixed segments, so an
        // unconstrained {expense} can never swallow them — but they read
        // clearer registered before the bare {expense} routes anyway.
        Route::post('/expenses/{expense}/approve', [ExpenseController::class, 'approve'])
            ->middleware('sub-permission:expense.approve')
            ->whereNumber('expense')
            ->name('tenant.expenses.approve');
        Route::post('/expenses/{expense}/pay', [ExpenseController::class, 'pay'])
            ->middleware('sub-permission:expense.manage')
            ->whereNumber('expense')
            ->name('tenant.expenses.pay');
        Route::put('/expenses/settings', [ExpenseController::class, 'updateSettings'])
            ->middleware('sub-permission:expense.manage')
            ->name('tenant.expenses.settings.update');
        Route::put('/expenses/budgets', [ExpenseController::class, 'updateBudgets'])
            ->middleware('sub-permission:expense.manage')
            ->name('tenant.expenses.budgets.update');
        // Monthly cost templates. Fixed segments, registered before the
        // bare {expense} routes so the literal never binds as an id.
        Route::post('/expenses/recurring', [ExpenseController::class, 'storeRecurring'])
            ->middleware('sub-permission:expense.manage')
            ->name('tenant.expenses.recurring.store');
        Route::put('/expenses/recurring/{template}', [ExpenseController::class, 'updateRecurring'])
            ->middleware('sub-permission:expense.manage')
            ->whereNumber('template')
            ->name('tenant.expenses.recurring.update');
        Route::delete('/expenses/recurring/{template}', [ExpenseController::class, 'destroyRecurring'])
            ->middleware('sub-permission:expense.manage')
            ->whereNumber('template')
            ->name('tenant.expenses.recurring.destroy');

        // Maintenance request workflow (staff side).
        Route::get('/maintenance', [MaintenanceController::class, 'index'])
            ->middleware('sub-permission:maintenance.manage')
            ->name('tenant.maintenance.index');
        // Quick-log from the field: photo plus unit, everything else
        // defaulted. Literal segment, registered before any {record}
        // route so it can never bind as a record id.
        Route::post('/maintenance', [MaintenanceController::class, 'store'])
            ->middleware('sub-permission:maintenance.create')
            ->name('tenant.maintenance.store');
        Route::put('/maintenance/{record}', [MaintenanceController::class, 'update'])
            ->middleware('sub-permission:maintenance.edit')
            ->whereNumber('record')
            ->name('tenant.maintenance.update');
        Route::delete('/maintenance/{record}', [MaintenanceController::class, 'destroy'])
            ->middleware('sub-permission:maintenance.delete')
            ->whereNumber('record')
            ->name('tenant.maintenance.destroy');
        Route::post('/maintenance/{record}/acknowledge', [MaintenanceController::class, 'acknowledge'])
            ->middleware('sub-permission:maintenance.edit')
            ->whereNumber('record')
            ->name('tenant.maintenance.acknowledge');

        // Notes hang off one request. Reading them is part of working the
        // request; writing one is an edit.
        Route::get('/maintenance/{record}/notes', [MaintenanceNoteController::class, 'index'])
            ->middleware('sub-permission:maintenance.manage')
            ->name('tenant.maintenance.notes.index');
        Route::post('/maintenance/{record}/notes', [MaintenanceNoteController::class, 'store'])
            ->middleware('sub-permission:maintenance.edit')
            ->name('tenant.maintenance.notes.store');

        Route::middleware('sub-permission:lease.manage_templates')->group(function () {
            // Organization-wide templates.
            Route::get('/agreement-templates', [AgreementTemplateController::class, 'orgIndex'])
                ->name('tenant.agreement-templates.org-index');
            Route::get('/agreement-templates/create', [AgreementTemplateController::class, 'create'])
                ->name('tenant.agreement-templates.create');
            Route::post('/agreement-templates', [AgreementTemplateController::class, 'store'])
                ->name('tenant.agreement-templates.store');
            Route::get('/agreement-templates/{template}/edit', [AgreementTemplateController::class, 'edit'])
                ->name('tenant.agreement-templates.edit');
            Route::put('/agreement-templates/{template}', [AgreementTemplateController::class, 'update'])
                ->name('tenant.agreement-templates.update');
            Route::delete('/agreement-templates/{template}', [AgreementTemplateController::class, 'destroy'])
                ->name('tenant.agreement-templates.destroy');

            // Property-scoped templates.
            Route::get('/{property:slug}/agreement-templates/manage', [AgreementTemplateController::class, 'propertyIndex'])
                ->name('tenant.agreement-templates.property-index');
            Route::get('/{property:slug}/agreement-templates/manage/create', [AgreementTemplateController::class, 'createForProperty'])
                ->name('tenant.agreement-templates.property-create');
            Route::post('/{property:slug}/agreement-templates/manage', [AgreementTemplateController::class, 'storeForProperty'])
                ->name('tenant.agreement-templates.property-store');
            Route::get('/{property:slug}/agreement-templates/manage/{template}/edit', [AgreementTemplateController::class, 'editForProperty'])
                ->name('tenant.agreement-templates.property-edit');
            Route::put('/{property:slug}/agreement-templates/manage/{template}', [AgreementTemplateController::class, 'updateForProperty'])
                ->name('tenant.agreement-templates.property-update');
            Route::delete('/{property:slug}/agreement-templates/manage/{template}', [AgreementTemplateController::class, 'destroyForProperty'])
                ->name('tenant.agreement-templates.property-destroy');

            // Grouped picker data for the occupant form.
            Route::get('/{property:slug}/agreement-templates/picker', [AgreementTemplateController::class, 'picker'])
                ->withoutMiddleware('sub-permission:lease.manage_templates')
                ->middleware('sub-permission:occupant.edit')
                ->name('tenant.agreement-templates.picker.index');
        });

        Route::middleware('sub-permission:occupant.edit')->group(function () {
            Route::get('/{property:slug}/occupants/{occupant}/edit', [OccupantController::class, 'edit'])
                ->name('tenant.occupants.edit');
            Route::get('/{property:slug}/occupants/{occupant}/agreement', [OccupantController::class, 'agreement'])
                ->name('tenant.occupants.agreement');
            Route::put('/{property:slug}/occupants/{occupant}', [OccupantController::class, 'update'])
                ->name('tenant.occupants.update');

            Route::post('/{property:slug}/occupants/{occupant}/move-out', [OccupantController::class, 'moveOut'])
                ->name('tenant.occupants.move-out');
            Route::post('/{property:slug}/occupants/{occupant}/move-in', [OccupantController::class, 'moveIn'])
                ->name('tenant.occupants.move-in');
        });

        Route::middleware('sub-permission:occupant.delete')->group(function () {
            Route::delete('/{property:slug}/occupants/{occupant}', [OccupantController::class, 'destroy'])
                ->name('tenant.occupants.destroy');
        });
    });

    Route::middleware(['auth', 'organization.active'])->group(function () {
        Route::middleware('sub-permission:land_parcel.manage')->group(function () {
            Route::get('/land-parcels', [LandParcelController::class, 'index'])
                ->name('tenant.land-parcels.index');
        });

        Route::middleware('sub-permission:land_parcel.create')->group(function () {
            Route::get('/land-parcels/create', [LandParcelController::class, 'create'])
                ->name('tenant.land-parcels.create');
            Route::post('/land-parcels', [LandParcelController::class, 'store'])
                ->name('tenant.land-parcels.store');
        });

        Route::middleware('sub-permission:land_parcel.manage')->group(function () {
            Route::get('/land-parcels/{land_parcel}', [LandParcelController::class, 'show'])
                ->name('tenant.land-parcels.show');
        });

        Route::middleware('sub-permission:land_parcel.edit')->group(function () {
            Route::get('/land-parcels/{land_parcel}/edit', [LandParcelController::class, 'edit'])
                ->name('tenant.land-parcels.edit');
            Route::put('/land-parcels/{land_parcel}', [LandParcelController::class, 'update'])
                ->name('tenant.land-parcels.update');
        });

        Route::middleware('sub-permission:land_parcel.delete')->group(function () {
            Route::delete('/land-parcels/{land_parcel}', [LandParcelController::class, 'destroy'])
                ->name('tenant.land-parcels.destroy');
        });

        // Land parcel sections: sub-plots that can be leased independently.
        Route::middleware('sub-permission:land_parcel.manage')->group(function () {
            Route::post('/land-parcels/{land_parcel}/sections', [LandParcelSectionController::class, 'store'])
                ->name('tenant.land-parcel-sections.store');
            Route::delete('/land-parcels/{land_parcel}/sections/{land_parcel_section}', [LandParcelSectionController::class, 'destroy'])
                ->name('tenant.land-parcel-sections.destroy');
        });

        // Pre-lease section states: reserve a vacant section, release a
        // reserved one. Leased sections end their lease instead.
        Route::middleware('sub-permission:lease.manage')->group(function () {
            Route::patch('/land-parcels/{land_parcel}/sections/{land_parcel_section}/status', [LandParcelSectionController::class, 'updateStatus'])
                ->name('tenant.land-parcel-sections.status');
        });

        // Ending a section lease is destructive like ending a unit lease:
        // password-confirmed via EndLeaseRequest, gated on lease.delete.
        Route::middleware('sub-permission:lease.delete')->group(function () {
            Route::post('/land-parcels/{land_parcel}/sections/{land_parcel_section}/leases/end', [LandParcelSectionController::class, 'endLease'])
                ->name('tenant.land-parcel-sections.leases.end');
        });

        // Recording is the narrow grant (payment.record, caretaker-held);
        // everything else stays behind payment.manage. The resolve endpoint
        // serves both, so it carries the any-of gate.
        Route::middleware('sub-permission:payment.manage,payment.record')->group(function () {
            Route::get('/payments/resolve', [PaymentController::class, 'resolve'])
                ->name('tenant.payments.resolve');
            Route::get('/payments/create', [PaymentController::class, 'create'])
                ->name('tenant.payments.create');
            Route::post('/payments', [PaymentController::class, 'store'])
                ->name('tenant.payments.store');
        });

        // The daily close: a record-only holder (caretaker) submits the
        // cash they counted; the owner acknowledges it on Money.
        Route::post('/handovers', [CashHandoverController::class, 'store'])
            ->middleware('sub-permission:payment.record')
            ->name('tenant.handovers.store');

        Route::post('/handovers/{handover}/acknowledge', [CashHandoverController::class, 'acknowledge'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('handover')
            ->name('tenant.handovers.acknowledge');

        Route::get('/statements', [TenantStatementController::class, 'index'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.statements.index');
        Route::post('/statements/send', [TenantStatementController::class, 'send'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.statements.send');
        Route::put('/statements/settings', [TenantStatementController::class, 'updateSettings'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.statements.settings');
        Route::put('/statements/branding', [TenantStatementController::class, 'updateBranding'])
            ->middleware('sub-permission:property.edit')
            ->name('tenant.statements.branding');
        Route::post('/statements/period/close', [TenantStatementController::class, 'closePeriod'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.statements.period.close');
        Route::post('/statements/period/close-range', [TenantStatementController::class, 'closePeriods'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.statements.period.close-range');
        Route::post('/statements/period/reopen', [TenantStatementController::class, 'reopenPeriod'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.statements.period.reopen');
        Route::get('/owner-statements', [OwnerStatementController::class, 'index'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.index');
        Route::post('/owner-statements/send', [OwnerStatementController::class, 'send'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.send');
        Route::post('/owner-statements/combined/send', [OwnerStatementController::class, 'sendCombined'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.combined.send');
        Route::put('/owner-statements/combined/settings', [OwnerStatementController::class, 'updateCombinedSettings'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.combined.settings');
        Route::put('/owner-statements/settings', [OwnerStatementController::class, 'updateSettings'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.settings');
        Route::put('/owner-statements/recipients', [OwnerStatementController::class, 'updateRecipients'])
            ->middleware('sub-permission:property.edit')
            ->name('tenant.owner-statements.recipients');
        Route::put('/owner-statements/fee-rules', [OwnerStatementController::class, 'updateFeeRules'])
            ->middleware('sub-permission:property.edit')
            ->name('tenant.owner-statements.fee-rules');
        Route::post('/owner-statements/payouts', [OwnerStatementController::class, 'recordPayout'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts');
        Route::put('/owner-statements/payouts/{payout}', [OwnerStatementController::class, 'updatePayout'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('payout')
            ->name('tenant.owner-statements.payouts.update');
        Route::delete('/owner-statements/payouts/{payout}', [OwnerStatementController::class, 'deletePayout'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('payout')
            ->name('tenant.owner-statements.payouts.destroy');
        Route::get('/owner-statements/payouts/reconciliation', [OwnerStatementController::class, 'payoutReconciliation'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.reconciliation');
        Route::get('/owner-statements/payouts/reconciliation.csv', [OwnerStatementController::class, 'payoutReconciliationCsv'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.reconciliation.csv');
        Route::get('/owner-statements/payouts/reconciliation.pdf', [OwnerStatementController::class, 'payoutReconciliationPdf'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.reconciliation.pdf');
        Route::get('/owner-statements/payouts/history', [OwnerStatementController::class, 'payoutHistory'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.history');
        Route::get('/owner-statements/catchup-preview', [OwnerStatementController::class, 'catchupPreview'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.catchup-preview');
        Route::get('/owner-statements/payouts/history.csv', [OwnerStatementController::class, 'payoutHistoryCsv'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.history.csv');
        Route::get('/owner-statements/payouts/import-template', [OwnerStatementController::class, 'payoutImportTemplate'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.import-template');
        Route::post('/owner-statements/payouts/import', [OwnerStatementController::class, 'importPayouts'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.import');
        Route::get('/owner-statements/payouts/imports/{import}/errors', [OwnerStatementController::class, 'payoutImportErrors'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('import')
            ->name('tenant.owner-statements.payouts.import-errors');
        Route::get('/owner-statements/payouts/imports', [OwnerStatementController::class, 'payoutImports'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.imports');
        Route::get('/owner-statements/payouts/bank-lines', [OwnerStatementController::class, 'bankLines'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.bank-lines');
        Route::post('/owner-statements/payouts/bank-lines/import', [OwnerStatementController::class, 'importBankLines'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.bank-lines.import');
        Route::post('/owner-statements/payouts/bank-lines/rematch', [OwnerStatementController::class, 'rematchBankLines'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.bank-lines.rematch');
        Route::post('/owner-statements/payouts/bank-lines/{line}/ignore', [OwnerStatementController::class, 'ignoreBankLine'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('line')
            ->name('tenant.owner-statements.payouts.bank-lines.ignore');
        Route::post('/owner-statements/payouts/bank-lines/{line}/match', [OwnerStatementController::class, 'matchBankLine'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('line')
            ->name('tenant.owner-statements.payouts.bank-lines.match');
        Route::post('/owner-statements/payouts/bank-lines/{line}/unmatch', [OwnerStatementController::class, 'unmatchBankLine'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('line')
            ->name('tenant.owner-statements.payouts.bank-lines.unmatch');
        Route::get('/owner-statements/payouts/bank-imports', [OwnerStatementController::class, 'bankImports'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.bank-imports');
        Route::get('/owner-statements/payouts/bank-imports/{import}/errors', [OwnerStatementController::class, 'bankImportErrors'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('import')
            ->name('tenant.owner-statements.payouts.bank-import-errors');
        Route::post('/owner-statements/catchup', [OwnerStatementController::class, 'queueCatchup'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.catchup');
        Route::get('/owner-statements/payouts/reconciliation/ageing.csv', [OwnerStatementController::class, 'payoutAgeingCsv'])
            ->middleware('sub-permission:payment.manage')
            ->name('tenant.owner-statements.payouts.reconciliation.ageing-csv');
        Route::post('/owner-statements/deliveries/{delivery}/retry', [OwnerStatementController::class, 'retry'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('delivery')
            ->name('tenant.owner-statements.deliveries.retry');
        Route::post('/owner-statements/runs/{run}/resend', [OwnerStatementController::class, 'resendRun'])
            ->middleware('sub-permission:payment.manage')
            ->where('run', '[A-Za-z0-9]+')
            ->name('tenant.owner-statements.runs.resend');
        Route::post('/statements/deliveries/{delivery}/retry', [TenantStatementController::class, 'retry'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('delivery')
            ->name('tenant.statements.deliveries.retry');

        Route::delete('/document-shares/{share}', [DocumentShareController::class, 'destroy'])
            ->middleware('sub-permission:payment.manage')
            ->whereNumber('share')
            ->name('tenant.document-shares.revoke');

        Route::middleware('sub-permission:payment.manage')->group(function () {
            Route::get('/payments', [PaymentController::class, 'index'])
                ->name('tenant.payments.index');
            Route::get('/payments/{payment}/edit', [PaymentController::class, 'edit'])
                ->whereNumber('payment')
                ->name('tenant.payments.edit');
            Route::put('/payments/{payment}', [PaymentController::class, 'update'])
                ->whereNumber('payment')
                ->name('tenant.payments.update');
            Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])
                ->whereNumber('payment')
                ->name('tenant.payments.destroy');
            Route::post('/payments/{payment}/allocate', [PaymentController::class, 'allocate'])
                ->whereNumber('payment')
                ->name('tenant.payments.allocate');
        });

        // Receipts are also part of the record-only grant: a caretaker must
        // be able to print what they just receipted. The controller narrows
        // the payment to their delegated properties.
        Route::middleware('sub-permission:payment.manage,payment.record')->group(function () {
            Route::get('/payments/{payment}/receipt', [PaymentController::class, 'show'])
                ->whereNumber('payment')
                ->name('tenant.payments.show');
        });

        // Safaricom C2B confirmation for rent paybills. Carries no session,
        // so it sits outside auth (and is CSRF-exempt in bootstrap/app.php),
        // mirroring the billing M-Pesa callback.
        Route::post('/payments/c2b/confirm', [C2bController::class, 'store'])
            ->withoutMiddleware(['auth', 'organization.active'])
            ->middleware('throttle:60,1')
            ->name('tenant.payments.c2b.confirm');

        Route::post('/payments/c2b/validate', [C2bController::class, 'validate'])
            ->withoutMiddleware(['auth', 'organization.active'])
            ->middleware('throttle:60,1')
            ->name('tenant.payments.c2b.validate');

        Route::post('/payments/stk/callback', [RentStkCallbackController::class, 'store'])
            ->withoutMiddleware(['auth', 'organization.active'])
            ->middleware('throttle:60,1')
            ->name('tenant.payments.stk.callback');

        Route::middleware('sub-permission:lease.manage')->group(function () {
            Route::post('/land-parcels/{land_parcel}/sections/{land_parcel_section}/leases', [LandParcelSectionController::class, 'lease'])
                ->name('tenant.land-parcel-sections.lease');
        });

        Route::middleware('sub-permission:staff.manage')->group(function () {
            Route::get('/staff', [StaffController::class, 'index'])
                ->name('tenant.staff.index');
        });

        // Standalone roles: sub-roles are their own concept with their own
        // gate, not a staff subsection. Single-segment literal, so no
        // property slug can swallow it.
        Route::middleware('sub-permission:role.manage')->group(function () {
            Route::get('/roles', [SubRoleController::class, 'index'])
                ->name('tenant.roles.index');
            Route::post('/roles', [SubRoleController::class, 'store'])
                ->name('tenant.roles.store');
            Route::put('/roles/{subRole}', [SubRoleController::class, 'update'])
                ->whereNumber('subRole')
                ->name('tenant.roles.update');
            Route::delete('/roles/{subRole}', [SubRoleController::class, 'destroy'])
                ->whereNumber('subRole')
                ->name('tenant.roles.destroy');
        });

        // The security-policy endpoint stands alone: ownership is enforced
        // inside the action, not at the route gate.
        Route::put('/security-policy', [OrganizationSecurityController::class, 'update'])
            ->name('tenant.security-policy.update');

        // Branch creation is owner-only (enforced in the controller): staff
        // never reach it from the UI, which only offers it to owners.
        Route::post('/branches', [BranchController::class, 'store'])
            ->name('tenant.branches.store');

        Route::middleware('sub-permission:staff.create')->group(function () {
            Route::get('/staff/create', [StaffController::class, 'create'])
                ->name('tenant.staff.create');
            Route::post('/staff', [StaffController::class, 'store'])
                ->name('tenant.staff.store');
        });

        Route::middleware('sub-permission:staff.edit')->group(function () {
            Route::get('/staff/{staff}/edit', [StaffController::class, 'edit'])
                ->name('tenant.staff.edit');
            Route::put('/staff/{staff}', [StaffController::class, 'update'])
                ->name('tenant.staff.update');
        });

        Route::middleware('sub-permission:staff.delete')->group(function () {
            Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])
                ->name('tenant.staff.destroy');
        });

        Route::middleware('sub-permission:audit.view')->group(function () {
            Route::get('/audit', [AuditController::class, 'index'])
                ->name('tenant.audit.index');
            Route::get('/audit/data', [AuditController::class, 'data'])
                ->name('tenant.audit.data');
            Route::get('/audit/export', [AuditController::class, 'export'])
                ->name('tenant.audit.export');
            Route::get('/audit/{activity}', [AuditController::class, 'show'])
                ->name('tenant.audit.show');
        });

        // Central trash: soft-deleted rows grouped by module, with
        // restore and permanent delete. Reachable without a property so
        // an empty portfolio can still empty its trash.
        Route::get('/trash', [TrashController::class, 'index'])
            ->name('tenant.trash.index');
        Route::post('/trash/restore', [TrashController::class, 'restore'])
            ->name('tenant.trash.restore');
        Route::delete('/trash/force', [TrashController::class, 'force'])
            ->name('tenant.trash.force');
        Route::delete('/trash/empty', [TrashController::class, 'empty'])
            ->name('tenant.trash.empty');
        Route::delete('/trash/bulk', [TrashController::class, 'bulk'])
            ->name('tenant.trash.bulk');

        // Rich-text editor image upload (agreement templates + lease agreements).
        Route::post('/editor-images', [EditorImageController::class, 'store'])
            ->name('tenant.editor-images.store');
    });
});
