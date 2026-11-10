<?php

use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Symfony\Component\Finder\Finder;

/**
 * Guards the maintenance screen that `bin/stufis-update` bakes into the down file.
 *
 * `artisan down --render=errors::503` renders resources/views/errors/503.blade.php once,
 * before the update starts, and storage/framework/maintenance.php echoes that frozen HTML
 * from public/index.php *before* the Composer autoloader. So while vendor/ is being
 * replaced, migrations run and the assets are rebuilt, nothing of the app is available to
 * that page - no Vite manifest, no routes, no session, no Livewire/Flux, no CSP nonce.
 *
 * Anything added to the page that needs one of those either throws at prerender time or,
 * worse, renders a page whose stylesheet 404s halfway through the deployment. Hence these
 * assertions on the rendered output rather than on the source.
 */
it('renders the 503 page as a self-contained document', function (): void {
    $html = view('errors.503')->render();

    // The built CSS has to be inlined: `npm run build` rehashes /build/assets/*.css
    // mid-update, so a <link> to it would 404 exactly when the page is needed.
    expect($html)->toContain('<style>')
        ->and($html)->not->toContain('/build/assets/')
        ->and($html)->toContain(__('errors.503.title'));

    // No client-side runtime - none of it can boot while the app is down.
    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('wire:')
        ->and($html)->not->toContain('x-data');

    // Every link must be absolute or point at a static file in public/ that no build
    // step touches; a route()-generated relative URL would go nowhere during an update.
    preg_match_all('/href="([^"]*)"/', $html, $matches);
    $external = array_filter($matches[1], static fn (string $href): bool => ! str_starts_with($href, '#'));

    expect($external)->not->toBeEmpty();

    foreach ($external as $href) {
        expect(str_starts_with($href, 'https://') || str_starts_with($href, 'http://') || str_starts_with($href, '/img/'))
            ->toBeTrue("href \"{$href}\" is not resolvable while the app is down");
    }
});

it('styles the 503 page only with utilities that other views already use', function (): void {
    // The page inlines the stylesheet built by the *previous* release - `npm run build`
    // does not run until later in the update. Tailwind only emits the utilities it finds
    // in the sources, so a class used nowhere but here is absent from that stylesheet and
    // the maintenance screen renders unstyled during the very update that ships it.
    $html = view('errors.503')->render();

    preg_match_all('/class="([^"]*)"/', explode('</style>', $html, 2)[1], $matches);

    $used = array_unique(array_merge(...array_map(static fn (string $attribute): array => preg_split('/\s+/', trim($attribute)) ?: [], $matches[1])));

    $elsewhere = '';

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        if ($file->getRelativePathname() !== 'errors/503.blade.php') {
            $elsewhere .= $file->getContents();
        }
    }

    $unique = array_values(array_filter(
        $used,
        static fn (string $class): bool => $class !== '' && ! str_contains($elsewhere, $class),
    ));

    expect($unique)->toBeEmpty();
});

it('resolves the 503 page under the view namespace the down command uses', function (): void {
    (new RegisterErrorViewPaths)();

    expect(view()->exists('errors::503'))->toBeTrue();
});

it('prerenders the maintenance page from every maintenance script', function (): void {
    $files = Finder::create()->files()->in(base_path('bin'))->name('stufis-*');

    $offenders = [];

    foreach ($files as $file) {
        foreach (explode("\n", $file->getContents()) as $line) {
            $line = trim($line);
            // Only real invocations - the scripts also mention the command in comments
            // and in the fleet runner's warnings.
            if (! str_contains($line, 'php artisan down')) {
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }

            if (! str_contains($line, '--render=errors::503')) {
                $offenders[] = $file->getFilename().': '.$line;
            }
        }
    }

    expect($offenders)->toBeEmpty();
});
