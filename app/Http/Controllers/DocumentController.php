<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\CrmTask;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Requisition;
use App\Models\SalesQuotation;
use App\Models\Submission;
use App\Models\TenderProposal;
use App\Services\Assistant\DocumentTextExtractor;
use App\Services\AuditLogService;
use App\Services\DepartmentAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->string('tab')->toString() === 'company' ? 'company' : 'attachments';

        $query = Document::query()
            ->visibleTo($request->user())
            ->with(['uploader', 'documentable', 'textIndex'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('original_name', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('tags', 'like', "%{$search}%")
                        ->orWhereHas('textIndex', fn ($text) => $text->where('content', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('date_from')->toDateString()))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('date_to')->toDateString()));

        if ($tab === 'company') {
            $documents = $query
                ->where('is_company_document', true)
                ->when($request->filled('category'), fn ($inner) => $inner->where('category', $request->string('category')))
                ->latest()
                ->paginate(15)
                ->withQueryString();
        } else {
            $documents = $query
                ->where('is_company_document', false)
                ->when(! DepartmentAccess::canViewSalesDocuments($request->user()), function ($inner): void {
                    $inner->where('documentable_type', '!=', (new SalesQuotation)->getMorphClass());
                })
                ->when($request->filled('category'), fn ($inner) => $inner->where('category', $request->string('category')))
                ->when($request->filled('module'), fn ($inner) => $this->applyModuleFilter($inner, $request->string('module')->toString()))
                ->when($request->filled('linked_type'), fn ($inner) => $this->applyLinkedTypeFilter($inner, $request->string('linked_type')->toString()))
                ->latest()
                ->paginate(15)
                ->withQueryString();

            // Attachments additionally require access to their parent record.
            $documents->getCollection()->transform(function (Document $document) use ($request): ?Document {
                try {
                    $this->authorizeRecordAccess($request, $document->documentable);

                    return $document;
                } catch (\Throwable) {
                    return null;
                }
            });

            $documents->setCollection($documents->getCollection()->filter()->values());
        }

        return view('documents.index', [
            'documents' => $documents,
            'tab' => $tab,
            'categories' => $tab === 'company' ? Document::COMPANY_CATEGORIES : Document::CATEGORIES,
            'modules' => $this->documentModules(),
            'linkedTypes' => [
                'tender_proposal' => 'Tender Proposal Submissions',
                'quotation_request' => 'Quotation Request Submissions',
            ],
            'canManageCompany' => $request->user()->canManageCompanyDocuments(),
        ]);
    }

    /**
     * Company documents (trading licences, registrations, policies) are
     * uploaded only by the business admin and directors.
     */
    public function storeCompany(Request $request, AuditLogService $audit, DocumentTextExtractor $textExtractor): RedirectResponse
    {
        if (! $request->user()->canManageCompanyDocuments()) {
            abort(403);
        }

        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Document::COMPANY_CATEGORIES))],
            'title' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:255'],
            'document' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('document');
        $path = $file->store('documents/company');

        $document = Document::query()->create([
            'category' => $data['category'],
            'title' => $data['title'] ?? null,
            'tags' => $data['tags'] ?? null,
            'is_company_document' => true,
            'original_name' => $file->getClientOriginalName(),
            'stored_name' => basename($path),
            'path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        $textExtractor->index($document);
        $audit->record('document_uploaded', $document, "Company document {$document->original_name} uploaded.");

        return redirect()
            ->route('documents.index', ['tab' => 'company'])
            ->with('success', 'Company document uploaded.');
    }

    public function store(Request $request, AuditLogService $audit, DocumentTextExtractor $textExtractor): RedirectResponse
    {
        $data = $request->validate([
            'module' => ['required', 'in:tender_proposal,quotation,submission,expense,requisition,task,project,claim,sales_quotation,invoice,payment'],
            'record_id' => ['required', 'integer'],
            'category' => ['nullable', Rule::in(array_keys(Document::CATEGORIES))],
            'title' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:255'],
            'document' => ['required', 'file', 'max:10240'],
        ]);

        $record = $this->resolveRecord($data['module'], (int) $data['record_id']);
        $this->authorizeRecordMutation($request, $record);

        $file = $request->file('document');
        $path = $file->store("documents/{$data['module']}/{$record->id}");

        $document = $record->documents()->create([
            'category' => $data['category'] ?? Document::CATEGORY_OTHER,
            'title' => $data['title'] ?? null,
            'tags' => $data['tags'] ?? null,
            'original_name' => $file->getClientOriginalName(),
            'stored_name' => basename($path),
            'path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
        $textExtractor->index($document);
        $audit->record('document_uploaded', $document, "Document {$document->original_name} uploaded.");

        return back()->with('success', 'Document uploaded.');
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        $document->load('documentable');
        $this->authorizeDocumentAccess($request, $document);
        abort_unless(Storage::exists($document->path), 404);

        return Storage::download($document->path, $document->original_name);
    }

    public function preview(Request $request, Document $document): StreamedResponse
    {
        $document->load('documentable');
        $this->authorizeDocumentAccess($request, $document);
        abort_unless(Storage::exists($document->path), 404);

        abort_unless($document->isPreviewable(), 415);

        return Storage::response(
            $document->path,
            $document->original_name,
            ['Content-Type' => $document->mime_type],
            'inline',
        );
    }

    public function destroy(Request $request, Document $document, AuditLogService $audit): RedirectResponse
    {
        abort_if($document->category === Document::CATEGORY_FINANCE_RECORD, 404);

        $document->load('documentable');

        // Company documents may only be removed by their maintainers; record
        // attachments follow the parent record's permissions.
        if ($document->is_company_document) {
            if (! $request->user()->canManageCompanyDocuments()) {
                abort(403);
            }
        } else {
            $this->authorizeRecordMutation($request, $document->documentable);
        }

        Storage::delete($document->path);
        $audit->record('document_deleted', $document, "Document {$document->original_name} deleted.");
        $document->delete();

        return back()->with('success', 'Document deleted.');
    }

    /**
     * Company documents are readable by every signed-in employee; attachments
     * still require access to the record they belong to.
     */
    private function authorizeDocumentAccess(Request $request, Document $document): void
    {
        abort_if($document->category === Document::CATEGORY_FINANCE_RECORD, 404);

        if ($document->is_company_document) {
            return;
        }

        $this->authorizeRecordAccess($request, $document->documentable);
    }

    private function resolveRecord(string $module, int $id): TenderProposal|Quotation|Submission|Expense|Requisition|CrmTask|\App\Models\Project|\App\Models\Claim|SalesQuotation|Invoice|Payment
    {
        return match ($module) {
            'tender_proposal' => TenderProposal::query()->findOrFail($id),
            'submission' => Submission::query()->findOrFail($id),
            'expense' => Expense::query()->findOrFail($id),
            'requisition' => Requisition::query()->findOrFail($id),
            'task' => CrmTask::query()->findOrFail($id),
            'project' => \App\Models\Project::query()->findOrFail($id),
            'claim' => \App\Models\Claim::query()->findOrFail($id),
            'sales_quotation' => SalesQuotation::query()->findOrFail($id),
            'invoice' => Invoice::query()->findOrFail($id),
            'payment' => Payment::query()->findOrFail($id),
            default => Quotation::query()->findOrFail($id),
        };
    }

    private function applyModuleFilter($query, string $module): void
    {
        $type = match ($module) {
            'tender_proposal' => TenderProposal::class,
            'quotation_request' => Quotation::class,
            'submission' => Submission::class,
            'expense' => Expense::class,
            'requisition' => Requisition::class,
            'task' => CrmTask::class,
            'sales_quotation' => SalesQuotation::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            default => null,
        };

        if ($type) {
            $query->where('documentable_type', $type);
        }
    }

    private function applyLinkedTypeFilter($query, string $linkedType): void
    {
        $type = match ($linkedType) {
            'tender_proposal' => TenderProposal::class,
            'quotation_request' => Quotation::class,
            default => null,
        };

        if (! $type) {
            return;
        }

        $query->whereHasMorph('documentable', [Submission::class], fn ($submission) => $submission->where('submittable_type', $type));
    }

    private function documentModules(): array
    {
        return [
            'tender_proposal' => 'Tender Proposals',
            'quotation_request' => 'Quotation Requests',
            'submission' => 'Submissions',
            'requisition' => 'Requisitions',
            'task' => 'Tasks',
            'sales_quotation' => 'Sales Quotations',
            'invoice' => 'Invoices',
            'payment' => 'Payments',
            'expense' => 'Expenses',
        ];
    }

    private function authorizeRecordAccess(Request $request, ?Model $record): void
    {
        abort_unless($this->isSupportedAttachmentParent($record), 404);

        if ($record instanceof \App\Models\Claim) {
            abort_unless($record->canBeViewedBy($request->user()), 403);

            return;
        }

        if ($record instanceof CrmTask) {
            if ($request->user()->canViewReports() || $record->department_id === $request->user()->department_id || $record->assigned_to === $request->user()->id || $record->created_by === $request->user()->id) {
                return;
            }

            abort(403);
        }

        if ($record instanceof SalesQuotation) {
            abort_unless(DepartmentAccess::canViewSalesDocuments($request->user()), 403);

            if ($request->user()->canViewReports() || $record->department_id === $request->user()->department_id) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Invoice) {
            if ($request->user()->canViewReports() || $record->department_id === $request->user()->department_id) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Payment) {
            if ($request->user()->canViewReports() || $request->user()->canManageFinance()) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Requisition) {
            if ($request->user()->canViewRequisitions() || $record->department_id === $request->user()->department_id) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Expense) {
            if ($request->user()->canViewReports() || $request->user()->canManageFinance()) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Submission) {
            $this->authorizeSubmissionAccess($request, $record);

            return;
        }

        if ($request->user()->canViewPortfolio()) {
            return;
        }

        if (! $record->assignments()->where('department_id', $request->user()->department_id)->exists()) {
            abort(403);
        }
    }

    private function authorizeSubmissionAccess(Request $request, Submission $submission): void
    {
        if ($request->user()->canReviewSubmissions() || $request->user()->canManage()) {
            return;
        }

        if ($submission->department_id !== $request->user()->department_id) {
            abort(403);
        }
    }

    private function isSupportedAttachmentParent(?Model $record): bool
    {
        return $record instanceof TenderProposal || $record instanceof Quotation
            || $record instanceof Submission || $record instanceof Expense
            || $record instanceof Requisition || $record instanceof CrmTask
            || $record instanceof SalesQuotation || $record instanceof Invoice
            || $record instanceof Payment || $record instanceof \App\Models\Project || $record instanceof \App\Models\Claim;
    }

    private function authorizeRecordMutation(Request $request, ?Model $record): void
    {
        abort_unless($this->isSupportedAttachmentParent($record), 404);

        if ($record instanceof SalesQuotation) {
            abort_unless(DepartmentAccess::canViewSalesDocuments($request->user()), 403);
        }

        // Attaching a document is not editing the record. The Managing Director
        // may file papers without holding write access.
        if ($request->user()->isManagingDirector()) {
            return;
        }

        if ($record instanceof \App\Models\Claim) {
            abort_unless($record->canBeViewedBy($request->user()), 403);

            return;
        }

        if ($record instanceof \App\Models\Project) {
            if ($request->user()->canAdministerProjects() || $request->user()->canAccessModule('projects')) {
                return;
            }

            abort(403);
        }

        if ($record instanceof CrmTask) {
            if ($request->user()->canManage() || $record->department_id === $request->user()->department_id || $record->assigned_to === $request->user()->id || $record->created_by === $request->user()->id) {
                return;
            }

            abort(403);
        }

        if ($record instanceof SalesQuotation || $record instanceof Invoice || $record instanceof Payment) {
            if ($request->user()->canManageFinance()) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Requisition) {
            if ($request->user()->canAdministerRequisitions() || $record->department_id === $request->user()->department_id) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Expense) {
            if ($request->user()->canManageFinance()) {
                return;
            }

            abort(403);
        }

        if ($record instanceof Submission) {
            if ($request->user()->canManage() || $record->department_id === $request->user()->department_id) {
                return;
            }

            abort(403);
        }

        if ($request->user()->canManage()) {
            return;
        }

        if (! $record->assignments()->where('department_id', $request->user()->department_id)->exists()) {
            abort(403);
        }
    }
}
