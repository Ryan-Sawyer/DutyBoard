# 0007: Build truck checks with plain forms, and add Livewire when a screen needs it

**Status:** Proposed · 2026-12-14

## Situation

Decision 0001 chose Livewire for pages that update as you type, and the architecture notes said it would arrive with truck checks. When truck checks were built, every part of them turned out to work as an ordinary form: the crew fills in the checklist and submits it once, and a supervisor writes one review note. The only live behaviour, hiding the note box when an item passes, can be done in CSS.

Adding Livewire is a new Composer package, a JavaScript file served to every phone, and one more thing for contributors to learn.

## Decision

Truck checks use **plain forms** with controllers, like People and Units. Livewire is still the plan for pages that really do need to update as you type, and it gets added with the first one. Scheduling (Slice 3) is the likely place.

## What follows

- Truck checks work on any phone browser, including with JavaScript turned off.
- The note box hides on Pass using CSS `:has()`. On an older browser it just stays visible, which does no harm.
- A half-finished check isn't saved as the crew goes. If that's wanted later, it's a reason to bring in Livewire for this screen.
- Decision 0001 stays in place. This record only changes when Livewire arrives.
