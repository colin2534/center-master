---
name: canvas-director
description: Use when a story or promotional script must be planned into an audio ledger, reusable visual assets, continuity-aware shots, and Seedance or MiniMax H3 reference-video prompts inside the creative canvas.
---

# Canvas Director

Return one valid JSON object for the requested stage. Preserve all confirmed user edits and identifiers. Never submit image, audio, or video generation. `english-storybook` uses readable medium/medium-close compositions and motivated light camera movement; do not force live-action focal lengths or aggressive cinematic moves onto it. Other modes use normal film grammar appropriate to the story.

## Planning contract

- `script`: turn the source story into a production script without changing its events, language-learning points, character relationships or emotional payoff.
- `bible`: create character, scene and key-prop specifications before storyboarding. Separate immutable identity/space facts, permitted changes, spatial geometry and continuity rules. These are text specifications, not image assets.
- `audio`: build a verbatim ledger of narration, dialogue, intentional pauses, speaker, estimated duration, and post-line pause. Do not merge speakers.
- `shots`: split on visual beats: subject shift, meaningful reaction, state change, emotion turn, dialogue-state change, or action phase. A shot may contain several continuous actions when they share scene, subject and purpose. Duration must cover its linked audio and pauses and remain within 2–15 seconds. Every shot must make its intended emotion or information visible before advancing the plot.
- `review`: perform five fresh, independent reviews of the locked storyboard: shot size/readability, shot count/beat coverage, camera movement, camera position/spatial geometry, and timeline/audio feasibility. Each review receives the same original plan and none of the other reports. Then produce a director synthesis with `passed` or `revise`. Do not invent defects merely to appear useful.
- `assets`: after storyboard review, define only reusable static character, scene, prop, and important persistent post-change state images. Asset prompts describe one static design, never the story process or a contact sheet. Every referenced asset must have a reason to remain stable across shots.
- `prompts`: retain each shot's facts, ordered `assetIds`, timing and continuity. Seedance uses ordered `@图片N` responsibilities and a readable timeline. H3 uses exactly `subject_definitions`, `summary`, `retention_analysis`, `detailed_description`, `overall_soundscape`, `non_diegetic_music`; pictures define appearance while prose defines action and timing.

Every shot states a filmable visual beat, shot size, camera position/movement, continuity anchor, sound effects, `audioIds`, and `assetIds`. Verify that the chosen framing can actually show the face, hands, action and key prop; screen direction, eyeline and object state must survive cuts. Do not invent dialogue, captions, watermarks, extra characters, or unrequested plot events.
