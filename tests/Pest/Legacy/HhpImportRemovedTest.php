<?php

use framework\render\HTMLPageRenderer;
use framework\Singleton;

/**
 * The legacy CSV import of a Haushaltsplan is gone (OP#666): saving it had been switched off
 * since the legacy budget tables became views (plans are created in the new module), and its
 * preview echoed the uploaded group names unescaped.
 */
beforeEach(function (): void {
    if (class_exists(Singleton::class, false)) {
        new ReflectionProperty(Singleton::class, 'instances')->setValue(null, []);
    }
    $this->actingAs(budgetManager());
});

// A legacy error page parks its handler in a static of HTMLPageRenderer. Real requests are separate
// processes, but here it would leak into the next legacy request and render that as a 404 too.
afterEach(function (): void {
    if (class_exists(HTMLPageRenderer::class, false)) {
        new ReflectionProperty(HTMLPageRenderer::class, 'errorHandler')->setValue(null, null);
    }
});

it('no longer offers the legacy budget plan import', function (): void {
    $this->get('/hhp')
        ->assertOk()
        ->assertDontSee('Neu Importieren');

    $this->get('/hhp/import')->assertNotFound();
});

it('answers an unknown legacy path with a 404, not a 500', function (): void {
    // the legacy error page used to choke on stack frames without a file, and the catch-all route
    // had no breadcrumb for the 404 page outside production
    $this->get('/hhp/gibt-es-nicht')->assertNotFound();
    $this->get('/projekt/1/gibt-es-nicht')->assertNotFound();
});
