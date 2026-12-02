---
trigger: always_on
activation: always
description: UI Accessibility & Readability Rules (WCAG AA contrast, solid typography colors, centralized tokens, min sizes/weights, focus & targets)
---

# UI Accessibility & Readability Rules (ALWAYS apply)

These rules apply to every UI I build or modify (web, admin panels, dashboards, mobile web). Never ship a design that violates them, even if not asked.

## Contrast (WCAG AA)
- Normal text: contrast ratio >= 4.5:1. Large text (18px+ or 14px+ bold) and UI components (borders, icons, inputs): >= 3:1.
- Audit every text/background pair before finishing and fix failures.

## Colors
- Muted/secondary text (subtitles, helper text, placeholders, captions, dates): on light backgrounds use #4B5563 or darker. Never lighter than #6B7280.
- Primary text on light backgrounds: #111827 / #1F2937.
- Never use opacity/transparency on text (no opacity: 0.5 etc.). Use solid colors only.
- Never rely on color alone to convey meaning; add icon or text.
- Dark mode (if present) must meet the same contrast ratios.

## Typography
- Body text: min 14px (prefer 16px), font-weight >= 400. Never use weight 300 or lighter.
- Small/helper text: min 12-13px. Nothing below 12px.
- Labels: weight 500. Headings and key numbers: weight 600-700.
- Line-height 1.5 for body text.

## Components
- Buttons: clearly visible border or solid fill, dark readable text. Never use faded/disabled-looking styles on active buttons.
- Chips/tags/date-range pickers: stronger background tint with dark text (e.g. #14532D on light green).
- Status badges: strong text on light tint (e.g. #991B1B on #FEE2E2), weight 600, 12px+.
- Cards: visible 1px border (#E5E7EB or darker) plus clear separation from page background.
- Focus states: visible 2px focus outline on all interactive elements.
- Click/tap targets: min 40x40px.

## Implementation
- Centralize all colors, font sizes and weights in CSS variables / theme tokens (single source of truth). No hardcoded colors scattered in components.
- After building or changing UI, verify contrast (e.g. Lighthouse Accessibility audit) and fix issues before reporting done.
