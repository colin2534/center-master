# Project UI Instructions

Before creating or modifying frontend pages, read `PRODUCT.md`, `design-model.yaml`, and `DESIGN.md`. Follow the project UI design standard in `DESIGN.md`, while preserving existing behavior and user data.

- Treat the application as product UI: prioritize clarity, scanability, density, and completion of real workflows.
- Reuse the project's existing fonts and base styles; do not introduce Google Fonts or other remote fonts for individual pages. If a font change is necessary, discuss it with the user and verify loading and fallback behavior.
- Use the rose primary, bright blue secondary, and neutral ramp in `design-model.yaml`.
- Do not introduce purple gradients, decorative orbs, oversized tool headings, nested cards, or large unused whitespace.
- Use Lucide icons for familiar controls and keep standard product cards at 8px radius or less.
- Preserve complete loading, empty, error, disabled, and success states.
- Validate every changed page at 1440px, 1024px, and 390px widths before completion.
- On mobile, redesign information hierarchy and controls for the available width; do not simply shrink the desktop layout.
- Ensure text never overlaps or escapes its container and primary actions remain reachable without horizontal scrolling.
