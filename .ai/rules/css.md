---
paths:
  - 'resources/css/**'
---

# Css

## compact/roomy variants are a matched pair
`@custom-variant compact` and `roomy` in resources/css/app.css must stay exact complements (OP#642): every screen is exactly one of them, so `hidden roomy:block` / `roomy:hidden` never leave an element shown or hidden on both. Change both conditions together; tests/Pest/Framework/CompactLayoutTest.php pins them.
