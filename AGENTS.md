# Project UI Instructions

Before creating or modifying frontend pages, read `PRODUCT.md`, `design-model.yaml`, and `DESIGN.md`. Follow the project UI design standard in `DESIGN.md`, while preserving existing behavior and user data.

- Treat the application as product UI: prioritize clarity, scanability, density, and completion of real workflows.
- Reuse the project's existing fonts and base styles; do not introduce Google Fonts or other remote fonts for individual pages. If a font change is necessary, discuss it with the user and verify loading and fallback behavior.
- Use the rose primary, bright cyan secondary, and neutral ramp in `design-model.yaml`.
- Do not introduce purple gradients, decorative orbs, oversized tool headings, nested cards, or large unused whitespace.
- Use Lucide icons for familiar controls and keep standard product cards at 8px radius or less.
- Preserve complete loading, empty, error, disabled, and success states.
- Validate every changed page at 1440px, 1024px, and 390px widths before completion.
- On mobile, redesign information hierarchy and controls for the available width; do not simply shrink the desktop layout.
- Ensure text never overlaps or escapes its container and primary actions remain reachable without horizontal scrolling.

## Jingbei / Nuodun release policy

- Before each release, fetch and compare origin/main (Jingbei) and origin/codex/nuodun-internal (Nuodun). Sync shared changes both ways, using the latest edit per feature. If intent or edit order is unclear, ask before overwriting. Never force-push.
- Keep branding, authentication and payments project-specific. Preserve Nuodun's /award page, state and admin-only draw controls only on the Nuodun branch. Never copy deployment secrets or user data.
- Do not add trial allowlists, new billing gates or feature removals without explicit owner approval. Preserve authentication, data isolation and admin permissions.
- Push shared fixes, fetch again and inspect the remaining diff before deploying only the requested project from its own branch.
