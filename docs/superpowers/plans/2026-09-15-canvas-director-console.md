# Canvas Director Console Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a full-screen director console node to the existing creative canvas that plans scripts, audio, assets, shots and model prompts, then materializes approved media-generation nodes without submitting paid jobs.

**Architecture:** Store the complete director plan inside a `directorConsole` canvas node and edit it in a dedicated full-screen Vue component. Keep deterministic state transitions and graph materialization in a focused JavaScript module. Add a dedicated Laravel planning endpoint/service that reuses the configured text model but has its own validated contract instead of expanding the legacy story-plan endpoint.

**Tech Stack:** Laravel/PHP, Vue 3, TypeScript, Vue Flow, Node test runner, Pest/PHPUnit.

**Spec:** `docs/superpowers/specs/2026-09-15-canvas-director-console-design.md`

## Global Constraints

- Do not modify the independent Agents menu.
- Planning and graph materialization must never submit image, audio or video jobs.
- Persist director state in `node.data.directorPlan`; do not add a database table.
- Reuse existing canvas image, audio, video and save flows.
- Support Seedance and H3 prompt targets; H3 uses the official six-section Ref2VA contract.
- Preserve all unrelated dirty-worktree changes.

---

### Task 1: Director plan state and graph materialization

**Files:**
- Create: `resources/js/user/lib/canvas-director.mjs`
- Test: `tests/js/canvas-director.test.mjs`

**Interfaces:**
- Produces: `newDirectorPlan()`, `invalidateDirectorPlan(plan, stage)`, `validateDirectorPlan(plan, stage)`, `materializeDirectorPlan(plan, origin)`.
- Consumes: existing canvas node shapes `{id,type,position,data}` and edge shapes.

- [ ] Write tests proving defaults, audio-ledger separation, invalidation, stable Picture ordering and no task IDs in materialized nodes.
- [ ] Run `node --test tests/js/canvas-director.test.mjs` and verify it fails because the module does not exist.
- [ ] Implement the four exported functions with deterministic IDs derived from a per-materialization prefix and ordered `assetIds`.
- [ ] Run the test and verify it passes.
- [ ] Commit only Task 1 files.

### Task 2: Canvas persistence and node presentation

**Files:**
- Modify: `resources/js/user/lib/creative-canvas.mjs`
- Modify: `resources/js/user/views/tools/CreativeCanvasNode.vue`
- Modify: `app/Http/Controllers/User/CreativeCanvasController.php`
- Modify: `tests/js/creative-canvas.test.mjs`
- Modify: `tests/Feature/CreativeCanvasTest.php`

**Interfaces:**
- Adds canvas kind `directorConsole` with label `导演台`.
- Persists `data.directorPlan` through the existing graph JSON.

- [ ] Add failing JS/Pest tests for the label, summary card and accepted persisted node kind.
- [ ] Run the focused JS and Feature tests and verify the expected failures.
- [ ] Add `directorConsole` to labels, node card rendering and Laravel kind validation.
- [ ] Run focused tests and commit Task 2 files.

### Task 3: Dedicated director planning endpoint

**Files:**
- Create: `app/Services/VideoGeneration/CanvasDirectorPlanningService.php`
- Modify: `app/Http/Controllers/User/CreativeCanvasController.php`
- Modify: `routes/web.php`
- Create: `resources/agents/canvas-director/SKILL.md`
- Create: `tests/Feature/CanvasDirectorPlanningTest.php`

**Interfaces:**
- Adds `POST /user/creative-canvases/director-plan`.
- Request: `{stage, plan}` where stage is `script|audio|assets|shots|prompts`.
- Response: `{revision, stage, plan, warnings, validation}`.

- [ ] Add failing feature tests for authentication, schema validation, H3/Seedance contracts and “no media request” behavior.
- [ ] Run the focused test and verify route/service failures.
- [ ] Implement stage-specific validated planning using the configured text-planning API and the dedicated Skill rules.
- [ ] Ensure failures return a diagnostic message without modifying the submitted plan.
- [ ] Run focused tests and commit Task 3 files.

### Task 4: Full-screen director console UI

**Files:**
- Create: `resources/js/user/views/tools/CanvasDirectorConsole.vue`
- Modify: `resources/js/user/views/tools/CreativeCanvas.vue`
- Modify: `tests/js/creative-canvas.test.mjs`

**Interfaces:**
- Consumes and emits a complete `directorPlan` object.
- Emits `close`, `save`, `plan-stage`, and `materialize` events.

- [ ] Add failing source-level UI tests for toolbar entry, full-screen component, five stage tabs, editable audio/assets/shots and explicit materialize action.
- [ ] Run the focused JS test and verify failures.
- [ ] Add the toolbar action and full-screen component while keeping the canvas mounted behind it.
- [ ] Wire stage requests to the new endpoint; preserve local edits on error.
- [ ] Wire materialization to append nodes/edges and save the canvas without submitting jobs.
- [ ] Run JS tests and the frontend build; commit Task 4 files.

### Task 5: Integration verification

**Files:**
- Modify only files required by failures directly caused by Tasks 1–4.

**Interfaces:**
- Verifies the completed director console against existing canvas behavior.

- [ ] Run `node --test tests/js/canvas-director.test.mjs tests/js/creative-canvas.test.mjs tests/js/canvas-story-pipeline.test.mjs`.
- [ ] Run `php artisan test tests/Feature/CanvasDirectorPlanningTest.php tests/Feature/CreativeCanvasTest.php tests/Feature/CanvasSeedanceStoryPlanningTest.php`.
- [ ] Run `npm run build`.
- [ ] Open the local canvas and verify: create director node, reopen after save, edit five stages, materialize one Seedance and one H3 shot, and confirm no generation request is submitted.
- [ ] Commit only any focused integration fixes.
