---
title: Animated mobile bottom-sheet drawer in vanilla CSS
date: 2026-05-02
category: docs/solutions/design-patterns
module: well-map-ui
problem_type: design_pattern
component: tooling
severity: low
applies_when:
  - "Building a mobile bottom-sheet drawer that animates open AND closed in vanilla HTML/CSS/JS (no UI framework)"
  - "The drawer must persist a small peek/handle affordance when collapsed but a selection is still active"
  - "The drawer is anchored to the viewport bottom and the body should sit flush against the bottom edge when expanded"
  - "Switching between desktop side-drawer and mobile bottom-sheet via a single state machine"
tags:
  - css
  - mobile-ux
  - drawer
  - animation
  - vanilla-js
  - responsive
  - leaflet
---

# Animated mobile bottom-sheet drawer in vanilla CSS

## Context

While replacing Leaflet's native popup with a side drawer for the AWALP well map, the same drawer needed to behave as a side panel on desktop and as a bottom sheet on mobile. Two recurring traps surfaced during implementation:

1. **`display: none` kills the animation.** The instinct on mobile is to hide the body when collapsed (since fixed-positioned children sized via `position: absolute; inset: 0` don't behave inside a bottom-anchored container). But `display: none` is not a transitionable property. As soon as the body switches between `block` and `none`, the slide-down or slide-up snaps instantly with no animation, even if every other property has a `transition` set.

2. **A peek bar in normal flow leaves a gap.** When the drawer is open and the peek bar (the small handle that shows when collapsed) is `position: relative`, it occupies vertical layout space inside the drawer container even when invisible (`opacity: 0`). The body is pushed up by the peek bar's height, leaving an empty strip between the drawer body's bottom edge and the viewport's bottom edge, equal in size to the collapsed drawer's height. Visually it looks like the drawer is floating just above the bottom of the screen.

Both bugs are subtle because each fix in isolation looks reasonable: hiding the body cleanly when collapsed, and stacking peek + body as flex/flow children in a single container. They only manifest when the drawer needs to *animate* and *anchor flush* simultaneously.

## Guidance

A reliable mobile bottom-sheet pattern in vanilla CSS has three rules:

**Rule 1: Use a state attribute, not class toggling, for the open/collapsed/hidden state.**
```html
<aside class="drawer" data-state="hidden">
  <div class="drawer-body">…</div>
  <div class="drawer-peek">…</div>
</aside>
```
A single `data-state="hidden|expanded|collapsed"` attribute is easier to reason about than three boolean classes and matches CSS attribute selectors cleanly: `.drawer[data-state="collapsed"] .drawer-body`.

**Rule 2: Slide via `transform: translateY()` + `opacity`, never `display: none`.**
The body is *always* in the DOM, with a transition on `transform` and `opacity`. Hidden and collapsed states translate it downward off-screen; expanded translates it back to `0`.

```css
/* Mobile only */
.drawer {
  position: fixed; bottom: 0; left: 0; right: 0;
  height: auto; max-height: 40vh;
  pointer-events: none;       /* container itself is click-through */
  overflow: visible;          /* don't clip the off-screen body */
}
.drawer[data-state="hidden"] { display: block; } /* override any desktop "hidden = display:none" rule */

.drawer-body {
  position: relative;          /* in flow so well-drawer is content-sized */
  width: 100%;
  max-height: 40vh;
  pointer-events: auto;
  transform: translateY(0);
  opacity: 1;
  transition:
    transform 260ms cubic-bezier(0.32, 0.72, 0.24, 1),
    opacity 200ms ease-out;
}

.drawer[data-state="hidden"] .drawer-body,
.drawer[data-state="collapsed"] .drawer-body {
  transform: translateY(calc(100% + 12px));
  opacity: 0;
  pointer-events: none;
}
```

The `+ 12px` past 100% just guarantees the body's box shadow is fully off-screen during the slide-out. The `cubic-bezier(0.32, 0.72, 0.24, 1)` is a snappy iOS-style spring curve; `ease-out` works fine if you prefer something blander.

**Rule 3: Position the peek bar absolutely, not in normal flow.**
The peek anchors to the bottom of the drawer container; it does *not* contribute to the container's height. When expanded, the peek is invisibly stacked behind the body (which fills the same area). When collapsed, the body slides off and the peek fades in.

```css
.drawer-peek {
  position: absolute;          /* <- the critical bit; no layout space */
  bottom: 0; left: 0; right: 0;
  opacity: 0;
  pointer-events: none;
  transition: opacity 200ms ease-out;
}
.drawer[data-state="collapsed"] .drawer-peek {
  opacity: 1;
  pointer-events: auto;
}
```

JavaScript only needs to flip the `data-state` attribute and update text content. There is no JS animation logic, no `requestAnimationFrame`, no scheduled removes after transitionend.

## Why This Matters

The two traps both look like reasonable code that subtly fails at exactly the moment you most want polish: when the user opens the drawer for the first time, or compares it side-by-side with native iOS sheets.

**On `display: none`:** there is a long-running CSS spec gap here. The `display` property is not animatable. Several proposals (`@starting-style`, `transition-behavior: allow-discrete`) are landing in browsers but are not widely available. For a pattern that needs to ship today across mobile Safari and Chrome, transform-based slides that keep the element in the DOM are the only fully-portable way to get a smooth open *and* close animation. The cost is one extra CSS rule (`position: absolute` on the peek so the body's reserved-but-translated space doesn't break layout).

**On the peek-in-flow gap:** this manifests as "the drawer is floating one peek-height above the bottom of the screen", which is easy to mis-diagnose as a `bottom:` value being wrong, when in fact the parent is correctly anchored at `bottom: 0` and the peek is silently consuming the bottom slice of layout space. Pulling the peek out of flow is structurally correct (the peek is a visual layer over the bottom of the drawer area, not a sibling that competes for space) and removes the gap as a side effect.

Together, the three rules give you a drawer that animates symmetrically in both directions, sits flush at the viewport bottom when open, and shows a clean peek handle when collapsed, all from CSS attribute selectors with no JS animation code.

## When to Apply

- Mobile-first bottom sheets that need a slide animation in both directions, not just on open
- Drawers where the collapsed state must remain on-screen as a small affordance (peek handle, "1 selected" bar, etc.)
- Vanilla CSS contexts (no Framer Motion, no Reanimated) where you want the animation logic in CSS and not JS
- Single-page or shortcode embeds where a drawer container is anchored to a viewport edge with `position: fixed`
- Hybrid responsive layouts where the same drawer slides from the right on desktop and from the bottom on mobile (the same three rules adapt: swap `translateY` for `translateX` and re-anchor the peek)

## Examples

### Broken: what NOT to do (both bugs visible)

```css
/* Bug 1: display:none means the close animation snaps */
.drawer[data-state="collapsed"] .drawer-body {
  display: none;
}

/* Bug 2: peek in normal flow leaves a gap above viewport bottom */
.drawer-peek {
  position: relative;     /* takes ~50px of layout space */
  opacity: 0;
  transition: opacity 200ms;
}
.drawer[data-state="collapsed"] .drawer-peek {
  opacity: 1;
}
```

Symptom: open the drawer → ~50px gap below it. Close the drawer → body vanishes instantly with no slide.

### Fixed: what TO do

```css
.drawer-body {
  position: relative;
  transform: translateY(0);
  opacity: 1;
  transition:
    transform 260ms cubic-bezier(0.32, 0.72, 0.24, 1),
    opacity 200ms ease-out;
  pointer-events: auto;
}
.drawer[data-state="hidden"] .drawer-body,
.drawer[data-state="collapsed"] .drawer-body {
  transform: translateY(calc(100% + 12px));
  opacity: 0;
  pointer-events: none;
}

.drawer-peek {
  position: absolute;          /* out of flow */
  bottom: 0; left: 0; right: 0;
  opacity: 0;
  pointer-events: none;
  transition: opacity 200ms ease-out;
}
.drawer[data-state="collapsed"] .drawer-peek {
  opacity: 1;
  pointer-events: auto;
}
```

Symptom on desktop side-drawer port: this exact same shape works. Replace `translateY` with `translateX(calc(100% + 8px))` and anchor the peek to `right: 0` (with `top: 50%`) instead of `bottom: 0`. The state machine is identical.

### Live reference

The pattern is implemented end-to-end in the well-map UI:

- Vanilla / staging: [index.html](../../../index.html). Search for `.well-drawer`, `.drawer-body`, `.drawer-peek`, and the mobile media query that overrides `[data-state="hidden"] { display: block }`.
- WordPress / production-ready: [wp-deploy/functions.php](../../../wp-deploy/functions.php) (CSS in the inline `<style>` block) and [wp-deploy/map-init.js](../../../wp-deploy/map-init.js) (state-machine JS). Same pattern with the `awalp-` namespace.

## Related

- The same drawer container also handles desktop side-panel mode (slides in from the right, anchored to the map element rather than the viewport). Both modes share one HTML structure and one state machine; only the CSS positioning differs by media query.
- A sibling pattern in the same UI: an in-map search overlay that uses `L.DomEvent.disableClickPropagation()` + `disableScrollPropagation()` to keep typing/scrolling from panning the Leaflet map. That pattern is undocumented here but worth a separate learning if it recurs.
- Opt-in recenter: `selectWell(key, { recenter: false } = {})` defaults to no map movement; only the search-results handler passes `{ recenter: true }`. Marker clicks omit it. Useful when both a map and a list can drive the same selection but only one of those entry points wants the camera to fly.
