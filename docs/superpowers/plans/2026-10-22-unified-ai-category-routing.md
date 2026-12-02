# Unified AI category routing implementation

Spec: ../specs/2026-10-22-unified-ai-category-routing-design.md

Local only; preserve business data, billing and existing task snapshots. No paid requests, deployment or credential commits.

1. Test and implement seven-category provider configuration: read-only lookups, category-wide defaults, model labels, secret redaction and transactional CRUD. Files: AiApiIntegration, ApiIntegrationController, migration, ApiIntegrations.vue. Verify targeted Pest tests and frontend build.
2. Test and implement category-only routing at gateway, planning, vision, image, ASR, TTS and local/cloud video boundaries. Preserve authorization and billing. Verify HTTP-fake request contracts and existing related tests.
3. Add explicit idempotent local initializer preserving retained credentials, initialize nine records, retire old catalog routes/config rows. Do not remove historical task/material records. Verify initializer twice and inspect redacted state.
4. Build, test, responsive checks (1440/1024/390), review complete diff. Report unresolved/pre-existing failures precisely.

Progress: implementation not started. Shared interface: all consumers use category default, never caller model to select supplier. Historical tasks retain their original configuration snapshots.
