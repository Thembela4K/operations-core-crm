<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 12mm 14mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #171717; }
        h1 { margin: 0 0 12pt; font-size: 15pt; }
        .line { white-space: pre-line; overflow-wrap: break-word; margin: 0 0 4pt; }
    </style>
</head>
<body>
    @include('documents.partials.letterhead', ['pdfMode' => true])
    <h1>{{ $title }}</h1>
    @foreach($lines as $line)
        <p class="line">{{ $line === '' ? "\u{00A0}" : $line }}</p>
    @endforeach
</body>
</html>
