<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $title }} · NodeAevor</title>
        <link rel="stylesheet" href="/nodeaevor/branding/tokens.css?v=4">
        <link rel="stylesheet" href="/nodeaevor/shell.css?v=7">
        <link rel="stylesheet" href="/nodeaevor/surfaces.css?v=2">
        <script src="/nodeaevor/preferences.js?v=2"></script>
    </head>
    <body class="na-error">
        <main class="na-work-page">
            <header class="na-page-banner">
                <p class="na-error-code">{{ $code }}</p>
                <h1>{{ $title }}</h1>
                <p>{{ $message }}</p>
                <a class="na-button" href="/">Return to workspace</a>
            </header>
        </main>
    </body>
</html>
