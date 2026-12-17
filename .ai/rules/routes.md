---
paths:
  - routes/web.php
  - 'routes/**'
  - routes/legacy.php
---

# Routes

## Pages are ⚡ multi-file components
Build routed pages as ⚡-prefixed MFC folders (`name.php` + `name.blade.php`) with an anonymous `new #[Layout('layout.app', ['size' => …])] class extends Component`, route them via `Route::livewire(path, 'pages::group.name')`, and pass view data through `with()`, not `render()`.

## Snake_case id route params, no implicit binding
Name route params `{thing_id}`, accept them as `int $thing_id` in `mount()` or controller actions, and load with `findOrFail`. Don't rely on implicit model binding.

## Strict CSP outside the legacy routes
The modern app runs under a strict nonce CSP: an inline `<script>` needs `@cspNonce`, `<style>` elements need the nonce, `style=""` attributes are allowed. Only the `legacy.*` routes use the permissive `LegacyCspPreset`; don't loosen the global policy.
