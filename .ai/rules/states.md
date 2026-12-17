---
paths:
  - 'app/States/**'
---

# States

## Model states: side effects in Transitions
Put a spatie model-state transition's side effects in a `Transitions/*Transition` class extending DefaultTransition (delegating to `app/Support` classes); keep labels, icons and colours on the abstract state class.
