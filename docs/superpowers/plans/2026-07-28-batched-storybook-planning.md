# Batched Animated Storybook Planning Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make long animation storybook script planning reliable without changing the user's one-click workflow or losing whole-story context.

**Architecture:** Keep the existing single-call path for very short scripts. For longer scripts, request one compact global story plan containing assets, publishing fields, and continuity guidance, then request small sequential shot batches. Every batch receives the complete numbered script, confirmed style, global plan, and prior generated shot facts; the controller merges all batches and runs the existing full-plan validation before charging or returning data.

**Tech Stack:** Laravel 12, Laravel HTTP client, Pest feature tests, existing `StorybookVideoController` and `YunwuBilling`.

## Global Constraints

- The browser still makes one `POST /user/animated-storybook-video/story-plan` request.
- No local heuristic planner or silent fallback content is allowed.
- Every shot batch receives the full script and the same global assets.
- Existing drafts and generated media are not modified by this backend change.
- A failed plan is not charged to the website user's wallet.

---

### Task 1: Prove Long Scripts Use Context-Preserving Batches

**Files:**
- Create: `tests/Feature/AnimatedStorybookBatchedPlanTest.php`
- Modify: `config/ai_gateway.php`

**Interfaces:**
- Consumes: `POST /user/animated-storybook-video/story-plan`
- Produces: configuration key `ai_gateway.storybook_plan_batch_size`

- [ ] **Step 1: Write the failing feature test**

Create an eight-line script and fake three upstream responses: one global plan, shots 1-4, and shots 5-8. Assert the final response contains all eight ordered shots, every batch request contains the full script and global assets, and the second batch contains prior shot facts.

- [ ] **Step 2: Run the focused test and verify failure**

Run:

```bash
php artisan test tests/Feature/AnimatedStorybookBatchedPlanTest.php
```

Expected: failure because the current controller sends one monolithic request.

- [ ] **Step 3: Add batch-size configuration**

Add:

```php
'storybook_plan_batch_size' => max(2, (int) env('STORYBOOK_PLAN_BATCH_SIZE', 5)),
```

- [ ] **Step 4: Re-run the focused test**

Expected: still failing until Task 2 implements batching.

### Task 2: Generate And Merge The Batched Plan

**Files:**
- Modify: `app/Http/Controllers/User/StorybookVideoController.php`
- Test: `tests/Feature/AnimatedStorybookBatchedPlanTest.php`

**Interfaces:**
- Consumes: complete script, style anchor, current asset summary, batch size.
- Produces: the same normalized `{assets, shots, publish, billing}` response shape as before.

- [ ] **Step 1: Extract the upstream JSON request boundary**

Add a private method that posts Chat messages with connection retries, validates HTTP success, decodes `choices.0.message.content`, and returns both decoded JSON and usage billing.

- [ ] **Step 2: Add compact global planning**

Request only:

```php
[
    'assets' => [...],
    'publish' => [...],
    'story_summary' => '...',
    'continuity_rules' => ['...'],
]
```

Normalize assets and publish fields before using them in shot batches.

- [ ] **Step 3: Add sequential shot batches**

For each chunk, request only the chunk's shots. Include:

```php
[
    'complete_script_lines' => $numberedLines,
    'global_plan' => $globalPlan,
    'previous_shot_facts' => $previousShotFacts,
    'requested_range' => ['start' => $start, 'end' => $end],
]
```

Append validated batch shots and carry their `story_fact` values into the next request.

- [ ] **Step 4: Merge and run existing validation**

Build a complete decoded plan from global assets, all shots, and publish fields, then call `normalizeAnimatedStoryPlan()` and `assertPlanMatchesCurrentScript()`.

- [ ] **Step 5: Combine billing metadata**

Use `YunwuBilling::combine()` across the global request and every shot-batch request so the existing charging method records one website transaction only after complete success.

- [ ] **Step 6: Run the focused test**

Expected: PASS with three upstream requests and eight ordered shots.

### Task 3: Regression Verification

**Files:**
- Test: `tests/Feature/ConsumptionRecordsTest.php`
- Test: `tests/Feature/StorybookBalanceGuardTest.php`
- Test: `tests/Feature/AnimatedStorybookPlanTimeoutTest.php`

**Interfaces:**
- Consumes: existing short-script single-call behavior and balance guards.
- Produces: verified compatibility.

- [ ] **Step 1: Run all storybook planning tests**

```bash
php artisan test tests/Feature/AnimatedStorybookBatchedPlanTest.php tests/Feature/AnimatedStorybookPlanTimeoutTest.php tests/Feature/ConsumptionRecordsTest.php tests/Feature/StorybookBalanceGuardTest.php
```

- [ ] **Step 2: Run PHP syntax validation**

```bash
php -l app/Http/Controllers/User/StorybookVideoController.php
php -l config/ai_gateway.php
```

- [ ] **Step 3: Run the production frontend build**

```bash
npm run build
```

- [ ] **Step 4: Perform one real local planning request**

Use a representative multi-shot script through the local website endpoint, verify a `200` response with the correct shot count, and inspect the local log for transport failures.
