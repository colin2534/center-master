# Login Redesign Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign the Jingbei login page as a responsive brand-and-form split layout while preserving SMS authentication behavior.

**Architecture:** Keep all authentication methods in the existing Vue component and replace only its presentation layer. Store project-wide visual tokens and responsive requirements in repository-level design documents so future pages use the same system.

**Tech Stack:** Vue 3, TypeScript, SCSS, Lucide Vue, Vite.

## Global Constraints

- Preserve the existing login and SMS request payloads and callbacks.
- Use one cyan-blue accent and tinted neutral surfaces.
- Do not use purple gradients, decorative blobs, or unnecessary animation.
- Validate layouts at 1440px, 1024px, and 390px.

---

### Task 1: Persist The Design Contract

**Files:**
- Create: `PRODUCT.md`
- Create: `design-model.yaml`
- Create: `AGENTS.md`

- [ ] Define the product register, palette, typography, surfaces, controls, motion, and responsive acceptance rules.
- [ ] Confirm the files contain no placeholders and do not conflict with existing frontend guidance.

### Task 2: Redesign The Login Surface

**Files:**
- Modify: `resources/js/user/views/account/login.vue`

- [ ] Register Lucide capability and form icons without adding a new dependency.
- [ ] Replace the centered card with a desktop split layout and mobile stacked layout.
- [ ] Preserve every existing authentication method and request field.
- [ ] Add stable focus, disabled, loading, and countdown states.

### Task 3: Verify Behavior And Responsive Layout

**Files:**
- Test: `resources/js/user/views/account/login.vue`

- [ ] Run `npm run types:check` and confirm it exits successfully.
- [ ] Run `npm run build` and confirm it exits successfully.
- [ ] Capture and inspect desktop, tablet, and mobile screenshots using the running local site.
- [ ] Confirm the login endpoint wiring and SMS controls remain unchanged in the final diff.
