---
paths:
  - 'resources/views/pages/**'
---

# Pages

## Pages are ⚡ multi-file components
Build routed pages as ⚡-prefixed MFC folders (`name.php` + `name.blade.php`) with an anonymous `new #[Layout('layout.app', ['size' => …])] class extends Component`, route them via `Route::livewire(path, 'pages::group.name')`, and pass view data through `with()`, not `render()`.

## Snake_case id route params, no implicit binding
Name route params `{thing_id}`, accept them as `int $thing_id` in `mount()` or controller actions, and load with `findOrFail`. Don't rely on implicit model binding.

## No Actions or Repository layer
Don't introduce Action classes or repositories. Query and write Eloquent directly where it's needed; put reusable queries in model scopes or model methods, and only multi-step or reused domain logic in an `app/Support/<Domain>` class.

## Legacy accounting traps
`konto` has a composite key `(id, konto_id)`: never look a transaction up by `id` alone, and never eager-load `bankTransaction()`/`bookings()` (the composite constraint silently matches nothing) — load and key by `id-konto_id` by hand. `booking.canceled` is not a delete flag (cancellations are offsetting bookings), so never filter on it. Audit columns on `auslagen` hold `"value;user;name"`; take the part before `;`.

## Re-authorize in every Livewire action and lock ids
`mount()` checks do not protect actions: any logged-in user can call public methods and `updated*` hooks with crafted payloads. Every write action/hook must re-authorize through a guard helper (see plan-edit's `editablePlan()`/`editableItem()`, amendment-edit's `editableAmendment()`/`overlayItem()`) that guards state/ownership with `abort_unless` (403). Look up child models scoped to the plan or project (404), never with a bare `findOrFail($id)`. Mark ids and other security-relevant public properties `#[Locked]`, including `#[Url]` ones.

## No "index" in MFC component names
Livewire 4's Finder treats any MFC folder whose name contains "index" as an index component and looks for `index.php`, so `⚡plan-index/plan-index.php` throws "Unable to find component". Name list pages e.g. `plan-list` instead (OP#585).
