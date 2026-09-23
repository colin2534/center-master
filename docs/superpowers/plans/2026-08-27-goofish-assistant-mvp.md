# Goofish Assistant MVP Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a promotable local Goofish assistant with independent paid membership, one active session, platform AI usage, and a clearer workflow UI.

**Architecture:** Laravel owns subscription, device tokens, AI routing, prompts, and billing. The local Node service stores only a device token and proxies authorized operations for the browser extension and local UI.

**Tech Stack:** Laravel 12/Pest, Node.js 20 native HTTP, Chrome Manifest V3, vanilla HTML/CSS/JS.

**Spec:** `docs/superpowers/specs/2026-08-27-goofish-assistant-design.md`

## Global Constraints

- Separate Goofish membership: CNY 15 for 30 days.
- Maximum one active session per account; a new login invalidates the previous session.
- Image recreation charges CNY 0.3 only after success.
- No upstream API key or core prompt in the release package.
- Preserve existing capture and publishing behavior.

---

### Task 1: Website subscription and device authorization

**Files:** migrations/models/services/controllers/routes under `database/`, `app/`, `routes/web.php`; tests in `tests/Feature/GoofishAssistantAccessTest.php`.

**Interfaces:** Produces membership status, authorization session, token exchange, profile, and logout endpoints.

- [ ] Write failing tests for separate membership, 15-yuan wallet purchase, single-session replacement, token exchange, profile validation, and logout.
- [ ] Run the focused test and verify the missing feature failures.
- [ ] Add schema, models, service, controllers, routes, and transaction type.
- [ ] Run focused and related XHS tests.

### Task 2: Website image recreation endpoint

**Files:** gateway controller/service and `tests/Feature/GoofishAssistantImageEditTest.php`.

**Interfaces:** Consumes device Bearer token and multipart image; produces generated image result and updated wallet balance.

- [ ] Write failing tests for active membership, insufficient balance, successful 0.3 charge, and failed-upstream no-charge.
- [ ] Run tests to verify RED.
- [ ] Implement the dedicated endpoint by reusing the existing AI integration and result parser.
- [ ] Run tests to verify GREEN.

### Task 3: Local authentication and platform client

**Files:** `server.mjs`, new `lib/platform-client.mjs`, Node tests under `test/`.

**Interfaces:** Produces `/api/account`, `/api/auth/start`, `/api/auth/status`, `/api/logout`, and authorized `/api/images/edit`.

- [ ] Add Node tests for token storage, account states, authorization polling, and error normalization.
- [ ] Run tests to verify RED.
- [ ] Implement the platform client and local routes; remove user-supplied upstream API settings.
- [ ] Run Node tests and smoke-test the local server.

### Task 4: Promotional workflow UI and hardened release

**Files:** `web/index.html`, `web/style.css`, `web/app.js`, extension popup files, manifest, build script, README.

**Interfaces:** Consumes local account/draft/AI APIs; produces three-stage desktop UI and compact extension controls.

- [ ] Add DOM/static contract tests for required account states, workflow sections, and absence of API-key controls.
- [ ] Run tests to verify RED.
- [ ] Implement responsive UI using the established Jingbei visual conventions.
- [ ] Add minification, no-source-map build, integrity manifest, and version metadata.
- [ ] Run all tests, start locally, inspect desktop/mobile, and build a clean release ZIP.
