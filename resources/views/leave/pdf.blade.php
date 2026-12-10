<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Leave Application &mdash; {{ $leave->user->name }}</title>
    <style>@page { margin: 0; } body { margin: 0; }
    </style>
</head>
<body>

    @include('leave.partials.datf025', ['leave' => $leave, 'pdfMode' => true])
</body>
</html>
