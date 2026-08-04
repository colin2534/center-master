# Copywriting Center Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build an independent copywriting center between the material library and content production, plus reusable product management under the asset knowledge base.

**Architecture:** Store products and copywriting documents in user-owned tables. Preserve many-to-many source material relationships and immutable source snapshots. Direct import remains free and idempotent; AI rewrite uses the configured chat integration and existing unified billing.

**Tech Stack:** Laravel 12, Eloquent, MySQL/SQLite tests, Vue 3, TypeScript, Axios, Tailwind CSS, Lucide icons, Vite.

## Global Constraints

- All records and relationships must be isolated by authenticated `user_id`.
- Only materials with `status=library` can become copywriting sources.
- Direct import uses `cleaned_text`, then `transcript`, then `original_text`, and does not charge.
- AI failures must not charge and must not expose upstream provider names or URLs.
- Existing material, product asset, content production, and tool routes must remain compatible.
- Desktop uses a wide, information-dense layout; mobile must remain usable without overlapping controls.

---

### Task 1: Product and Copywriting Persistence

**Files:**
- Create: `database/migrations/2026_08_04_000001_create_products_table.php`
- Create: `database/migrations/2026_08_04_000002_create_copywriting_documents_table.php`
- Create: `database/migrations/2026_08_04_000003_create_copywriting_document_materials_table.php`
- Create: `app/Models/Product.php`
- Create: `app/Models/CopywritingDocument.php`
- Modify: `app/Models/ContentMaterial.php`
- Test: `tests/Feature/CopywritingCenterTest.php`

**Interfaces:**
- Produces `Product`, `CopywritingDocument`, `CopywritingDocument::materials()`, and `ContentMaterial::copywritingDocuments()`.

- [ ] Write a failing database test creating a user-owned product and a document linked to two materials in position order.
- [ ] Run `php artisan test tests/Feature/CopywritingCenterTest.php` and verify missing-table/model failure.
- [ ] Add migrations, fillable fields, casts, and relationships.
- [ ] Re-run the focused test and verify it passes.

### Task 2: Product Management API

**Files:**
- Create: `app/Http/Controllers/User/ProductController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/ProductManagementTest.php`

**Interfaces:**
- Produces REST endpoints at `/user/products` for list, create, update, and delete.

- [ ] Write failing tests for ownership isolation, validation, update, and referenced-product deletion rejection.
- [ ] Run the focused test and verify route/controller failures.
- [ ] Implement user-scoped CRUD and return stable JSON fields.
- [ ] Re-run the focused test and verify all product cases pass.

### Task 3: Copywriting API and AI Generation

**Files:**
- Create: `app/Http/Controllers/User/CopywritingController.php`
- Create: `app/Services/Copywriting/CopywritingGenerationService.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/CopywritingCenterTest.php`

**Interfaces:**
- Produces `/user/copywriting-documents`, `/direct-import`, `/generate`, and `/options` endpoints.
- `CopywritingGenerationService::generate(User $user, array $materials, array $context, string $model, array $settings): array` returns `title`, `content`, `model`, and billing metadata.

- [ ] Write failing tests for direct-import precedence, idempotency, user isolation, multi-source snapshots, and generation input validation.
- [ ] Run focused tests and verify expected failures.
- [ ] Implement list/detail/create/update/delete, direct import, selection options, and source attachment.
- [ ] Implement chat generation through the active chat integration; charge with existing `YunwuBilling` only after a valid result.
- [ ] Re-run focused tests and verify all cases pass.

### Task 4: Product and Copywriting Pages

**Files:**
- Create: `resources/js/user/views/assets/ProductManagement.vue`
- Create: `resources/js/user/views/copywriting/CopywritingLibrary.vue`
- Create: `resources/js/user/views/copywriting/CopywritingCreate.vue`
- Modify: `resources/js/user/views/assets/MaterialCenter.vue`
- Modify: `resources/js/user/router/index.ts`

**Interfaces:**
- Product page consumes `/user/products`.
- Library consumes `/user/copywriting-documents` and provides filters, edit, copy, delete, and new-document navigation.
- Create page consumes `/user/copywriting-documents/options` and posts direct/manual/AI results.

- [ ] Add routes and build the product table with create/edit/disable/delete states.
- [ ] Build the copywriting list and responsive filters with a top-right “新建文案” command.
- [ ] Build the two-step creation flow: source/context/model configuration, generation review, manual edit, and confirm-to-library.
- [ ] Add “直接入文案库” and “创建文案” to library material rows and detail actions.
- [ ] Run `npm run build` and fix all TypeScript/template errors.

### Task 5: Navigation, Regression, and Delivery

**Files:**
- Modify: `resources/js/user/views/panel.vue`
- Modify: `resources/js/user/views/index.vue` when labels are present.
- Test: focused feature tests plus frontend production build.

**Interfaces:**
- Navigation order is Asset Knowledge Base, Material Center, Copywriting Center, Omnichannel Marketing, AI+ New Media.

- [ ] Rename first-level menus and insert Product Management and Copywriting Library children on desktop and mobile.
- [ ] Run `php artisan route:list` for product and copywriting routes.
- [ ] Run focused PHP tests and `npm run build`.
- [ ] Run `git diff --check`, review changed files, commit, push, deploy, and verify HTTP 200.

