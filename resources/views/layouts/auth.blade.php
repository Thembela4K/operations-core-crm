<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in | Datamatics Eswatini</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        (function () {
            var stored = localStorage.getItem('crm.theme');
            if (stored) { document.documentElement.setAttribute('data-theme', stored); }
        })();
    </script>
</head>
<body class="auth-body">
    @yield('content')
</body>
</html>
