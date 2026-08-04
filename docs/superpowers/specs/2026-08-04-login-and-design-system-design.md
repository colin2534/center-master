# Jingbei Login And Design System

## Direction

Design Read: new-media production SaaS, clear and trustworthy, product register, SOUL 5, SPECTACLE 2, DENSITY 6.

The login page combines a restrained brand surface with a compact operational form. The left side explains Jingbei's value; the right side preserves the existing SMS login behavior. Product pages remain utility-first and do not inherit oversized marketing typography or decorative visual engines.

## Login Layout

- Desktop: two-column full-height layout, with the brand message on the left and the SMS login panel on the right.
- Tablet: narrower brand column and a fixed-width login panel.
- Mobile: hide supporting capability cards, retain a compact brand header above the full-width login form.
- Existing phone validation, SMS sending, encryption, countdown, loading, and redirect behavior remain unchanged.

## Visual System

- Use cyan-tinted neutral surfaces instead of pure white or black.
- Lock the product accent to cyan-blue; do not introduce purple gradients.
- Use hairline translucent borders and brand-tinted shadows.
- Keep standard product cards at 8px radius or less; the login shell may use 8px.
- Use motion only for state feedback and a short page entrance. Respect `prefers-reduced-motion`.
- Use Lucide icons for recognizable interface and capability symbols.

## Responsive Acceptance

Every new or redesigned page must be checked at 1440px, 1024px, and 390px widths. Text must not overlap or overflow, primary actions must remain reachable, and fixed-format controls must not shift when labels or loading states change.

## Validation

- Run Vue TypeScript checks and the production build.
- Inspect the login page at desktop, tablet, and mobile widths.
- Confirm SMS login controls and disabled/loading states remain present.
