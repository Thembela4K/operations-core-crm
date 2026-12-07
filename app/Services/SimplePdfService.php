<?php

namespace App\Services;

class SimplePdfService
{
    public function __construct(private readonly FinanceRecordPdfService $renderer)
    {
    }

    /** @param array<int, string> $lines */
    public function fromLines(array $lines, string $title = 'Datamatics Eswatini Document'): string
    {
        $html = view('documents.partials.official-pdf', compact('lines', 'title'))->render();

        return $this->renderer->renderHtml($html);
    }
}
