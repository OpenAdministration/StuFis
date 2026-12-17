---
paths:
  - 'app/Livewire/**'
---

# Livewire

## Expensive dialogs are their own components
Put an expensive dialog in its own class component mounted once in the page: a browser event arms it via `#[On('…')]`, its ids are `#[Locked]`, and a `$dispatch('modal-show', …)` wrapper opens it — so opening it does not re-render the page behind it.

## Re-authorize inside every Livewire action
Authorize in `mount()` and again at the start of every mutating action, then guard state/ownership with `abort_unless` (403) and scope item lookups to the component's own record (404). Keep ids from outside `#[Locked]`. Reaching a page never implies being allowed to change it.

## No Actions or Repository layer
Don't introduce Action classes or repositories. Query and write Eloquent directly where it's needed; put reusable queries in model scopes or model methods, and only multi-step or reused domain logic in an `app/Support/<Domain>` class.
