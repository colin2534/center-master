# Canvas Seedance Story Pipeline Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a general-purpose three-step Seedance story-production pipeline inside the existing infinite canvas.

**Architecture:** A `storyScript` node persists the whole plan in the existing canvas graph. A focused JS domain module owns state transitions and graph creation, one Laravel endpoint performs structured text planning, and the current video endpoint remains the only media submission path.

**Tech Stack:** Vue 3, Vue Flow, JavaScript modules, Laravel, Pest, Node test runner, Vite.

**Spec:** `docs/superpowers/specs/2026-09-10-canvas-seedance-story-pipeline-design.md`

## Global Constraints

- The workflow is genre-neutral and outputs Seedance prompts only.
- Prefer 10-15 second clips but retain justified shorter clips.
- Planning never submits media jobs.
- Batch video submission is explicit, sequential, persistent, and has no automatic retry or polling.
- Preserve unrelated changes in the dirty working tree.

---

### Task 1: Story pipeline domain module

**Files:**
- Create: `resources/js/user/lib/canvas-story-pipeline.mjs`
- Test: `tests/js/canvas-story-pipeline.test.mjs`

**Interfaces:**
- Produces: `newStoryPlan()`, `invalidateStoryPlan(plan, stage)`, `validateStoryStage(plan, stage)`, `materializeStoryPlan(plan, origin)`.

- [ ] Write failing tests for default state, staged invalidation, ordered `@图片N` references, and generated asset/video nodes.
- [ ] Run `node --test tests/js/canvas-story-pipeline.test.mjs` and confirm feature-missing failures.
- [ ] Implement the four exported functions without network or Vue dependencies.
- [ ] Re-run the test and confirm it passes.

### Task 2: Structured planning endpoint

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/User/StorybookVideoController.php`
- Create: `resources/agents/canvas-seedance-story/SKILL.md`
- Test: `tests/Feature/CanvasSeedanceStoryPlanningTest.php`

**Interfaces:**
- Consumes: POST `/user/creative-canvases/story-plan` with `stage`, `script`, `style`, `assets`, `shots`, and confirmation state.
- Produces: stage-specific JSON for `shots`, `assets`, or `prompts` and billing metadata.

- [ ] Write failing feature tests for authentication, schema validation, 10-15 second preference, ordered asset IDs, and absence of media endpoint calls.
- [ ] Run the focused Pest test and confirm missing-route failures.
- [ ] Add the route, rules file, controller validation, structured chat call, and response verification.
- [ ] Re-run the focused Pest test and confirm it passes.

### Task 3: Canvas script node and three-step workspace

**Files:**
- Modify: `resources/js/user/lib/creative-canvas.mjs`
- Modify: `resources/js/user/views/tools/CreativeCanvas.vue`
- Modify: `resources/js/user/views/tools/CreativeCanvasNode.vue`
- Modify: `app/Http/Controllers/User/CreativeCanvasController.php`
- Test: `tests/js/creative-canvas.test.mjs`
- Test: `tests/Feature/CreativeCanvasTest.php`

**Interfaces:**
- Consumes the Task 1 module and Task 2 endpoint.
- Produces editable three-step UI and ordinary canvas asset/text/video nodes.

- [ ] Write failing UI/source-contract tests for `storyScript`, the three stage labels, stage confirmation, and graph materialization.
- [ ] Run focused JS/Pest tests and confirm missing-node failures.
- [ ] Add the node kind, inspector entry, modal/drawer, editing controls, and stage API actions.
- [ ] Re-run focused tests and confirm they pass.

### Task 4: Persistent sequential batch submission

**Files:**
- Modify: `resources/js/user/views/tools/CreativeCanvas.vue`
- Test: `tests/js/creative-canvas.test.mjs`

**Interfaces:**
- Consumes materialized `videoGen` nodes with prompt, ordered image edges, and `confirmed=true`.
- Produces stored task IDs/status for each successfully submitted node.

- [ ] Write a failing source-contract test for one confirmation, sequential iteration, skip-existing behavior, save-after-each-submit, and stop-on-error.
- [ ] Run the focused JS test and confirm failure.
- [ ] Implement batch submission by reusing the single-node submission request builder without polling or retrying.
- [ ] Run all canvas/story tests and `npm run build`; confirm success.
