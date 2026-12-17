---
paths:
  - 'tests/**'
---

# Tests

## Pest style: it(), file helpers, seeded users
Write tests as `it('does x', function (): void { … })` with fixture builders as plain functions at the top of the file (names are global — keep them unique). Act as the seeded `user()` / `budgetManager()` / `cashOfficer()` / `adminUser()` helpers from `tests/Pest.php`, and wrap DB tests with `uses(DatabaseTransactions::class);` — never RefreshDatabase.

## Why-comments cite OP work packages
Explain non-obvious decisions in PHPDoc or `{{-- --}}` comments, and cite the OpenProject work package as `OP#<id>` when the change comes from one.

## Test database and runner
Tests run against a persistent testing database: refresh it with `php artisan migrate:fresh --seed --drop-views --env=testing` after migration changes, and run the full suite with `php -d memory_limit=1G vendor/bin/pest`. Don't call `__()`, factories or `Money` inside dataset arrays — they're built before the app boots (use placeholders or closures).
