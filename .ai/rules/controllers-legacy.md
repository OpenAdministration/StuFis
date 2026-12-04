---
paths:
  - 'app/Http/Controllers/Legacy/**'
---

# Controllers Legacy

## Laravel routes into legacy skip the legacy router's group checks
The `groups` in legacy/config/config.routing.php only apply to requests going through the catch-all → legacy Router. Explicit Laravel routes (PDFs, file delivery, TransactionView, delete controllers) must authorize themselves, e.g. AuslagenHandler2::canViewPdf() or Gate::authorize('finance', User::class). Legacy routes run without PreventRequestForgery. VerifyLegacyNonce requires the session token as `nonce`, `_token` or X-CSRF-TOKEN on every non-GET request, so legacy forms must render a nonce (renderNonce()/HtmlForm).
