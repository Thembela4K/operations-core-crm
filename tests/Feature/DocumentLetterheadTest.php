<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LedgerEntry;
use App\Services\FinanceRecordPdfService;
use App\Services\SimplePdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentLetterheadTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_supplied_letterhead_is_embedded_in_formatted_and_simple_pdfs(): void
    {
        $image = public_path('images/document-letterhead.png');
        $html = view('documents.partials.letterhead')->render();

        $this->assertStringContainsString(base64_encode(file_get_contents($image)), $html);
        [$width, $height] = getimagesize($image);
        $pdf = app(SimplePdfService::class)->fromLines(['Receipt reference TEST-001', 'Customer: Example'], 'Test receipt');
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertMatchesRegularExpression('/\/Width\s+'.$width.'\b/', $pdf);
        $this->assertMatchesRegularExpression('/\/Height\s+'.$height.'\b/', $pdf);
    }

    public function test_branded_current_ledger_pdf_does_not_replace_the_old_attachment(): void
    {
        Storage::fake('local');
        $entry = LedgerEntry::query()->create([
            'type' => LedgerEntry::TYPE_DEBTOR, 'name' => 'Example debtor', 'reference' => 'OLD-1',
            'amount' => 100, 'proposed' => 0, 'balance' => 100, 'entry_date' => today(),
        ]);
        $path = 'documents/record-pdfs/LedgerEntry/'.$entry->id.'/old.pdf';
        $bytes = '%PDF- old immutable attachment';
        Storage::disk('local')->put($path, $bytes);
        $old = new Document([
            'category' => Document::CATEGORY_FINANCE_RECORD, 'title' => 'Old PDF',
            'tags' => 'finance-record:old', 'is_generated' => true, 'original_name' => 'old.pdf',
            'stored_name' => 'old.pdf', 'mime_type' => 'application/pdf', 'size' => strlen($bytes), 'path' => $path,
        ]);
        $old->documentable()->associate($entry);
        $old->save();

        $pdfs = app(FinanceRecordPdfService::class);
        $current = $pdfs->get($entry);
        $this->assertNotSame($old->id, $current->id);
        $this->assertSame($current->id, $pdfs->get($entry)->id);
        $this->assertStringContainsString('/Subtype /Image', Storage::disk('local')->get($current->path));
        $this->assertSame($bytes, Storage::disk('local')->get($old->path));
    }
}
