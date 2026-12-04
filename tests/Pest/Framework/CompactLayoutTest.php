<?php

use Illuminate\Support\Facades\File;

/**
 * OP#642: the layout picks the mobile menu by height as well as width, so a phone in landscape
 * (wide, but short) gets it instead of the desktop rail. There is no browser in the test suite to
 * resize, so this guards the two halves that make it work: the variants in resources/css/app.css
 * and the layout using them instead of the width-only md: breakpoint.
 */
it('defines compact and roomy as exact complements of each other', function (): void {
    $css = File::get(resource_path('css/app.css'));

    expect($css)
        ->toContain('@custom-variant compact (@media (width < 48rem) or (height < 32rem));')
        ->toContain('@custom-variant roomy (@media (width >= 48rem) and (height >= 32rem));');
});

it('switches rail, hamburger and off-canvas menu on the compact/roomy variants', function (): void {
    $this->actingAs(budgetManager());

    $html = $this->get(route('budget-plan.index'))->assertOk()->getContent();

    expect($html)
        // desktop rail only where there is room for it
        ->toContain('class="hidden w-28 bg-indigo-700 overflow-y-auto roomy:block"')
        // off-canvas menu and its hamburger everywhere else, phones in landscape included
        ->toContain('class="relative z-20 roomy:hidden"')
        ->toMatch('/<button @click="mobileMenu = true"[^>]*roomy:hidden/')
        ->toContain('h-16 compact:h-12')
        ->not->toMatch('/<button @click="mobileMenu = true"[^>]*md:hidden/');
});
