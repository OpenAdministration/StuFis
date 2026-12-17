<?php

namespace Tests\Pest\Accounting;

use booking\konto\FintsController;

/**
 * Collects the actions of every FinTS route in the legacy routing config — the `credentials`
 * subtree and everything below it, which all inherit the `fints` controller.
 *
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function fintsRouteActions(array $node, bool $inFints = false): array
{
    $inFints = $inFints || ($node['controller'] ?? null) === 'fints';
    $actions = $inFints && isset($node['action']) ? [$node['action']] : [];
    foreach ($node['children'] ?? [] as $child) {
        $actions = [...$actions, ...fintsRouteActions($child, $inFints)];
    }

    return $actions;
}

/**
 * OP#618: a declared route without a matching controller method only ever answers 404
 * (Renderer::render() maps `foo-bar` to `actionFooBar`). The former `change-password` route was
 * such a dead end — the bank PIN is never stored, so there is nothing to change — and was removed.
 */
it('has a controller method behind every FinTS route', function (): void {
    // the routing config reads the legacy constants (DEV) — booted exactly as LegacyController does
    require_once base_path('legacy/lib/inc.all.php');
    $actions = array_unique(fintsRouteActions(include base_path('legacy/config/config.routing.php')));

    expect($actions)->not->toBeEmpty()->not->toContain('change-password');

    foreach ($actions as $action) {
        $method = 'action'.str_replace('-', '', ucwords($action, '-'));
        expect(method_exists(FintsController::class, $method))->toBeTrue("route action '$action' has no $method()");
    }
});
