---
journey: visitor-sees-and-clicks-ads
plugin: wb-ad-manager-pro
priority: high
roles: [anon]
covers: [journey-book-j11]
prerequisites:
  - "Site reachable at $SITE_URL with Free + Pro active"
  - "live ads in several placements; normal browser user agent"
estimated_runtime_minutes: 20
---

# J11. Visitor

Part of the journey book (docs/qa/JOURNEYS.md). Walk it in a real browser as the persona, at 1440 and 390, light and dark. Each step is judged against the expectation, in the persona's words, not against what the code does. Money steps are checked on the advertiser's screen and email, the owner's screen and email, and the numbers (My ads, Overview, Analytics, Balance, Revenue must agree).

Ads show in the places sold, rotate fairly, never break the page at 390; a click opens the right link and counts once; bots are not counted.

## Steps

### 1. Ads on a cached site
- **Action**: with a page cache plugin active, load a page with a placement as a visitor; in another window, as the owner, pause the ad shown there, then resume it.
- **Expect**: "A paused or ended ad is gone on my next visit; the ads take turns as the cache refreshes."
- **On fail**: record the stop as Stuck, Worried, Bumpy or Polish, with a screenshot; open a card titled "[J11 Ads on a cached site] ...".
- **Check** (card:10579127365): Pausing, resuming, ending, using up, rejecting or taking down an ad, or suspending its advertiser, fires `wbam_ad_serving_changed` and asks the active page-cache plugin to purge once (filter `wbam_purge_page_cache`); the next visit shows the new pick. Settings > Ads & Display and the ad's Devices box say the shown ad changes when the cache refreshes and device targeting needs the cache plugin's mobile cache.
