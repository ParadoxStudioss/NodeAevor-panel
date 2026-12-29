<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $title }} · NodeAevor</title>
        <link rel="stylesheet" href="/nodeaevor/branding/tokens.css?v=4">
        <link rel="stylesheet" href="/nodeaevor/shell.css?v=8">
        <link rel="stylesheet" href="/nodeaevor/surfaces.css?v=2">
        <link rel="stylesheet" href="/nodeaevor/outcomes.css?v=1">
        <script src="/nodeaevor/preferences.js?v=4"></script>
    </head>
    <body class="na-error">
        <main class="na-outcome-wrap">
            <section class="na-outcome"><div>
                <span>{{ $code }}</span>
                <h1>{{ $title }}</h1>
                <p>{{ $message }}</p>
                </div><div class="na-outcome-actions"><a href="/">Return to workspace</a>
            </div></section>
        </main>
    </body>
</html>
