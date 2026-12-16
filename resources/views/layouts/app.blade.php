<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Datamatics Eswatini</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('layouts.theme')
</head>
<body class="app-shell antialiased">
    @if(auth()->check())
        @php
            $user = auth()->user();
            $unreadTenderCount = $layoutUnreadTenderAssignments ?? 0;
            $unreadQuotationCount = $layoutUnreadQuotationAssignments ?? 0;
            $unreadOperationsCount = $unreadTenderCount + $unreadQuotationCount;
            $unreadCrmNotifications = $layoutUnreadCrmNotifications ?? 0;

            $activeModule = 'dashboard';

            if (request()->routeIs('clients.*')) {
                $activeModule = 'clients';
                $activeModule = 'clients';
            } elseif (request()->routeIs('sales-quotations.*') || request()->routeIs('sales-orders.*') || request()->routeIs('job-cards.*')) {
                $activeModule = 'operations';
            } elseif (request()->routeIs('invoices.*') || request()->routeIs('payments.*') || request()->routeIs('expenses.*') || request()->routeIs('catalog-items.*') || request()->routeIs('payroll.*') || request()->routeIs('payslips.*') || request()->routeIs('ledger.*') || request()->routeIs('statements.*') || request()->routeIs('delivery-notes.*')) {
                $activeModule = 'finance';
            } elseif (request()->routeIs('tender-proposals.*') || request()->routeIs('quotations.*') || request()->routeIs('assignments.*') || request()->routeIs('submissions.*') || request()->routeIs('reminders.*') || request()->routeIs('requisitions.*')) {
                $activeModule = 'operations';
            } elseif (request()->routeIs('tasks.*') || request()->routeIs('week-reports.*') || request()->routeIs('meetings.*') || request()->routeIs('year-plans.*')) {
                $activeModule = 'tasks';
            } elseif (request()->routeIs('projects.*')) {
                $activeModule = 'projects';
            } elseif (request()->routeIs('leave.*')) {
                $activeModule = 'people';
            } elseif (request()->routeIs('policies.*')) {
                $activeModule = 'policies';
            } elseif (request()->routeIs('claims.*')) {
                $activeModule = 'claims';
            } elseif (request()->routeIs('suppliers.*') || request()->routeIs('purchases.*') || request()->routeIs('hardware.*')) {
                $activeModule = 'suppliers';
            } elseif (request()->routeIs('documents.*')) {
                $activeModule = 'documents';
            } elseif (request()->routeIs('approvals.*')) {
                $activeModule = 'approvals';
            } elseif (request()->routeIs('notifications.*')) {
                $activeModule = 'dashboard';
            } elseif (request()->routeIs('analytics.*')) {
                $activeModule = 'dashboard';
            } elseif (request()->routeIs('audit.*')) {
                $activeModule = 'audit';
            } elseif (request()->routeIs('reports.*')) {
                $activeModule = 'reports';
            } elseif (request()->routeIs('tickets.*')) {
                $activeModule = 'tickets';
            } elseif (request()->routeIs('user-profile.*')) {
                $activeModule = 'user-profile';
            } elseif (request()->routeIs('profile.*') || request()->routeIs('user-information.*')) {
                $activeModule = 'profile';
            } elseif (request()->routeIs('users.*') || request()->routeIs('departments.*') || request()->routeIs('settings.*') || request()->routeIs('team.*')
                || request()->routeIs('management.*') || request()->routeIs('staff-contracts.*')) {
                $activeModule = 'admin';
            }

            /*
            | The rail is grouped into the four areas the business reviews:
            | Management, Business Development, HR & Finance, and the
            | departmental self-service tools.
            */
            $moduleNav = [
                [
                    'key' => 'dashboard', 'section' => null,
                    'label' => 'Dashboard',
                    'meta' => $user->canSeeCompanyDeadlines() ? 'Company overview'
                        : ($user->canAccessModule('finance') ? 'Billing and work' : 'Personal work'),
                    'route' => route('dashboard'), 'visible' => true, 'icon' => 'dashboard', 'badge' => null,
                ],
                [
                    'key' => 'reports', 'section' => 'Management',
                    'label' => 'Reports', 'meta' => 'Performance and workload',
                    'route' => route('reports.index'), 'visible' => $user->canAccessModule('reports') && $user->canViewReports(),
                    'icon' => 'reports', 'badge' => null,
                ],
                [
                    'key' => 'audit', 'section' => 'Management',
                    'label' => 'Audit Log', 'meta' => 'Who did what, and when',
                    'route' => route('audit.index'), 'visible' => $user->canViewAuditLogs(),
                    'icon' => 'audit', 'badge' => null,
                ],
                [
                    'key' => 'clients', 'section' => 'Business Development',
                    'label' => 'Clients', 'meta' => 'Accounts and contacts',
                    'route' => route('clients.index'), 'visible' => $user->canAccessModule('clients'),
                    'icon' => 'clients', 'badge' => null,
                ],
                [
                    'key' => 'projects', 'section' => 'Business Development',
                    'label' => 'Projects', 'meta' => 'Projects, scopes and quotations',
                    'route' => route('projects.index'), 'visible' => true, 'icon' => 'projects', 'badge' => null,
                ],
                [
                    'key' => 'operations', 'section' => 'Business Development',
                    'label' => 'Operations',
                    'meta' => $user->canAccessSalesWork() ? 'Quotations, orders and job cards' : 'Requisitions and submissions',
                    'route' => $user->canAccessSalesWork() ? route('sales-quotations.index') : route('requisitions.index'),
                    'visible' => $user->canAccessModule('operations'),
                    'icon' => 'operations', 'badge' => null,
                ],
                [
                    'key' => 'suppliers', 'section' => 'Business Development',
                    'label' => 'Suppliers', 'meta' => 'Supplier register and equipment',
                    'route' => route('suppliers.index'), 'visible' => $user->canViewSuppliers(),
                    'icon' => 'suppliers', 'badge' => null,
                ],
                [
                    'key' => 'finance', 'section' => 'Business Administration',
                    'label' => $user->canAccessModule('finance') ? 'Finance' : 'Invoices',
                    'meta' => $user->canAccessModule('finance') ? 'Invoices, payments, expenses' : 'Create and view your invoices',
                    'route' => route('invoices.index'), 'visible' => $user->canAccessInvoices(),
                    'icon' => $user->canAccessModule('finance') ? 'finance' : 'invoices', 'badge' => null,
                ],
                [
                    'key' => 'people', 'section' => 'Business Administration',
                    'label' => $user->canManageUsers() ? 'Human Resources' : 'Leave',
                    'meta' => $user->canManageUsers() ? 'Accounts, contracts and leave' : 'Leave, attendance and balances',
                    'route' => $user->canManageUsers() ? route('users.index') : route('leave.index'),
                    'visible' => true, 'icon' => $user->canManageUsers() ? 'people' : 'leave', 'badge' => null,
                ],
                [
                    'key' => 'claims', 'section' => 'Business Administration',
                    'label' => 'Claims', 'meta' => 'Staff expense claims and reimbursements',
                    'route' => route('claims.index'), 'visible' => true, 'icon' => 'finance', 'badge' => null,
                ],
                [
                    'key' => 'policies', 'section' => 'Business Administration',
                    'label' => 'Policies', 'meta' => 'Company policy library',
                    'route' => route('policies.index'), 'visible' => true, 'icon' => 'policies', 'badge' => null,
                ],
                [
                    'key' => 'documents', 'section' => 'Business Administration',
                    'label' => 'Documents', 'meta' => 'Company document registry',
                    'route' => route('documents.index'), 'visible' => $user->canAccessModule('documents'), 'icon' => 'documents', 'badge' => null,
                ],
                [
                    'key' => 'admin', 'section' => 'Business Administration',
                    'label' => 'Admin', 'meta' => 'Departments and controls',
                    'route' => route('users.index'),
                    'visible' => $user->canAccessModule('admin') || $user->canAccessModule('users'),
                    'icon' => 'admin', 'badge' => null,
                ],
                [
                    'key' => 'tasks', 'section' => 'Departmental Users',
                    'label' => 'Week Plan', 'meta' => 'Plan the week, meetings and reports',
                    'route' => route('tasks.index'), 'visible' => true, 'icon' => 'tasks', 'badge' => null,
                ],
                [
                    'key' => 'tickets', 'section' => 'Departmental Users',
                    'label' => 'IT Service Desk', 'meta' => 'Report and track IT issues',
                    'route' => route('tickets.index'), 'visible' => true, 'icon' => 'tickets', 'badge' => null,
                ],
                [
                    'key' => 'user-profile', 'section' => 'Departmental Users',
                    'label' => 'User Profile', 'meta' => 'Your details, read only',
                    'route' => route('user-profile.index'), 'visible' => true, 'icon' => 'user-profile', 'badge' => null,
                ],
                [
                    'key' => 'profile', 'section' => 'Departmental Users',
                    'label' => 'My Information', 'meta' => 'Personal, contact and banking details',
                    'route' => route('profile.information'),
                    'visible' => $user->canAccessPeopleRecords(),
                    'icon' => 'profile', 'badge' => null,
                ],
                [
                    'key' => 'team', 'section' => 'Departmental Users',
                    'label' => 'My Team', 'meta' => 'Add trainees and interns',
                    'route' => route('team.create'),
                    // Adding staff is Human Resources' work now.
                    'visible' => $user->canCreateAccounts() && ! $user->canAccessModule('users'),
                    'icon' => 'team', 'badge' => null,
                ],
            ];

            // Section colours: navy for Management, teal for Business
            // Development, amber for HR & Finance, indigo for staff tools.
            $sectionColours = [
                'Management' => '#0b2a3d',
                'Business Development' => '#0f766e',
                'Business Administration' => '#b45309',
                'Departmental Users' => '#4338ca',
            ];

            $moduleLabels = collect($moduleNav)->keyBy('key');
            $activeModuleMeta = $moduleLabels->get($activeModule);

            $subNavItems = match ($activeModule) {
                'clients' => [
                    ['label' => 'Client Register', 'route' => route('clients.index'), 'active' => request()->routeIs('clients.index') || request()->routeIs('clients.show'), 'visible' => true, 'badge' => null],
                    ['label' => 'New Client', 'route' => route('clients.create'), 'active' => request()->routeIs('clients.create'), 'visible' => $user->canManageClients() && ! $user->isReadOnly(), 'badge' => null],
                ],
                'finance' => [
                    ['label' => 'Invoices', 'route' => route('invoices.index'), 'active' => request()->routeIs('invoices.*'), 'visible' => $user->canAccessModule('finance_docs'), 'badge' => null],
                    ['label' => 'Expenses', 'route' => route('expenses.index'), 'active' => request()->routeIs('expenses.*'), 'visible' => $user->canAccessModule('finance'), 'badge' => null],
                    ['label' => 'Receipts', 'route' => route('receipts.index'), 'active' => request()->routeIs('receipts.*'), 'visible' => $user->canAccessModule('finance'), 'badge' => null],
                    ['label' => 'Delivery Notes', 'route' => route('delivery-notes.index'), 'active' => request()->routeIs('delivery-notes.*'), 'visible' => $user->canAccessModule('finance'), 'badge' => null],
                    ['label' => 'Debtors & Creditors', 'route' => route('ledger.index'), 'active' => request()->routeIs('ledger.*'), 'visible' => $user->canAccessModule('finance'), 'badge' => null],
                    ['label' => 'Item Catalog', 'route' => route('catalog-items.index'), 'active' => request()->routeIs('catalog-items.*'), 'visible' => $user->canManageFinance(), 'badge' => null],
                    ['label' => 'Payslips', 'route' => route('payslips.index'), 'active' => request()->routeIs('payslips.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Payroll', 'route' => route('payroll.index'), 'active' => request()->routeIs('payroll.*'), 'visible' => $user->canManagePayroll(), 'badge' => null],
                    ['label' => 'Statements', 'route' => route('statements.index'), 'active' => request()->routeIs('statements.*'), 'visible' => $user->canAccessModule('finance'), 'badge' => null],
                ],
                'operations' => [
                    ['label' => 'Sales Quotations', 'route' => route('sales-quotations.index'), 'active' => request()->routeIs('sales-quotations.*'), 'visible' => true, 'badge' => null, 'visible' => $user->canAccessSalesWork()],
                    ['label' => 'Sales Orders', 'route' => route('sales-orders.index'), 'active' => request()->routeIs('sales-orders.*'), 'visible' => true, 'badge' => null, 'visible' => $user->canAccessSalesWork()],
                    ['label' => 'Job Cards', 'route' => route('job-cards.index'), 'active' => request()->routeIs('job-cards.*'), 'visible' => true, 'badge' => null, 'visible' => $user->canAccessSalesWork()],
                    ['label' => 'Tender Proposals', 'route' => $layoutNextUnreadTenderUrl ?? route('tender-proposals.index'), 'active' => request()->routeIs('tender-proposals.index') || request()->routeIs('tender-proposals.show') || request()->routeIs('tender-proposals.create') || request()->routeIs('tender-proposals.edit'), 'visible' => ! $user->hasRole(\App\Models\User::ROLE_RECEPTION), 'badge' => $unreadTenderCount ?: null],
                    ['label' => 'Track Record', 'route' => route('tender-proposals.track-record'), 'active' => request()->routeIs('tender-proposals.track-record'), 'visible' => $user->canViewTenderTrackRecord(), 'badge' => null],
                    ['label' => 'Quotation Requests', 'route' => $layoutNextUnreadQuotationUrl ?? route('quotations.index'), 'active' => request()->routeIs('quotations.*'), 'visible' => true, 'badge' => $unreadQuotationCount ?: null],
                    ['label' => 'Submissions', 'route' => route('submissions.index'), 'active' => request()->routeIs('submissions.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Requisitions', 'route' => route('requisitions.index'), 'active' => request()->routeIs('requisitions.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Reminders', 'route' => route('reminders.index'), 'active' => request()->routeIs('reminders.*'), 'visible' => true, 'badge' => null],
                ],
                'tasks' => [
                    ['label' => 'Week Plan', 'route' => route('tasks.index'), 'active' => request()->routeIs('tasks.index') || request()->routeIs('tasks.show'), 'visible' => true, 'badge' => null],
                    ['label' => 'New Entry', 'route' => route('tasks.create'), 'active' => request()->routeIs('tasks.create'), 'visible' => ! $user->isReadOnly(), 'badge' => null],
                    ['label' => 'Year Plan', 'route' => route('year-plans.index'), 'active' => request()->routeIs('year-plans.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Meetings', 'route' => route('meetings.index'), 'active' => request()->routeIs('meetings.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Weekly Report', 'route' => route('week-reports.index'), 'active' => request()->routeIs('week-reports.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Overview', 'route' => route('tasks.report'), 'active' => request()->routeIs('tasks.report'), 'visible' => true, 'badge' => null],
                ],
                'projects' => [
                    ['label' => 'Project Register', 'route' => route('projects.index'), 'active' => request()->routeIs('projects.index') || request()->routeIs('projects.show'), 'visible' => true, 'badge' => null],
                    ['label' => 'Add Project', 'route' => route('projects.create'), 'active' => request()->routeIs('projects.create') || request()->routeIs('projects.edit'), 'visible' => ! $user->isReadOnly(), 'badge' => null],
                ],
                'user-profile' => [
                    ['label' => 'My Profile', 'route' => route('user-profile.index'), 'active' => request()->routeIs('user-profile.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Change Password', 'route' => route('profile.password'), 'active' => request()->routeIs('profile.password*'), 'visible' => $user->canChangeOwnPassword(), 'badge' => null],
                ],
                'claims' => [
                    ['label' => 'Claims', 'route' => route('claims.index'), 'active' => request()->routeIs('claims.index') || request()->routeIs('claims.show'), 'visible' => true, 'badge' => null],
                    ['label' => 'New Claim', 'route' => route('claims.create'), 'active' => request()->routeIs('claims.create'), 'visible' => ! $user->isReadOnly(), 'badge' => null],
                ],
                'policies' => [
                    ['label' => 'Policy Library', 'route' => route('policies.index'), 'active' => request()->routeIs('policies.index') || request()->routeIs('policies.show'), 'visible' => true, 'badge' => null],
                    ['label' => 'New Policy', 'route' => route('policies.create'), 'active' => request()->routeIs('policies.create') || request()->routeIs('policies.edit'), 'visible' => $user->canManagePolicies(), 'badge' => null],
                ],
                'people' => [
                    ['label' => 'Leave', 'route' => route('leave.index'), 'active' => request()->routeIs('leave.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Staff Contracts', 'route' => route('staff-contracts.index'), 'active' => request()->routeIs('staff-contracts.*'), 'visible' => $user->canManageUsers(), 'badge' => null],
                    ['label' => 'Accounts', 'route' => route('users.index'), 'active' => request()->routeIs('users.*'), 'visible' => $user->canAccessModule('users'), 'badge' => null],
                    ['label' => 'Departments', 'route' => route('departments.index'), 'active' => request()->routeIs('departments.*'), 'visible' => $user->canAccessModule('admin'), 'badge' => null],
                ],
                'suppliers' => [
                    ['label' => 'Equipment', 'route' => route('hardware.index'), 'active' => request()->routeIs('hardware.*'), 'visible' => $user->canManageEquipment(), 'badge' => null],
                    ['label' => 'Supplier Register', 'route' => route('suppliers.index'), 'active' => request()->routeIs('suppliers.*'), 'visible' => true, 'badge' => null],
                    ['label' => 'Purchases', 'route' => route('purchases.index'), 'active' => request()->routeIs('purchases.*'), 'visible' => $user->canViewPurchases(), 'badge' => null],
                ],
                'documents' => [
                    ['label' => 'Document Registry', 'route' => route('documents.index'), 'active' => request()->routeIs('documents.*'), 'visible' => true, 'badge' => null],
                ],
                'approvals' => [
                    ['label' => 'Approval Inbox', 'route' => route('approvals.index'), 'active' => request()->routeIs('approvals.*'), 'visible' => $user->canAccessModule('approvals'), 'badge' => null],
                ],
                'reports' => [
                    ['label' => 'Company Reports', 'route' => route('reports.index'), 'active' => request()->routeIs('reports.index'), 'visible' => $user->canViewReports(), 'badge' => null],
                    ['label' => 'Accountability', 'route' => route('reports.accountability'), 'active' => request()->routeIs('reports.accountability'), 'visible' => $user->canViewReports(), 'badge' => null],
                    ['label' => 'Management Controls', 'route' => route('reports.management'), 'active' => request()->routeIs('reports.management'), 'visible' => $user->canManagePayroll() && $user->canManageLedger(), 'badge' => null],
                ],
                'team' => [
                    ['label' => 'Add Team Member', 'route' => route('team.create'), 'active' => request()->routeIs('team.*'), 'visible' => $user->canCreateAccounts(), 'badge' => null],
                ],
                'profile' => [
                    ['label' => 'My Information', 'route' => route('profile.information'), 'active' => request()->routeIs('profile.information*'), 'visible' => $user->canAccessPeopleRecords(), 'badge' => null],
                    ['label' => 'Password', 'route' => route('profile.password'), 'active' => request()->routeIs('profile.password*'), 'visible' => $user->canChangeOwnPassword(), 'badge' => null],
                    ['label' => 'Staff Information', 'route' => route('user-information.index'), 'active' => request()->routeIs('user-information.*'), 'visible' => $user->canViewAllUserProfiles(), 'badge' => null],
                ],
                'tickets' => [
                    ['label' => 'Ticket Queue', 'route' => route('tickets.index'), 'active' => request()->routeIs('tickets.index') || request()->routeIs('tickets.show'), 'visible' => true, 'badge' => null],
                    ['label' => 'New Ticket', 'route' => route('tickets.create'), 'active' => request()->routeIs('tickets.create'), 'visible' => ! $user->isReadOnly(), 'badge' => null],
                ],
                'admin' => [
                    ['label' => 'Staff Contracts', 'route' => route('staff-contracts.index'), 'active' => request()->routeIs('staff-contracts.*'), 'visible' => $user->canManageUsers(), 'badge' => null],
                    ['label' => 'Users', 'route' => route('users.index'), 'active' => request()->routeIs('users.*'), 'visible' => $user->canAccessModule('users'), 'badge' => null],
                    ['label' => 'Departments', 'route' => route('departments.index'), 'active' => request()->routeIs('departments.*'), 'visible' => $user->canAccessModule('admin'), 'badge' => null],
                ],
                default => [
                    ['label' => 'Overview', 'route' => route('dashboard'), 'active' => request()->routeIs('dashboard'), 'visible' => true, 'badge' => null],
                    ['label' => 'Finance', 'route' => route('analytics.finance'), 'active' => request()->routeIs('analytics.finance'), 'visible' => $user->canViewReports(), 'badge' => null],
                    ['label' => 'Workload', 'route' => route('analytics.workload'), 'active' => request()->routeIs('analytics.workload'), 'visible' => $user->canViewReports(), 'badge' => null],
                    ['label' => 'Pipeline', 'route' => route('analytics.pipeline'), 'active' => request()->routeIs('analytics.pipeline'), 'visible' => $user->canViewReports(), 'badge' => null],
                    ['label' => 'Notifications', 'route' => route('notifications.index'), 'active' => request()->routeIs('notifications.*'), 'visible' => true, 'badge' => $unreadCrmNotifications ?: null],
                ],
            };
        @endphp

        <header class="global-header" aria-label="Application header">
            <div class="global-header-inner">
                <a href="{{ route('dashboard') }}" class="global-brand">
                    <span class="global-logo">
                        @if(file_exists(public_path('images/app-logo.png')))
                            <img src="{{ asset('images/app-logo.png') }}" alt="Company logo">
                        @else
                            <span>OC</span>
                        @endif
                    </span>
                    <span class="global-brand-copy">
                        <strong>Datamatics Eswatini</strong>
                        <small>Business Operations Portal</small>
                    </span>
                </a>

                <div class="global-actions">
                    <a class="global-icon-button" href="{{ route('notifications.index') }}" aria-label="Notifications">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                            <path d="M10 21h4" />
                        </svg>
                        @if($unreadCrmNotifications)
                            <span class="global-badge">{{ $unreadCrmNotifications }}</span>
                        @endif
                    </a>

                    <button class="global-icon-button" type="button" data-theme-toggle aria-label="Dark mode" aria-pressed="false" title="Switch to dark mode">
                        <svg viewBox="0 0 24 24" aria-hidden="true" data-theme-icon-dark>
                            <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z" />
                        </svg>
                        <svg viewBox="0 0 24 24" aria-hidden="true" data-theme-icon-light style="display:none">
                            <circle cx="12" cy="12" r="4" />
                            <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
                        </svg>
                    </button>

                    <button class="global-icon-button" type="button" data-assistant-toggle aria-label="Ask MIS">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 3v3" />
                            <path d="M8 3h8" />
                            <path d="M6 8h12a3 3 0 0 1 3 3v5a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4v-5a3 3 0 0 1 3-3Z" />
                            <path d="M8.5 13h.01M15.5 13h.01" />
                            <path d="M9 17h6" />
                        </svg>
                    </button>

                    <a class="global-user" href="{{ route('user-profile.index') }}">
                        <strong>{{ $user->name }}</strong>
                        <span>
                            {{ \App\Models\User::ROLES[$user->role] ?? $user->role }}
                            @if($user->department)
                                | {{ $user->department->name }}
                            @endif
                        </span>
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn-secondary" type="submit">Log out</button>
                    </form>
                </div>
            </div>
        </header>

        <div class="app-frame">
            <aside class="app-sidebar" aria-label="CRM modules">
                <div class="sidebar-head">
                    <span class="sidebar-nav-title">Navigation</span>

                    <button class="sidebar-toggle" type="button" data-sidebar-toggle aria-controls="crm-primary-modules" aria-label="Collapse sidebar" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M15 6l-6 6 6 6" />
                        </svg>
                    </button>
                </div>

                <div class="sidebar-section-label">Modules</div>

                <nav class="module-nav" id="crm-primary-modules" aria-label="Primary modules">
                    @php
                        $railItems = collect($moduleNav)->filter(fn ($item) => $item['visible'])->values();
                        // Only draw a section heading when the signed-in user can
                        // actually see something inside that section.
                        $sectionIsVisible = fn ($section) => $railItems->contains(fn ($item) => ($item['section'] ?? null) === $section);
                    @endphp
                    @foreach($railItems as $moduleItem)
                        @if(($moduleItem['section'] ?? null) !== null && ($loop->first || ($railItems[$loop->index - 1]['section'] ?? null) !== $moduleItem['section']) && $sectionIsVisible($moduleItem['section']))
                            <p class="module-section-label" data-rail-group="{{ $moduleItem['section'] }}" style="--section-colour: {{ $sectionColours[$moduleItem['section']] ?? '#64748b' }}">
                                {{ $moduleItem['section'] }}
                            </p>
                        @endif
                            <a class="module-nav-link {{ $activeModule === $moduleItem['key'] ? 'module-nav-link-active' : '' }}" href="{{ $moduleItem['route'] }}" title="{{ $moduleItem['label'] }}"
                               aria-label="{{ $moduleItem['label'] }}" data-module="{{ $moduleItem['key'] }}" data-rail-group="{{ $moduleItem['section'] ?? 'Overview' }}"
                               @if($activeModule === $moduleItem['key']) aria-current="location" @endif
                               style="--section-colour: {{ $sectionColours[$moduleItem['section'] ?? ''] ?? '#64748b' }}">
                                <span class="module-icon">
                                    <x-sidebar-module-icon :name="$moduleItem['icon']" />
                                </span>
                                <span class="module-label">
                                    <strong>{{ $moduleItem['label'] }}</strong>
                                    <small>{{ $moduleItem['meta'] }}</small>
                                </span>
                                @if($moduleItem['badge'])
                                    <span class="nav-badge" aria-label="{{ $moduleItem['badge'] }} unread operations">{{ $moduleItem['badge'] }}</span>
                                @endif
                            </a>
                    @endforeach
                </nav>

                <div class="sidebar-footer">
                    <span class="sidebar-footer-label">Signed in</span>
                    <strong><a class="link" href="{{ route('user-profile.index') }}">{{ $user->name }}</a></strong>
                    <small>
                        {{ \App\Models\User::ROLES[$user->role] ?? $user->role }}
                        @if($user->department)
                            | {{ $user->department->name }}
                        @endif
                    </small>
                </div>
            </aside>

            <div class="app-main">
                <header class="module-header">
                    @if($activeModule !== 'dashboard')
                        <div class="module-header-top">
                            <div class="module-heading">
                                <span>{{ $activeModuleMeta['label'] ?? 'Workspace' }}</span>
                                <strong>{{ $activeModuleMeta['meta'] ?? 'Datamatics Eswatini' }}</strong>
                            </div>
                        </div>
                    @endif

                    <nav class="module-subnav" aria-label="{{ $activeModule === 'dashboard' ? 'Dashboard navigation' : 'Module navigation' }}">
                        @foreach($subNavItems as $item)
                            @if($item['visible'])
                                <a class="subnav-link {{ $item['active'] ? 'subnav-link-active' : '' }}" href="{{ $item['route'] }}" @if($item['active']) aria-current="page" @endif>
                                    {{ $item['label'] }}
                                    @if($item['badge'])
                                        <span class="nav-badge" aria-label="{{ $item['badge'] }} unread">{{ $item['badge'] }}</span>
                                    @endif
                                </a>
                            @endif
                        @endforeach
                    </nav>
                </header>

                <main class="app-content">
                    @foreach (['success' => 'border-sky-200 bg-sky-50 text-sky-900', 'warning' => 'border-amber-200 bg-amber-50 text-amber-800'] as $key => $classes)
                        @if(session($key))
                            <div class="flash-message mb-4 rounded-md border px-4 py-3 text-sm {{ $classes }}" data-auto-dismiss>{{ session($key) }}</div>
                        @endif
                    @endforeach

                    @if($errors->any())
                        <div class="flash-message mb-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" data-auto-dismiss>
                            {{ $errors->first() }}
                        </div>
                    @endif

                    @yield('content')
                </main>
            </div>
        </div>

        @include('components.assistant-drawer')
    @else
        <main class="app-container py-8">
            @foreach (['success' => 'border-sky-200 bg-sky-50 text-sky-900', 'warning' => 'border-amber-200 bg-amber-50 text-amber-800'] as $key => $classes)
                @if(session($key))
                    <div class="flash-message mb-4 rounded-md border px-4 py-3 text-sm {{ $classes }}" data-auto-dismiss>{{ session($key) }}</div>
                @endif
            @endforeach

            @if($errors->any())
                <div class="flash-message mb-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" data-auto-dismiss>
                    {{ $errors->first() }}
                </div>
            @endif

            @yield('content')
        </main>
    @endif

    <script>
        // Keep the sidebar where the user left it when a module is opened:
        // a full page load would otherwise scroll the module list back to the top.
        (function () {
            var nav = document.querySelector('.module-nav');
            if (!nav) return;

            var KEY = 'crm.sidebar.scroll';
            var saved = window.sessionStorage.getItem(KEY);

            if (saved !== null) {
                nav.scrollTop = parseInt(saved, 10) || 0;
            }

            nav.addEventListener('scroll', function () {
                window.sessionStorage.setItem(KEY, nav.scrollTop);
            }, { passive: true });
        })();
    </script>
</body>
</html>
