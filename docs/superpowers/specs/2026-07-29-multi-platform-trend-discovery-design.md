# Multi-platform Trend Discovery

## Goal

Replace the single-platform trend switcher with a dense multi-platform dashboard
that is useful immediately on page load. Persist trend history in the website's
database so ranking movement, time on list, cross-platform reach, and keyword
matches survive refreshes and can later feed topic selection and content creation.

## Scope

- Show multiple platform hot lists on one page, grouped by content category.
- Use DailyHot-compatible JSON endpoints for broad public hot-list coverage.
- Keep TikHub as a supported source for platform-specific lists where needed.
- Cache current lists in the database and refresh only stale or explicitly
  requested sources.
- Store every successful list snapshot and its entries.
- Aggregate entries into canonical topics using normalized titles.
- Expose compact trend signals in each list card.
- Keep hotspot review separate from material-library admission and creation.

Account tracking, material detail collection, publishing, and post-publication
analytics remain outside this change.

## Data Model

### `content_trend_topics`

One canonical topic shared across platforms:

- canonical key and representative title
- first and last seen timestamps
- total appearances and distinct platform count
- best rank and current cross-platform score
- matched keyword groups and matched keywords

### `content_trend_snapshots`

One successful platform-list collection:

- provider, platform, list type, source title
- captured time, upstream update time, item count
- status and optional error message

### `content_trend_entries`

One ranked item in one snapshot:

- topic and snapshot references
- platform identity, external ID, title, summary, URL
- current and previous rank plus rank delta
- numeric heat and display heat label
- matched keyword groups and keywords
- captured time

## Trend Rules

- `rank_delta = previous_rank - current_rank`; positive means rising.
- Duration is calculated from topic `first_seen_at` to `last_seen_at`.
- Platform count uses distinct platforms where the canonical topic has appeared.
- Cross-platform score combines platform count, best rank, duration, and repeat
  appearances, capped at 100. It is a prioritization signal, not a claim about
  platform-provided popularity.
- Keyword hits use a configurable general-purpose dictionary such as education,
  finance, technology, entertainment, society, health, consumption, and emotion.

## API

`GET /user/content-trends`

- Without `platform`, returns the full dashboard grouped into sections.
- `refresh=1` refreshes configured sources before returning.
- `platforms=weibo,zhihu` limits refresh/query scope for testing and targeted use.
- The legacy `platform` and `list_type` query remains supported.

The dashboard returns source-level errors without failing the whole page.

## Interface

- Header: search, keyword filter, refresh-all command, last refresh time.
- Summary strip: active topics, rising topics, cross-platform topics, keyword hits.
- Main area: responsive four-column dense hot-list cards, without nested page cards.
- Each platform card shows its title, list type, update time, and top items.
- Each item can show rise/fall, duration, cross-platform count, heat, and keyword
  hit labels.
- Platform failures stay inside their own card with a retry action.

## Reliability

- Public hot-list failures do not erase the latest successful snapshot.
- Auto refresh occurs only when a source has no data or its latest snapshot is stale.
- Explicit refresh bypasses upstream cache where supported.
- Database reads remain available when an upstream source is temporarily unavailable.
- Provider URLs and proxy settings are configurable through server environment
  variables and are never exposed as secrets to the browser.

## Verification

- Feature tests cover initial collection, rank movement, duration, keyword hits,
  cross-platform aggregation, stale-data fallback, and the legacy endpoint.
- Frontend production build must pass.
- Local database migration and authenticated endpoint smoke tests must pass.
