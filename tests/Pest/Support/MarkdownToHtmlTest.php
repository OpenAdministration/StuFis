<?php

namespace Tests\Pest\Support;

/*
 * markdownToHtml() (the changelog page) renders with allow_unsafe_links off, so a javascript: or
 * data: link in Markdown never becomes a clickable href (OP#666).
 */

it('drops unsafe link targets', function (string $markdown): void {
    $html = (string) markdownToHtml($markdown);

    expect($html)->toContain('Klick')
        ->not->toContain('javascript:')
        ->not->toContain('data:text/html');
})->with([
    'javascript link' => '[Klick](javascript:alert(1))',
    'data link' => '[Klick](data:text/html;base64,PHNjcmlwdD4=)',
]);

it('keeps normal links', function (): void {
    expect((string) markdownToHtml('[Klick](https://example.org)'))->toContain('href="https://example.org"');
});
