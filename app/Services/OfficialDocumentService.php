<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Requisition;
use App\Models\SalesQuotation;
use App\Services\Assistant\DocumentTextExtractor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OfficialDocumentService
{
    public function __construct(private readonly SimplePdfService $pdf)
    {
    }

    public function salesQuotation(SalesQuotation $quotation): Document
    {
        $quotation->load(['client', 'items', 'department']);
        $lines = [
            'Sales Quotation: '.$quotation->quotation_number,
            'Client: '.$quotation->client->name,
            'Department: '.($quotation->department?->name ?: 'Unassigned'),
            'Issue Date: '.$quotation->issue_date?->toDateString(),
            'Valid Until: '.$quotation->valid_until?->toDateString(),
            '',
            'Items',
        ];

        foreach ($quotation->items as $item) {
            $lines[] = $item->position.'. '.$item->description.' | Qty '.$item->quantity.' | Unit E'.$item->unit_price.' | Total E'.$item->line_total;
        }

        array_push($lines, '', 'Subtotal: E'.$quotation->subtotal, 'VAT 15%: E'.$quotation->vat_total, 'Total: E'.$quotation->total, '', (string) $quotation->terms);

        return $this->store($quotation, $quotation->quotation_number.'.pdf', $lines, 'Sales quotation PDF');
    }

    public function invoice(Invoice $invoice): Document
    {
        return app(FinanceRecordPdfService::class)->get($invoice, refresh: true);
    }

    /** The text lines that make up a payment receipt. */
    public function paymentLines(Payment $payment): array
    {
        $payment->load(['invoice.client', 'recorder']);
        $invoice = $payment->invoice;

        return [
            'Receipt: '.$payment->payment_number,
            'Invoice: '.$invoice->invoice_number,
            'Client: '.$invoice->client->name,
            'Client TIN: '.($invoice->client->tin_number ?: 'Not recorded'),
            'Payment Date: '.$payment->payment_date?->toDateString(),
            'Method: '.$payment->method,
            'Reference: '.($payment->reference ?: 'None'),
            'Amount: E'.$payment->amount,
            'Recorded By: '.($payment->recorder?->name ?: 'System'),
            '',
            (string) $payment->notes,
        ];
    }

    public function payment(Payment $payment): Document
    {
        return $this->store($payment, $payment->payment_number.'.pdf', $this->paymentLines($payment), 'Payment receipt PDF', Document::CATEGORY_RECEIPT);
    }

    public function requisition(Requisition $requisition): Document
    {
        $requisition->load(['department', 'requester', 'approver', 'releaser', 'items']);
        $lines = [
            'Requisition: '.$requisition->requisition_number,
            'Title: '.$requisition->title,
            'Department: '.($requisition->department?->name ?: 'Unassigned'),
            'Requested By: '.($requisition->requester?->name ?: 'Unknown'),
            'Status: '.$requisition->status,
            'Needed By: '.$requisition->needed_by?->toDateString(),
            '',
            'Purpose',
            (string) $requisition->purpose,
            '',
            'Items',
        ];

        foreach ($requisition->items as $item) {
            $lines[] = $item->position.'. '.$item->description.' | '.$item->payment_type.' | Qty '.$item->quantity.' | Total E'.$item->estimated_total;
        }

        array_push($lines, '', 'Bank Total: E'.$requisition->bank_total, 'Cash Total: E'.$requisition->cash_total, 'Other Total: E'.$requisition->other_total, 'Estimated Total: E'.$requisition->estimated_total);

        return $this->store($requisition, $requisition->requisition_number.'.pdf', $lines, 'Requisition PDF');
    }

    public function response(Document $document): StreamedResponse
    {
        return Storage::disk($document->category === Document::CATEGORY_FINANCE_RECORD ? 'local' : config('filesystems.default'))
            ->download($document->path, $document->original_name, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    private function store(Model $record, string $name, array $lines, string $title, string $category = Document::CATEGORY_GENERATED_PDF): Document
    {
        $bytes = $this->pdf->fromLines($lines, $title);
        // A fresh export must never replace the bytes of an existing attachment.
        $path = 'documents/generated/'.class_basename($record).'/'.$record->getKey().'/'.hash('sha256', $bytes).'.pdf';
        if (! Storage::put($path, $bytes)) {
            throw new \RuntimeException('Could not store the generated PDF.');
        }

        $document = $record->documents()->create([
            'category' => $category,
            'title' => $title,
            'tags' => 'generated,pdf,official',
            'is_generated' => true,
            'original_name' => $name,
            'stored_name' => basename($path),
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => strlen($bytes),
            'uploaded_by' => auth()->id(),
        ]);

        app(DocumentTextExtractor::class)->index($document, implode("\n", $lines));

        return $document;
    }
}
