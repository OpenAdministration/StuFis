---
paths:
  - 'app/Support/**'
---

# Support

## Domain logic in plain Support classes
Put domain logic in plain classes under `app/Support/<Domain>` with one public verb (`apply`, `cloneInto`, `parse` …), created with `new` or `resolve()`; no interfaces, no Services/Actions layer. Give named exceptions static constructors.

## No Actions or Repository layer
Don't introduce Action classes or repositories. Query and write Eloquent directly where it's needed; put reusable queries in model scopes or model methods, and only multi-step or reused domain logic in an `app/Support/<Domain>` class.
