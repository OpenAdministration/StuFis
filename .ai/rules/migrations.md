---
paths:
  - 'database/migrations/**'
---

# Migrations

## Money columns are decimal(12, 2)
Store money as `decimal(12, 2)` (euros, not integer cents), read through `Cknow\Money\Casts\MoneyDecimalCast`, and validate form input with `App\Rules\MoneyRule` (its default range is exactly what (12, 2) holds). Don't switch to integer cents: the legacy SQL views and the DATEV export sum these columns in SQL, so mixed scales would be off by a factor of 100. All (10, 2) money columns were widened in 2026_11_06 (budget_item.value, konto.saldo). Only percentages (tax_percent) use another precision.

## Foreign keys to legacy tables
Legacy tables have signed `int` ids, so an FK column pointing at one must be `integer()` with a manual `foreign()->references('id')->on(...)`, never `foreignId()`.

## Legacy budget tables are views
`haushaltsplan`/`haushaltsgruppen`/`haushaltstitel` are read-only SQL views over `budget_plan`/`budget_item` (leaf ids preserved). Never write them; new code uses `BudgetPlan`/`BudgetItem`, not `LegacyBudget*`. A project's plan is `projekte.budget_plan_id`, never derived from dates.

## Collation split on upgraded instances
Upgraded instances mix `utf8mb4_general_ci` legacy tables with `unicode_ci` new ones, so an FK between them needs the child column's collation pinned to the parent's. Never normalise with `CONVERT TO CHARACTER SET` (it rewrites binary columns as text).
