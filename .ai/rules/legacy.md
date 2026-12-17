---
paths:
  - 'app/Models/Legacy/**'
---

# Legacy

## Legacy models wrap German tables
Give legacy models and relations English names, but declare the German table in `$table` and pass the German FK column explicitly to relations. Set `$timestamps = false` unless the table really has Laravel timestamps.

## Legacy accounting traps
`konto` has a composite key `(id, konto_id)`: never look a transaction up by `id` alone, and never eager-load `bankTransaction()`/`bookings()` (the composite constraint silently matches nothing) — load and key by `id-konto_id` by hand. `booking.canceled` is not a delete flag (cancellations are offsetting bookings), so never filter on it. Audit columns on `auslagen` hold `"value;user;name"`; take the part before `;`.
