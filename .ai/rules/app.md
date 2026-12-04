---
paths:
  - 'app/**'
---

# App

## Role checks via UserPolicy abilities
Check roles with `can('<kebab-ability>', User::class)` (e.g. `budget-officer`), which resolves to UserPolicy methods; add a new role as a UserPolicy method, never via `Gate::define`. Call every ability in kebab-case (`transition-to`, not `transitionTo`).

## UI text only via lang/de keys
Never hard-code user-facing text: add a kebab-case dotted key to the matching `lang/de/<area>.php` and call `__('area.key')`. The UI is German only (no lang/en); don't add sentence-style JSON keys.

## Why-comments cite OP work packages
Explain non-obvious decisions in PHPDoc or `{{-- --}}` comments, and cite the OpenProject work package as `OP#<id>` when the change comes from one. Do not explain how it was before, only how it is now.

## Legacy budget tables are views
`haushaltsplan`/`haushaltsgruppen`/`haushaltstitel` are read-only SQL views over `budget_plan`/`budget_item` (leaf ids preserved). Never write them; new code uses `BudgetPlan`/`BudgetItem`, not `LegacyBudget*`. A project's plan is `projekte.budget_plan_id`, never derived from dates.

## Uploaded files live on the storage disk
Uploaded files (receipts under `auslagen/{id}/…`, project attachments) live on the Laravel storage disk and are read and written through `Storage`. `filedata`/`FileData` is legacy, kept only for `legacy:migrate-files-to-storage`; never store new files in the database.

## Legacy accounting traps
`konto` has a composite key `(id, konto_id)`: never look a transaction up by `id` alone, and never eager-load `bankTransaction()`/`bookings()` (the composite constraint silently matches nothing) — load and key by `id-konto_id` by hand. `booking.canceled` is not a delete flag (cancellations are offsetting bookings), so never filter on it. Audit columns on `auslagen` hold `"value;user;name"`; take the part before `;`.
