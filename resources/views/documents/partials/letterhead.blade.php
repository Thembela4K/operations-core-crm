@php
    // Print is on white paper: embed the opaque copy to avoid allocating a PDF alpha mask.
    $forPdf = $pdfMode ?? false;
    $letterhead = public_path($forPdf ? 'images/document-letterhead-print.jpg' : 'images/document-letterhead.png');
    $letterheadMime = $forPdf ? 'image/jpeg' : 'image/png';
@endphp
@if(is_file($letterhead))
    <img data-document-letterhead src="data:{{ $letterheadMime }};base64,{{ base64_encode(file_get_contents($letterhead)) }}"
         class="doc-letterhead" alt="Datamatics Eswatini letterhead"
         style="display:block; width:100%; max-width:100%; height:{{ $letterheadHeight ?? 'auto' }}; margin:0; padding:0; background:#fff;">
@endif
