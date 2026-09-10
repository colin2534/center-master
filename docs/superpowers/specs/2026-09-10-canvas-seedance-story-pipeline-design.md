# Canvas Seedance Story Pipeline Design

## Goal

Add a general-purpose story script node to the existing infinite canvas. It turns a full script into confirmed 10-15 second generation clips, prepares reusable assets, composes Seedance multi-reference prompts, and then creates/submits persistent video nodes in batches.

## Scope

- General video stories; no fixed genre, visual style, action level, or dialogue type.
- Seedance prompt output only in this release. H3 prompt conversion is a later adapter.
- Default target is Youkou `seedance2.0特惠版`; the existing model selector remains authoritative.
- Planning never submits image, audio, or video jobs.
- Paid video jobs require one explicit batch confirmation. No automatic retries.

## User Flow

1. Add a `脚本分析` node and paste the complete story plus optional style direction.
2. Open the node's three-step workspace.
3. **确认镜头:** generate and edit a table containing shot number, duration, visual description, shot size, lighting, narration/dialogue, sound, camera, referenced asset IDs, and prompt status. Prefer 10-15 seconds; shorter clips require a hard scene break or generation-complexity reason. Spoken text and pauses must fit.
4. **准备资产:** deduplicate characters, scenes, key props, state references, and opening frames. Each asset may reuse a connected canvas image, use a local upload, or remain a generation placeholder. Incidental details are not blocking assets.
5. **合成提示:** generate an editable Seedance prompt for every confirmed shot. Every ordered image gets exactly one explicit `@图片N` role. A composed opening frame is first when available; character sheets are identity references rather than implicit opening frames. Timestamp beats cover the whole clip, with one camera instruction per beat and an explicit end state.
6. Materialize confirmed assets and shots as ordinary canvas nodes. The user can submit one node or batch-submit all ready nodes.

## Data Model

The script node stores its complete planning state inside `node.data.storyPlan` so existing canvas persistence and revision control remain sufficient:

- `script`, `style`, `stage`
- `assets[]`: `id`, `name`, `kind`, `role`, `description`, `prompt`, `url`, `confirmed`
- `shots[]`: `id`, `duration`, `description`, `shotSize`, `lighting`, `speech`, `sound`, `camera`, `assetIds`, `startState`, `endState`, `prompt`, `confirmed`
- `confirmed`: `shots`, `assets`, `prompts`

No new database table is required for the MVP.

## Architecture

- Extend the canvas node vocabulary with `storyScript`.
- Put deterministic validation, invalidation, prompt assembly, and graph materialization in a small `canvas-story-pipeline.mjs` module.
- Add one authenticated planning endpoint with three stages: `shots`, `assets`, and `prompts`. Reuse the configured chat provider and existing safe billing/error conventions.
- Add a focused three-step drawer/dialog to `CreativeCanvas.vue`; do not duplicate the standalone narrated-storybook page.
- Batch submit invokes the existing video endpoint sequentially, saves each returned task ID immediately, skips already submitted nodes, and stops on the first failure.

## Safety and State

- Changing script invalidates all three confirmations.
- Changing shots invalidates assets and prompts; changing an asset URL/order invalidates prompts only.
- Existing generated results and task history are retained.
- Reference order is stored visibly on every video node and is the exact API `images` order.
- Batch submission shows ready/skipped counts before confirmation and never polls automatically.

## Verification

- Unit tests cover duration grouping, reference ordering, invalidation, Seedance prompt structure, and graph creation.
- Feature tests cover stage validation, no media submission during planning, and safe structured responses.
- Canvas tests cover the new node, three steps, prompt materialization, and sequential batch submission.
- Production build must succeed.
