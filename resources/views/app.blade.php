<!DOCTYPE html>
<html lang="pl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'Retro Board') }}</title>
        <script>
            window.reverbConfig = {{ Js::from([
                'key' => config('broadcasting.connections.reverb.key'),
                ...config('broadcasting.connections.reverb.client'),
            ]) }};
        </script>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
