{{--
    Maintenance / "Dienst nicht verfügbar" screen.

    `artisan down --render=errors::503` (see bin/stufis-update) renders this view ONCE,
    at the moment the instance goes down, and stores the resulting HTML in the down
    file. storage/framework/maintenance.php then echoes that string from
    public/index.php *before* the Composer autoloader - so it keeps working while the
    update replaces vendor/, migrates the database and rebuilds the caches, when the
    app itself cannot boot at all.

    That is why this page must be completely self-contained:
      - no @vite: `npm run build` rehashes the asset names mid-update, so a <link> to
        the stylesheet would 404. The built CSS is inlined below instead.
      - no routes, no Auth, no session, no Livewire/Flux, no request data: it is
        rendered from the CLI and then served to everybody, unchanged.
    Inline <style> is fine here: index.php exits before any middleware runs, so the
    CSP header is never sent for this response.

    One consequence of inlining: the stylesheet is the one the *previous* release built,
    because `npm run build` only runs later in the update. Tailwind generates utilities on
    demand, so a class that nothing but this page uses simply would not be in there yet -
    the page would be shown unstyled exactly once, during the update that ships it. Only
    use utilities that already appear elsewhere in resources/views; MaintenancePageTest
    fails on classes that are unique to this page.

    It doubles as the regular 503 error view, which is why it is not called
    "maintenance" - Laravel's exception handler picks up errors::503 on its own.
--}}
@php
    // Inline the built stylesheet so the page survives `npm run build` swapping the
    // hashed filenames. Falls back to a plain @vite tag when nothing is built yet
    // (local dev, fresh checkout) - there is no update running in that case anyway.
    $inlineCss = rescue(fn () => Vite::content('resources/css/app.css'), null, report: false);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-gray-50">
<head>
    <title>{{ __('errors.503.title') }} - StuFiS</title>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <link rel="icon" href="/img/logo.svg">
    @if ($inlineCss)
        <style>{!! $inlineCss !!}</style>
    @else
        @vite('resources/css/app.css')
    @endif
</head>
<body class="min-h-screen bg-gray-50">
    <main class="mx-auto w-full max-w-7xl px-6 pb-16 pt-10 sm:pb-24 lg:px-8">
        <div class="mx-auto mt-16 max-w-2xl text-center sm:mt-20">
            <x-logo class="mx-auto h-16 w-auto"/>
            <p class="mt-8 text-base font-semibold leading-8 text-indigo-600">503</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-gray-900 sm:text-5xl">{{ __('errors.503.title') }}</h1>
            <p class="mt-4 text-base leading-7 text-gray-600 sm:mt-6 sm:text-lg sm:leading-8">{{ __('errors.503.subtitle') }}</p>
            <p class="mt-4 text-sm leading-6 text-gray-500">{{ __('errors.503.retry') }}</p>
        </div>
        <x-error-links :actions="false"/>
    </main>
</body>
</html>
