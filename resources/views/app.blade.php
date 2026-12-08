<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ env('APP_TITLE', 'WebUntis Sync-Hub') }}</title>
    <script>
        window.ATIW_CONFIG = {
            frontendMode: @json(env('APP_FRONTEND_MODE', 'webuntis')),
            appLogoUrl: @json(env('APP_LOGO_URL', '/logos/ATIW Sync Hub Logo.jpeg')),
            apiBaseUrl: @json(rtrim(url('/'), '/') . '/api/sync-hub')
        };
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app"></div>
</body>
</html>
