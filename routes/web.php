<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceTypeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogItemController;
use App\Http\Controllers\ClientActivityController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryNoteController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JobCardController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\ManagementReportController;
use App\Http\Controllers\PayrollObligationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfficialDocumentController;
use App\Http\Controllers\OperationsAssistantController;
use App\Http\Controllers\PasswordResetOtpController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PurchaseRecordController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RequisitionController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SalesQuotationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\AccountabilityController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TenderProposalController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\WeekPlanReportController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.store');
    Route::get('forgot-password', [PasswordResetOtpController::class, 'requestForm'])->name('password.request');
    Route::post('forgot-password', [PasswordResetOtpController::class, 'sendOtp'])->name('password.email');
    Route::get('reset-password', [PasswordResetOtpController::class, 'resetForm'])->name('password.reset.form');
    Route::post('reset-password', [PasswordResetOtpController::class, 'reset'])->name('password.reset');
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.accept');
    Route::post('invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept.store');
});

Route::post('logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function (): void {
    /*
    |--------------------------------------------------------------------------
    | Personal modules — every active user
    |--------------------------------------------------------------------------
    | Everyone, including a trainee, logs their own work: tasks, projects,
    | attendance, leave and notifications. Read-only roles may still act on
    | their own personal records.
    */
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    /*
    | User Information — everyone maintains their own personal details; the
    | business admin and directors can see and maintain everyone's.
    */
    // Your own account page: no module gate, because everyone owns one.
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::get('users/{user}/password', [UserController::class, 'passwordResetForm'])->name('users.password.edit');
    Route::put('users/{user}/password', [UserController::class, 'resetStaffPassword'])
        ->middleware('throttle:10,1')->name('users.password.update');

    Route::get('user-profile', [UserProfileController::class, 'mine'])->name('user-profile.index');
    Route::get('profile/information', [UserProfileController::class, 'own'])->name('profile.information');
    Route::put('profile/information', [UserProfileController::class, 'updateOwn'])->name('profile.information.update');
    Route::get('user-information', [UserProfileController::class, 'index'])->name('user-information.index');
    Route::get('user-information/{user}', [UserProfileController::class, 'show'])->name('user-information.show');

    Route::get('tasks/report', [TaskController::class, 'report'])->name('tasks.report');
    Route::resource('tasks', TaskController::class);

    /*
    | Weekly Report & Plan — the employee writes up last week's progress, this
    | week's plan and who contributed; reviewers read the same report.
    */
    Route::get('week-reports', [WeekPlanReportController::class, 'index'])->name('week-reports.index');
    Route::get('week-reports/write', [WeekPlanReportController::class, 'edit'])->name('week-reports.edit');
    Route::post('week-reports', [WeekPlanReportController::class, 'save'])->name('week-reports.save');
    Route::get('week-reports/{weekPlanReport}', [WeekPlanReportController::class, 'show'])->name('week-reports.show');
    Route::post('tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comments.store');
    Route::post('tasks/{task}/status', [TaskController::class, 'status'])->name('tasks.status');

    /*
    | IT Service Desk — every employee may raise a ticket; triage is enforced in
    | the controller because the queue is IT's, not a module gate.
    */
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->name('tickets.comments.store');
    Route::post('tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('tickets/{ticket}/status', [TicketController::class, 'status'])->name('tickets.status');
    Route::post('tickets/{ticket}/requisition', [TicketController::class, 'createRequisition'])->name('tickets.requisition');
    Route::post('tickets/{ticket}/attachments', [TicketController::class, 'attach'])->name('tickets.attachments.store');
    Route::get('tickets/{ticket}/attachments/{document}', [TicketController::class, 'downloadAttachment'])->name('tickets.attachments.download');
    Route::post('tickets/{ticket}/quotations', [TicketController::class, 'storeQuotation'])->name('tickets.quotations.store');
    Route::delete('tickets/{ticket}/quotations/{quotation}', [TicketController::class, 'destroyQuotation'])->name('tickets.quotations.destroy');
    Route::post('tickets/{ticket}/quotations/{quotation}/send', [TicketController::class, 'sendQuotation'])->name('tickets.quotations.send');

    Route::post('projects/{project}/assign', [ProjectController::class, 'assign'])->name('projects.assign');
    Route::post('projects/{project}/income', [ProjectController::class, 'storeIncomeSegment'])->name('projects.income.store');
    Route::post('projects/{project}/income/{segment}/payment', [ProjectController::class, 'recordSegmentPayment'])->name('projects.income.payment');
    Route::delete('projects/{project}/income/{segment}', [ProjectController::class, 'destroyIncomeSegment'])->name('projects.income.destroy');
    Route::post('projects/{project}/scopes', [\App\Http\Controllers\ProjectScopeController::class, 'store'])->name('projects.scopes.store');
    Route::delete('project-scopes/{scope}', [\App\Http\Controllers\ProjectScopeController::class, 'destroy'])->name('project-scopes.destroy');

    Route::resource('projects', ProjectController::class);

    /*
    | Year plans and the IT hardware register.
    */
    Route::get('year-plans', [\App\Http\Controllers\YearPlanController::class, 'index'])->name('year-plans.index');
    Route::post('year-plans', [\App\Http\Controllers\YearPlanController::class, 'store'])->name('year-plans.store');
    Route::put('year-plans/{yearPlan}', [\App\Http\Controllers\YearPlanController::class, 'update'])->name('year-plans.update');
    Route::delete('year-plans/{yearPlan}', [\App\Http\Controllers\YearPlanController::class, 'destroy'])->name('year-plans.destroy');

    Route::get('hardware', [\App\Http\Controllers\HardwareController::class, 'index'])->name('hardware.index');
    Route::post('hardware', [\App\Http\Controllers\HardwareController::class, 'store'])->name('hardware.store');
    Route::put('hardware/{hardware}', [\App\Http\Controllers\HardwareController::class, 'update'])->name('hardware.update');
    Route::delete('hardware/{hardware}', [\App\Http\Controllers\HardwareController::class, 'destroy'])->name('hardware.destroy');

    /*
    | Meetings live in the Week Plan: anyone may call one and tag colleagues.
    */
    /*
    | Payslips — every employee may request their own; the business approves.
    */
    Route::get('payslips', [\App\Http\Controllers\PayslipController::class, 'index'])->name('payslips.index');
    Route::post('payslips', [\App\Http\Controllers\PayslipController::class, 'store'])->name('payslips.store');
    Route::get('payslips/{payslip}/print', [\App\Http\Controllers\PayslipController::class, 'print'])->name('payslips.print');

    Route::get('audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit.index');
    Route::get('access-matrix', [\App\Http\Controllers\AccessMatrixController::class, 'show'])->name('access-matrix');

    /* Policies: read by all, written by Human Resources and Management. */
    Route::get('claims', [\App\Http\Controllers\ClaimController::class, 'index'])->name('claims.index');
    Route::get('claims/create', [\App\Http\Controllers\ClaimController::class, 'create'])->name('claims.create');
    Route::post('claims', [\App\Http\Controllers\ClaimController::class, 'store'])->name('claims.store');
    Route::get('claims/{claim}', [\App\Http\Controllers\ClaimController::class, 'show'])->name('claims.show');
    Route::post('claims/{claim}/approve', [\App\Http\Controllers\ClaimController::class, 'approve'])->name('claims.approve');
    Route::post('claims/{claim}/reject', [\App\Http\Controllers\ClaimController::class, 'reject'])->name('claims.reject');
    Route::post('claims/{claim}/paid', [\App\Http\Controllers\ClaimController::class, 'markPaid'])->name('claims.paid');
    Route::get('policies', [\App\Http\Controllers\PolicyController::class, 'index'])->name('policies.index');
    Route::get('policies/create', [\App\Http\Controllers\PolicyController::class, 'create'])->name('policies.create');
    Route::post('policies', [\App\Http\Controllers\PolicyController::class, 'store'])->name('policies.store');
    Route::get('policies/{policy}', [\App\Http\Controllers\PolicyController::class, 'show'])->name('policies.show');
    Route::get('policies/{policy}/edit', [\App\Http\Controllers\PolicyController::class, 'edit'])->name('policies.edit');
    Route::put('policies/{policy}', [\App\Http\Controllers\PolicyController::class, 'update'])->name('policies.update');
    Route::delete('policies/{policy}', [\App\Http\Controllers\PolicyController::class, 'destroy'])->name('policies.destroy');
    Route::post('policies/{policy}/acknowledge', [\App\Http\Controllers\PolicyController::class, 'acknowledge'])->name('policies.acknowledge');

    Route::get('meetings', [\App\Http\Controllers\MeetingController::class, 'index'])->name('meetings.index');
    Route::get('meetings/create', [\App\Http\Controllers\MeetingController::class, 'create'])->name('meetings.create');
    Route::post('meetings', [\App\Http\Controllers\MeetingController::class, 'store'])->name('meetings.store');
    Route::get('meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'show'])->name('meetings.show');
    Route::get('meetings/{meeting}/edit', [\App\Http\Controllers\MeetingController::class, 'edit'])->name('meetings.edit');
    Route::put('meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'update'])->name('meetings.update');
    Route::delete('meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'destroy'])->name('meetings.destroy');


    Route::get('attendance/leave', [LeaveController::class, 'index'])->name('leave.index');
    Route::get('attendance/leave/create', [LeaveController::class, 'create'])->name('leave.create');
    Route::post('attendance/leave', [LeaveController::class, 'store'])->name('leave.store');
    Route::post('attendance/leave/holidays', [LeaveController::class, 'storeHoliday'])->name('leave.holidays.store');
    Route::delete('attendance/leave/holidays/{holiday}', [LeaveController::class, 'destroyHoliday'])->name('leave.holidays.destroy');
    Route::get('attendance/leave/{leave}', [LeaveController::class, 'show'])->name('leave.show');
    Route::get('attendance/leave/{leave}/print', [LeaveController::class, 'print'])->name('leave.print');
    Route::get('attendance/leave/{leave}/pdf', [LeaveController::class, 'pdf'])->name('leave.pdf');
    Route::get('attendance/leave/{leave}/attachment', [LeaveController::class, 'attachment'])->name('leave.attachment');
    Route::post('attendance/leave/{leave}/approve', [LeaveController::class, 'approve'])->name('leave.approve');
    Route::post('attendance/leave/{leave}/reject', [LeaveController::class, 'reject'])->name('leave.reject');
    Route::post('attendance/leave/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::post('assistant/message', [OperationsAssistantController::class, 'message'])->name('assistant.message');
    Route::post('assistant/conversation', [OperationsAssistantController::class, 'conversation'])->name('assistant.conversation');
    Route::get('assistant/conversations', [OperationsAssistantController::class, 'conversations'])->name('assistant.conversations');
    Route::get('assistant/history', [OperationsAssistantController::class, 'history'])->name('assistant.history');

    /*
    |--------------------------------------------------------------------------
    | Clients — department staff see the register, reception administers it
    |--------------------------------------------------------------------------
    */
    Route::middleware('module:clients')->group(function (): void {
        Route::resource('clients', ClientController::class);
    });

    /*
    |--------------------------------------------------------------------------
    | Catalog of priced items
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | Operations — quotations, job cards, delivery notes, requisitions,
    | tenders and quotation requests
    |--------------------------------------------------------------------------
    */
    Route::middleware('module:operations')->group(function (): void {
        // Sales documents are closed to MIS and GIS.
        Route::middleware('deny.department:MIS,GIS')->group(function (): void {
            Route::resource('sales-orders', SalesOrderController::class)->except(['destroy']);
            Route::get('sales-orders/{sales_order}/print', [SalesOrderController::class, 'print'])->name('sales-orders.print');
            Route::post('quotations/{quotation}/convert', [SalesQuotationController::class, 'convertFromRequest'])->name('quotations.convert');
            Route::resource('sales-quotations', SalesQuotationController::class);
            Route::post('sales-quotations/{sales_quotation}/submit', [SalesQuotationController::class, 'submit'])->name('sales-quotations.submit');
            Route::post('sales-quotations/{sales_quotation}/approve', [SalesQuotationController::class, 'approve'])->name('sales-quotations.approve');
            Route::post('sales-quotations/{sales_quotation}/reject', [SalesQuotationController::class, 'reject'])->name('sales-quotations.reject');
            Route::post('sales-quotations/{sales_quotation}/mark-sent', [SalesQuotationController::class, 'markSent'])->name('sales-quotations.mark-sent');
            Route::post('sales-quotations/{sales_quotation}/mark-accepted', [SalesQuotationController::class, 'markAccepted'])->name('sales-quotations.mark-accepted');
            Route::post('sales-quotations/{sales_quotation}/mark-declined', [SalesQuotationController::class, 'markDeclined'])->name('sales-quotations.mark-declined');
            Route::post('sales-quotations/{sales_quotation}/mark-expired', [SalesQuotationController::class, 'markExpired'])->name('sales-quotations.mark-expired');
            Route::post('sales-quotations/{sales_quotation}/convert-to-invoice', [SalesQuotationController::class, 'convertToInvoice'])->name('sales-quotations.convert-to-invoice');
            Route::get('sales-quotations/{sales_quotation}/print', [SalesQuotationController::class, 'print'])->name('sales-quotations.print');
            Route::get('sales-quotations/{sales_quotation}/pdf', [OfficialDocumentController::class, 'salesQuotation'])->name('sales-quotations.pdf');

            Route::resource('job-cards', JobCardController::class);
            Route::get('job-cards/{job_card}/print', [JobCardController::class, 'print'])->name('job-cards.print');
            Route::post('job-cards/{job_card}/in-progress', [JobCardController::class, 'markInProgress'])->name('job-cards.in-progress');
            Route::post('job-cards/{job_card}/complete', [JobCardController::class, 'markCompleted'])->name('job-cards.complete');
            Route::post('job-cards/{job_card}/ready-for-invoice', [JobCardController::class, 'markReadyForInvoice'])->name('job-cards.ready-for-invoice');
            Route::post('job-cards/{job_card}/create-invoice', [JobCardController::class, 'createInvoice'])->name('job-cards.create-invoice');
            Route::post('job-cards/{job_card}/cancel', [JobCardController::class, 'cancel'])->name('job-cards.cancel');

        });

        Route::resource('requisitions', RequisitionController::class);
        Route::get('requisitions/{requisition}/print', [RequisitionController::class, 'print'])->name('requisitions.print');
        Route::get('requisitions/{requisition}/pdf', [OfficialDocumentController::class, 'requisition'])->name('requisitions.pdf');
        Route::post('requisitions/{requisition}/submit', [RequisitionController::class, 'submit'])->name('requisitions.submit');
        Route::post('requisitions/{requisition}/in-review', [RequisitionController::class, 'markInReview'])->name('requisitions.in-review');
        Route::post('requisitions/{requisition}/approve', [RequisitionController::class, 'approve'])->name('requisitions.approve');
        Route::post('requisitions/{requisition}/reject', [RequisitionController::class, 'reject'])->name('requisitions.reject');
        Route::post('requisitions/{requisition}/release-funds', [RequisitionController::class, 'releaseFunds'])->name('requisitions.release-funds');
        Route::post('requisitions/{requisition}/cancel', [RequisitionController::class, 'cancel'])->name('requisitions.cancel');

        // Tenders are not the front desk's work.
        Route::middleware('deny.role:'.User::ROLE_RECEPTION)->group(function (): void {
            Route::resource('tender-proposals', TenderProposalController::class)->except(['create', 'store', 'destroy'])->whereNumber('tender_proposal');
            Route::post('tender-proposals/{tender_proposal}/progress', [TenderProposalController::class, 'updateProgress'])->name('tender-proposals.progress');
        });
        Route::resource('quotations', QuotationController::class)->except(['create', 'store', 'destroy'])->whereNumber('quotation');

        Route::get('submissions', [SubmissionController::class, 'index'])->name('submissions.index');
        Route::post('submissions', [SubmissionController::class, 'store'])->name('submissions.store');

        Route::get('reminders', [ReminderController::class, 'index'])->name('reminders.index');
    });

    /*
    |--------------------------------------------------------------------------
    | Finance — invoices, payments, expenses, suppliers, purchases
    |--------------------------------------------------------------------------
    | Closed to department users. Reception administers; direction and analysis
    | may read.
    */
    /*
    | Finance documents — invoices and delivery notes. The business admin works
    | with these two and nothing else in Finance.
    */
    Route::middleware('module:finance_docs')->group(function (): void {
        Route::post('invoices/customers', [InvoiceController::class, 'storeCustomer'])->name('invoices.customers.store');
        Route::resource('invoices', InvoiceController::class)->except(['destroy']);
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        Route::get('invoices/{invoice}/pdf', [OfficialDocumentController::class, 'invoice'])->name('invoices.pdf');

    });

    // Purchase viewing is department-scoped for IT. Changes remain inside Finance.
    Route::get('purchases', [PurchaseRecordController::class, 'index'])->name('purchases.index');

    Route::middleware('module:finance')->group(function (): void {
        Route::resource('delivery-notes', DeliveryNoteController::class);
        Route::post('delivery-notes/{delivery_note}/issue', [DeliveryNoteController::class, 'issue'])->name('delivery-notes.issue');
        Route::post('delivery-notes/{delivery_note}/delivered', [DeliveryNoteController::class, 'markDelivered'])->name('delivery-notes.delivered');
        Route::post('delivery-notes/{delivery_note}/cancel', [DeliveryNoteController::class, 'cancel'])->name('delivery-notes.cancel');
        Route::get('delivery-notes/{delivery_note}/print', [DeliveryNoteController::class, 'print'])->name('delivery-notes.print');

        Route::resource('invoices', InvoiceController::class)->only('destroy');
        Route::resource('catalog-items', \App\Http\Controllers\CatalogItemController::class)->except(['show']);

        Route::get('receipts', [\App\Http\Controllers\ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('statements', [StatementController::class, 'index'])->name('statements.index');
        Route::get('statements/{client}', [StatementController::class, 'show'])->name('statements.show');
        Route::post('statements/{client}/remind', [StatementController::class, 'remind'])->name('statements.remind');
        Route::get('debtors-creditors', [LedgerController::class, 'index'])->name('ledger.index');
        Route::get('debtors-creditors/print', [LedgerController::class, 'print'])->name('ledger.print');
        Route::get('debtors-creditors/expenses-statement', [LedgerController::class, 'expensesStatement'])->name('ledger.expenses-statement');
        Route::get('debtors-creditors/month/{month}/pdf', [LedgerController::class, 'monthPdf'])
            ->where('month', '[0-9]{4}-(0[1-9]|1[0-2])')->name('ledger.month.pdf');
        Route::post('debtors-creditors/month/{month}/forward', [LedgerController::class, 'forwardMonth'])
            ->where('month', '[0-9]{4}-(0[1-9]|1[0-2])')->name('ledger.month.forward');
        Route::get('debtors-creditors/forwarded/{forwarding}/pdf', [LedgerController::class, 'forwardedMonthPdf'])
            ->whereNumber('forwarding')->name('ledger.month.archive');
        Route::post('forwardings', [\App\Http\Controllers\ForwardingController::class, 'store'])->name('forwardings.store');
        Route::get('finance-records/{kind}/{record}/pdf', [\App\Http\Controllers\FinanceRecordController::class, 'pdf'])
            ->whereIn('kind', ['payroll', 'ledger', 'invoice', 'purchase', 'expense'])->whereNumber('record')->name('finance-records.pdf');
        Route::post('finance-records/{kind}/{record}/forward', [\App\Http\Controllers\FinanceRecordController::class, 'forward'])
            ->where('kind', 'payroll')->whereNumber('record')->name('finance-records.forward');
        Route::post('debtors-creditors', [LedgerController::class, 'storeEntry'])->name('ledger.entries.store');
        Route::put('debtors-creditors/{entry}', [LedgerController::class, 'updateEntry'])->name('ledger.entries.update');
        Route::delete('debtors-creditors/{entry}', [LedgerController::class, 'destroyEntry'])->name('ledger.entries.destroy');
        Route::post('debtors-creditors/notes', [LedgerController::class, 'saveNotes'])->name('ledger.notes');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice}/mark-sent', [InvoiceController::class, 'markSent'])->name('invoices.mark-sent');
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('payments/{payment}/pdf', [OfficialDocumentController::class, 'payment'])->name('payments.pdf');

        Route::resource('expenses', ExpenseController::class)->except(['show']);

        Route::resource('purchases', PurchaseRecordController::class)->except(['index', 'show']);


        // Payroll (director / business admin only, enforced in the controller).
        Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
        Route::get('payroll/deductibles', [\App\Http\Controllers\PayrollSettingsController::class, 'index'])->name('payroll.deductibles');
        Route::post('payroll/deductibles', [\App\Http\Controllers\PayrollSettingsController::class, 'update'])->name('payroll.deductibles.update');
        Route::post('payroll/deductions', [\App\Http\Controllers\PayrollSettingsController::class, 'storeRule'])->name('payroll.deductions.store');
        Route::delete('payroll/deductions/{rule}', [\App\Http\Controllers\PayrollSettingsController::class, 'destroyRule'])->name('payroll.deductions.destroy');
        Route::get('payroll/create', [PayrollController::class, 'create'])->name('payroll.create');
        Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');
        Route::get('payroll/{payroll}', [PayrollController::class, 'show'])->name('payroll.show');
        Route::get('payroll/{payroll}/edit', [PayrollController::class, 'edit'])->name('payroll.edit');
        Route::put('payroll/{payroll}', [PayrollController::class, 'update'])->name('payroll.update');
        Route::post('payroll/{payroll}/finalise', [PayrollController::class, 'finalise'])->name('payroll.finalise');
        Route::post('payroll/{payroll}/approve', [PayrollController::class, 'approvePayroll'])->name('payroll.approve');
        Route::get('payroll/{payroll}/print', [PayrollController::class, 'print'])->name('payroll.print');
        Route::put('payroll/{payroll}/obligations/{kind}', PayrollObligationController::class)->name('payroll.obligations.update');
    });

    Route::get('purchases/{purchase}', [PurchaseRecordController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
    Route::get('purchases/{purchase}/print', [PurchaseRecordController::class, 'print'])->whereNumber('purchase')->name('purchases.print');

    /*
    | Suppliers are IT's register: only the IT department (and the business admin) may see them.
    */
    Route::middleware('module:suppliers')->group(function (): void {
        Route::resource('suppliers', SupplierController::class);
    });

    /*
    |--------------------------------------------------------------------------
    | Approvals and reports
    |--------------------------------------------------------------------------
    */
    Route::middleware('module:approvals')->group(function (): void {
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    });

    Route::middleware('module:reports')->group(function (): void {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/accountability', [AccountabilityController::class, 'index'])->name('reports.accountability');
        Route::get('reports/management', ManagementReportController::class)->name('reports.management');
        Route::get('analytics/finance', [\App\Http\Controllers\AnalyticsController::class, 'finance'])->name('analytics.finance');
        Route::get('analytics/workload', [\App\Http\Controllers\AnalyticsController::class, 'workload'])->name('analytics.workload');
        Route::get('analytics/pipeline', [\App\Http\Controllers\AnalyticsController::class, 'pipeline'])->name('analytics.pipeline');
    });

    /*
    |--------------------------------------------------------------------------
    | Documents
    |--------------------------------------------------------------------------
    */
    Route::middleware('module:documents')->group(function (): void {
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::post('documents/company', [DocumentController::class, 'storeCompany'])->name('documents.company.store');
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/{document}/preview', [DocumentController::class, 'preview'])->name('documents.preview');
        Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Operations intake — reception and admin only
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:'.User::ROLE_BUSINESS_ADMIN.','.User::ROLE_DIRECTOR)->group(function (): void {
        Route::get('tender-proposals/track-record', [TenderProposalController::class, 'trackRecord'])->name('tender-proposals.track-record');
        Route::get('tender-proposals/create', [TenderProposalController::class, 'create'])->name('tender-proposals.create');
        Route::post('tender-proposals', [TenderProposalController::class, 'store'])->name('tender-proposals.store');
        Route::delete('tender-proposals/{tender_proposal}', [TenderProposalController::class, 'destroy'])->name('tender-proposals.destroy');
        Route::post('tender-proposals/{tender_proposal}/assign', [TenderProposalController::class, 'assign'])->name('tender-proposals.assign');
        Route::post('tender-proposals/{tender_proposal}/share', [TenderProposalController::class, 'share'])->name('tender-proposals.share');
        Route::post('tender-proposals/{tender_proposal}/status', [TenderProposalController::class, 'moveStatus'])->name('tender-proposals.status');
        Route::post('tender-proposals/{tender_proposal}/outcome', [TenderProposalController::class, 'recordOutcome'])->name('tender-proposals.outcome');
    });

    Route::middleware('role:'.User::ROLE_BUSINESS_ADMIN.','.User::ROLE_RECEPTION)->group(function (): void {

        Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
        Route::post('quotations', [QuotationController::class, 'store'])->name('quotations.store');
        Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy');


        Route::post('reminders/send-due', [ReminderController::class, 'sendDue'])->name('reminders.send-due');
    });

    Route::middleware('module:operations')->group(function (): void {
    });

    /*
    |--------------------------------------------------------------------------
    | Administration
    |--------------------------------------------------------------------------
    */
    /*
    |--------------------------------------------------------------------------
    | Staff administration — business admins may see and add users
    |--------------------------------------------------------------------------
    | Deletion and the technical admin area stay with the super admin.
    */
    Route::middleware('module:users')->group(function (): void {
        Route::post('users/{user}/resend-invitation', [UserController::class, 'resendInvitation'])->name('users.resend-invitation');
        Route::post('users/{user}/invitation-link', [UserController::class, 'invitationLink'])->name('users.invitation-link');
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::resource('users', UserController::class)->except(['destroy', 'edit', 'update']);
    });

    /*
    |--------------------------------------------------------------------------
    | Team intake
    |--------------------------------------------------------------------------
    |
    | Departmental officers and heads add trainees and interns to their own
    | department without full user-administration access.
    */
    Route::get('team/create', [UserController::class, 'create'])->name('team.create');
    Route::post('team', [UserController::class, 'store'])->name('team.store');

    Route::middleware('module:users')->group(function (): void {
        Route::get('staff-contracts', [\App\Http\Controllers\StaffContractController::class, 'index'])->name('staff-contracts.index');
        Route::post('staff-contracts', [\App\Http\Controllers\StaffContractController::class, 'store'])->name('staff-contracts.store');
        Route::put('staff-contracts/{contract}', [\App\Http\Controllers\StaffContractController::class, 'update'])->name('staff-contracts.update');
        Route::delete('staff-contracts/{contract}', [\App\Http\Controllers\StaffContractController::class, 'destroy'])->name('staff-contracts.destroy');
        Route::get('staff-contracts/{contract}/renew', [\App\Http\Controllers\StaffContractController::class, 'renewForm'])->name('staff-contracts.renew.form');
        Route::post('staff-contracts/{contract}/renew', [\App\Http\Controllers\StaffContractController::class, 'renew'])->name('staff-contracts.renew');
    });

    Route::middleware('module:admin')->group(function (): void {
        Route::get('management/controls', [\App\Http\Controllers\ManagementControlsController::class, 'index'])->name('management.controls');
        Route::resource('departments', DepartmentController::class);
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    });
});
