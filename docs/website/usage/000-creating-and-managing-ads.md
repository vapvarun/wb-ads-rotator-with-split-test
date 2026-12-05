# Creating and Managing Ads

This is the full ad edit workflow. Ads live under **WB Ad Manager -> Ads** and behave like a custom post type - each ad is one post with its own metaboxes.

![The Ads list with impressions, clicks, and status](../images/ads-list.webp)

## The ad edit screen

When you add or edit an ad you get these metaboxes:

| Metabox | What it holds |
|---------|---------------|
| Ad Settings | The ad type and its creative fields |
| Preview | A live preview (appears after the first save) |
| Placements | Checkboxes for every location the ad may appear |
| Ad Status (sidebar) | Enabled toggle, Priority (1-10) with the share of impressions it wins, max views per visitor per day, impression cap |
| Sizing (sidebar) | Responsive or a fixed size; for AdSense ads this is the unit's size |
| Display Rules | Which pages the ad may show on |
| Visitor Conditions | Device, login status, and role targeting |
| Schedule | Start/end dates, days of week, time of day |
| Geo Targeting | Country include/exclude |

## Create an ad

1. **WB Ad Manager -> Ads -> Add New**.
2. Enter a **Title** (internal reference).
3. Choose an ad type and fill in its content - see [Ad Types](../features/000-ad-types.md).
4. Check placements.
5. Set Priority and any caps in **Ad Status**.
6. Add targeting and scheduling if you need it.
7. **Publish**.

## Enable, disable, and schedule

- **Enabled toggle** (Ad Status metabox) turns an ad on or off without deleting it. A disabled ad never serves, even if published.
- **Schedule** dates make an ad go live and expire automatically.
- Trashing or deleting an ad removes it from rotation and refreshes the placement counts.

## Organize ads with Ad Tags

Ads support a flat **Ad Tags** taxonomy (**WB Ad Manager -> Ad Tags**). Tag ads by sponsor, season, or campaign so you can find, pause, or hand off a sponsor's whole set at once. Tags are admin-only and have no public archive.

## Track performance

The Ads list shows impressions and clicks per ad. The **Ad Status** box on each ad says how many ads share its placements and its share of impressions. For deeper numbers use **Analytics** in WB Ad Manager Pro, or the [Analytics REST endpoints](../developer-guide/000-rest-api.md).

An impression is counted when at least half of the ad is on screen for one second, once per page view, and a click once per ad per page view. A hidden ad (a sidebar the theme hides on phones, a popup that never opens) is never counted, and neither are your own views as an administrator or search engine bots. Views over the per-visitor hourly limit are left out of every report. Days counted before version 3.2.0 recorded no placement, so per-placement reports show them as **Before 3.2.0 (placement not recorded)**.

## Next steps

- [Rotation and Split Testing](../features/020-rotation-and-split-testing.md)
- [Settings](010-settings.md)
