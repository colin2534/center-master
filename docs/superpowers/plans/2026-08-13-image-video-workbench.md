# Image and Video Workbench Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the separate image/video entry experience with a unified image-video generation workbench modeled on the supplied reference layout.

**Architecture:** Rebuild `VideoHub.vue` as the shared top-level workbench with image/video tabs. Reuse the existing image endpoint and the existing configured video task endpoints, while keeping the established specialist workbenches as lower-page entry cards. Preserve the standalone image route for compatibility.

**Tech Stack:** Vue 3, TypeScript, Tailwind CSS, Laravel 12, existing image and video generation controllers.

## Global Constraints

- Preserve existing billing, generation records, and API credentials.
- Follow `design-model.yaml`: restrained teal palette, 8px cards, Lucide icons, no decorative gradients or nested cards.
- Support desktop, tablet, and 390px mobile widths.
- Do not add fake showcase cases when no real cases exist.

---

### Task 1: Unified generation surface

**Files:**
- Modify: `resources/js/user/views/tools/VideoHub.vue`

- [ ] Build image/video segmented modes, prompt input, reference image upload, model, resolution, aspect ratio, duration, generation state, result preview, download, and task refresh.
- [ ] Keep specialist video workbench entry cards below the direct generation area.
- [ ] Verify responsive layout and empty/loading/error states.

### Task 2: Navigation and route naming

**Files:**
- Modify: `resources/js/user/views/panel.vue`
- Modify: `resources/js/user/router/index.ts`

- [ ] Rename the direct video entry to `视频工作台`.
- [ ] Rename the image generation group to `图片视频生成` while retaining its existing child routes.

### Task 3: Expanded image ratios

**Files:**
- Modify: `app/Http/Controllers/User/ImageStudioController.php`
- Modify: `resources/js/user/views/tools/ImageStudio.vue`

- [ ] Accept the complete workbench ratio set through the existing `aspect_ratio` normalization path.
- [ ] Map each ratio to a supported upstream base size and normalize the returned result to the chosen ratio.
- [ ] Run PHP syntax checks and the Vite production build.
