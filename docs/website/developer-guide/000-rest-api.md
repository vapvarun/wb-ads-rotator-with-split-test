# REST API

WB Ad Manager exposes a REST API under the namespace `wbam/v1`. Admin routes require the `manage_options` capability (they return a 403 `WP_Error` otherwise). Public routes are open; tracking routes are IP rate-limited and need the ad's view key.

Since 3.2.0 the tracking routes refuse a call without `k`. A headless client built before 3.2.0 can be allowed for the 3.2.x releases with `add_filter( 'wbam_allow_keyless_track', '__return_true' );`, but keyless calls can be sent by anyone for any ad, so read `data-wbam-k` from the ad markup (or the `/ads/serve` HTML) instead.

Base URL: `/wp-json/wbam/v1`

## Ads

| Method | Path | Access | Purpose |
|--------|------|--------|---------|
| GET | `/ads` | Public | List published, enabled ads (`per_page` 1-100 default 20, `page`) |
| POST | `/ads` | `manage_options` | Create an ad (`title` required; `status` publish, draft or pending, default publish). An ad missing a required setting, such as AdSense without a Slot ID, is kept as a draft and the response carries a `notice` saying why |
| GET | `/ads/serve` | Public | Rendered ad HTML for a placement (`placement` required, `post_id`, `page_url`) |
| GET | `/ads/placements` | Public | Selectable placement types (respects the site gate) |
| GET | `/ads/types` | Public | Available ad types |
| POST | `/ads/track` | Public (60/min per IP) | Record `impression`/`click` (`ad_id`, `event_type` and `k` required, `placement`, `pv`). `k` is the rendered ad's view key, its `data-wbam-k` attribute; a call without it gets a 403. An event counts once per ad per `pv` (page-view token) |
| GET | `/ads/{id}` | `manage_options` | Get one ad with full meta |
| PUT/PATCH | `/ads/{id}` | `manage_options` | Update an ad |
| DELETE | `/ads/{id}` | `manage_options` | Delete an ad |
| GET | `/ads/{id}/stats` | `manage_options` | Per-ad impressions/clicks/CTR (optional `start_date`/`end_date`) |
| POST | `/ads/{id}/duplicate` | `manage_options` | Duplicate an ad (saved as draft) |

## Analytics

| Method | Path | Access | Purpose |
|--------|------|--------|---------|
| GET | `/analytics/overview` | `manage_options` | Totals plus top ads (`limit` 1-50 default 10, optional dates) |
| GET | `/analytics/ads/{id}` | `manage_options` | Per-ad stats with by-placement breakdown |
| GET | `/analytics/daily` | `manage_options` | Daily time-series (`start_date` + `end_date` required, optional `ad_id`) |
| POST | `/analytics/track` | Public (60/min per IP) | Alternate event-tracking path, same parameters and rules as `/ads/track` |

## Links

| Method | Path | Access | Purpose |
|--------|------|--------|---------|
| GET | `/links` | `manage_options` | List links (filters: `status`, `link_type`, `category_id`, `search`, `per_page`, `page`) |
| POST | `/links` | `manage_options` | Create a link (`name` + `destination_url` required) |
| GET | `/links/categories` | `manage_options` | List link categories |
| POST | `/links/categories` | `manage_options` | Create a category (`name` required) |
| GET | `/links/{id}` | `manage_options` | Get one link |
| PUT/PATCH | `/links/{id}` | `manage_options` | Update a link |
| DELETE | `/links/{id}` | `manage_options` | Delete a link |
| GET | `/links/{id}/stats` | `manage_options` | Total and unique clicks (optional dates) |
| POST | `/links/{id}/track` | Public (30/min per IP) | Record a link click (optional `referrer`) |
| GET | `/partnerships` | `manage_options` | List partnership inquiries (`status`, `per_page`, `page`) |
| PUT/PATCH | `/partnerships/{id}` | `manage_options` | Update status (`status`: pending/accepted/rejected/spam; optional `owner_reply`, shown to the requester and sent in the email; optional `admin_notes`, internal only) - fires the matching emails |

## Settings

| Method | Path | Access | Purpose |
|--------|------|--------|---------|
| GET | `/settings` | `manage_options` | Get all settings |
| PUT/PATCH | `/settings` | `manage_options` | Merge and save settings (`settings` object required) |
| GET | `/settings/display` | `manage_options` | Get the display subset (`ad_label`, `ad_label_position`) |
| PUT/PATCH | `/settings/display` | `manage_options` | Update the display subset (only those two keys) |

## Email Captures

| Method | Path | Access | Purpose |
|--------|------|--------|---------|
| GET | `/email-captures` | `manage_options` | Paginated captured emails, newest first (`page`, `per_page` default 25 max 200; `X-WP-Total` / `X-WP-TotalPages` headers) |

## Next steps

- [Hooks and Filters](010-hooks-and-filters.md)
- [Abilities API](030-abilities-api.md)
