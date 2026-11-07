---
paths:
  - 'database/migrations/**'
---

# Migrations

## Money columns are decimal(12, 2)
Store money as `decimal(12, 2)` (euros, not integer cents), read through `Cknow\Money\Casts\MoneyDecimalCast`, and validate form input with `App\Rules\MoneyRule` (its default range is exactly what (12, 2) holds). Don't switch to integer cents: the legacy SQL views and the DATEV export sum these columns in SQL, so mixed scales would be off by a factor of 100. All (10, 2) money columns were widened in 2026_11_06 (budget_item.value, konto.saldo). Only percentages (tax_percent) use another precision.
