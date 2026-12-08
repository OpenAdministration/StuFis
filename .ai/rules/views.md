---
paths:
  - 'resources/views/**'
---

# Views

## Role checks via UserPolicy abilities
Check roles with `can('<kebab-ability>', User::class)` (e.g. `budget-officer`), which resolves to UserPolicy methods; add a new role as a UserPolicy method, never via `Gate::define`. Call every ability in kebab-case (`transition-to`, not `transitionTo`).

## UI text only via lang/de keys
Never hard-code user-facing text: add a kebab-case dotted key to the matching `lang/de/<area>.php` and call `__('area.key')`. The UI is German only (no lang/en); don't add sentence-style JSON keys.

## Flux components only
Use `flux:*` components (tables, modals, menus, tooltips, `Flux::toast`) instead of raw HTML controls or native dialogs like `confirm()`. Keep each Alpine expression to a single statement (CSP Alpine build), and never put Blade directives inside a `flux:*` attribute list — precompute in `@php` instead.

## Why-comments cite OP work packages
Explain non-obvious decisions in PHPDoc or `{{-- --}}` comments, and cite the OpenProject work package as `OP#<id>` when the change comes from one.

## wire:sort takes the bare method name
Write `wire:sort="method"` with the bare method name; Livewire passes `($item, $position)` itself. Explicit `$item`/`$position` arguments resolve to undefined.

## Strict CSP outside the legacy routes
The modern app runs under a strict nonce CSP: an inline `<script>` needs `@cspNonce`, `<style>` elements need the nonce, `style=""` attributes are allowed. Only the `legacy.*` routes use the permissive `LegacyCspPreset`; don't loosen the global policy.

## ID prefixes in the UI
Show ids with their prefix: booking `B{id}`, project `P{id}`, Abrechnung `A{id}`, payment `$transaction->name` (account short + id). Belegposten have no prefix (`#{id}`).

## Hide advanced actions from regular users, disable for finance users
Hide finance actions from regular users (`@can`), so they never see advanced UI. For finance users (budget/cash officers), show every action a finance role could take, and when this user can't take it right now (wrong state, the other finance role's job) render it disabled with a `flux:tooltip` giving the reason, instead of hiding it.

## Phones in landscape: compact/roomy, not md:
Phones are supported in landscape (OP#642). Layout chrome (rail, hamburger, off-canvas menu, top bar) switches on the height-aware custom variants `compact` (width < 48rem OR height < 32rem) and `roomy` (its exact complement) from resources/css/app.css, never on width-only `md:`; a landscape phone is wide but short and counts as compact. Top-bar content must stay on one line: truncate (`min-w-0` + `truncate` + `title`) instead of wrapping, and hide non-essential parts with `compact:hidden` (breadcrumbs show only Home + the last two crumbs there).

## Scroll box inside flux:fieldset needs min-w-0
`flux:fieldset` renders a real `<fieldset>`, which browsers size to `min-inline-size: min-content`. An `overflow-x-auto` box inside it therefore never scrolls: the fieldset grows to the content and the whole page scrolls sideways instead. Give the fieldset `class="min-w-0"` (as both budget editors do, OP#642).

## Editor HTML only through EditorHtml
Rich text from flux:editor is never printed with `{!! !!}`: render it with `<x-editor-html :html="..."/>`, and clean it on save with `(new App\Support\Editor\EditorHtml)->clean()` (OP#668). EditorHtml cleans instead of rejecting; if Flux enables another editor extension, add its tags/attributes to `EditorHtml::ALLOWED` and a case to `EditorHtmlTest`.
