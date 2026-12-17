<?php

/**
 * Baseline browser security headers (App\Http\Middleware\SecurityHeaders) and the CSP's
 * frame-ancestors on both the strict and the legacy policy.
 */
it('sends the baseline security headers', function (): void {
    $this->get(route('changelog'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('pins HTTPS only on secure requests', function (): void {
    $this->get('https://localhost/changelog')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('forbids cross-origin framing in the strict and the legacy CSP', function (string $url): void {
    $this->actingAs(budgetManager());

    expect($this->get($url)->headers->get('Content-Security-Policy'))
        ->toContain("frame-ancestors 'self'");
})->with(['strict' => '/plan', 'legacy' => '/konto']);
