<?php

namespace App\Services\Assistant;

use App\Models\CrmTask;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Requisition;
use App\Models\SalesQuotation;
use App\Models\Submission;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use App\Services\DepartmentAccess;

class AssistantAccessService
{
    public function canAccessSection(User $user, string $section): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if (in_array($section, ['sales_quotations', 'job_cards', 'job_cards_ready_for_invoice', 'delivery_notes'], true)) {
            return DepartmentAccess::canViewSalesDocuments($user);
        }

        $module = match ($section) {
            'invoices', 'unpaid_invoices', 'payments', 'expenses' => 'finance',
            'tender_proposals', 'quotation_requests', 'requisitions', 'submissions' => 'operations',
            'pending_approvals' => 'approvals',
            'clients', 'suppliers', 'documents', 'reports', 'approvals' => $section,
            'unread_notifications', 'notifications', 'dashboard', 'tasks', 'attendance' => null,
            default => false,
        };

        return $module !== false && ($module === null || $user->canAccessModule($module));
    }

    public function canAccessDocument(User $user, Document $document): bool
    {
        if ($document->category === Document::CATEGORY_FINANCE_RECORD || ! $this->canAccessSection($user, 'documents')) {
            return false;
        }

        if ($document->is_company_document) {
            return true;
        }

        $record = $document->documentable;

        return $record instanceof Model && $this->canAccessRecord($user, $record);
    }

    public function canAccessRecord(User $user, Model $record): bool
    {
        $section = match (true) {
            $record instanceof CrmTask => 'tasks',
            $record instanceof SalesQuotation => 'sales_quotations',
            $record instanceof Invoice => 'invoices',
            $record instanceof Payment => 'payments',
            $record instanceof Requisition => 'requisitions',
            $record instanceof Expense => 'expenses',
            $record instanceof Submission => 'submissions',
            $record instanceof TenderProposal => 'tender_proposals',
            $record instanceof Quotation => 'quotation_requests',
            default => null,
        };
        if ($section === null || ! $this->canAccessSection($user, $section)) {
            return false;
        }

        if ($record instanceof CrmTask) {
            return $user->canViewReports()
                || $record->department_id === $user->department_id
                || $record->assigned_to === $user->id
                || $record->created_by === $user->id;
        }

        if ($record instanceof SalesQuotation || $record instanceof Invoice) {
            return $user->canViewReports() || $record->department_id === $user->department_id;
        }

        if ($record instanceof Payment) {
            return $user->canViewReports() || $user->canManageFinance();
        }

        if ($record instanceof Requisition) {
            return $user->canViewRequisitions() || $record->department_id === $user->department_id;
        }

        if ($record instanceof Expense) {
            return $user->canViewReports() || $user->canManageFinance();
        }

        if ($record instanceof Submission) {
            return $user->canReviewSubmissions()
                || $user->canManage()
                || $record->department_id === $user->department_id;
        }

        if ($record instanceof TenderProposal || $record instanceof Quotation) {
            return $user->canViewPortfolio()
                || $record->assignments()->where('department_id', $user->department_id)->exists();
        }

        return false;
    }
}
