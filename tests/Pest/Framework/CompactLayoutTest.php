<?php

use App\Models\BudgetPlan;
use App\States\BudgetPlan\Active;
use App\States\BudgetPlan\Draft;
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
        // less padding and spacing, and a short "+ Projekt" on short/narrow screens
        ->toContain('py-8 compact:px-3 compact:py-4')
        ->toContain('mx-3 sm:mx-5 compact:mx-2')
        ->toContain('<span class="compact:hidden">')
        ->toContain('<span class="hidden compact:inline-flex">')
        ->toContain(__('general.new-project-button-short'))
        ->not->toMatch('/<button @click="mobileMenu = true"[^>]*md:hidden/');
});

it('keeps the breadcrumb trail on one line and shows only Home and the last two crumbs on compact screens', function (): void {
    $this->actingAs(budgetManager());
    $plan = BudgetPlan::factory()->create(['state' => Active::class]);
    $amendment = BudgetPlan::create([
        'state' => Draft::class,
        'fiscal_year_id' => $plan->fiscal_year_id,
        'parent_plan_id' => $plan->id,
    ]);

    $html = $this->get(route('budget-plan.amendment.edit', ['plan_id' => $plan->id, 'amendment_id' => $amendment->id]))
        ->assertOk()
        ->getContent();

    // Home > Haushaltsplan > plan > amendment > edit: the two crumbs after Home are compact:hidden
    preg_match_all('/data-flux-breadcrumbs-item/', $html, $items);
    preg_match_all('/class="[^"]*compact:hidden[^"]*" data-flux-breadcrumbs-item/', $html, $hidden);
    expect(count($items[0]))->toBe(5)
        ->and(count($hidden[0]))->toBe(2)
        // every text crumb is a single, truncated line with the full text as tooltip
        ->and(substr_count($html, '<span class="block max-w-48 truncate" title="'))->toBe(4);
});
