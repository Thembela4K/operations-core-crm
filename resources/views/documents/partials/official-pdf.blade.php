<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #171717; }
        h1 { margin: 0 0 12pt; font-size: 15pt; }
        .line { white-space: pre-line; overflow-wrap: break-word; margin: 0 0 4pt; }
    
        /* Full-bleed letterhead, then padded content below it. */
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 8mm 12mm 12mm; }
    </style>
</head>
<body>
    @include('documents.partials.letterhead')
    <div class="print-page">

    @include('documents.partials.letterhead', ['pdfMode' => true])
    <h1>{{ $title }}</h1>
    @foreach($lines as $line)
        <p class="line">{{ $line === '' ? "\u{00A0}" : $line }}</p>
    @endforeach
    </div>
</body>
</html>
