# Creating and Managing Ads

This is the full ad workflow. Ads live under **Ad Manager -> Ads -> All Ads** and behave like a custom post type: each ad is one post with its own boxes on the edit screen.

![The Ads list showing each ad's title, type, placements, views, clicks and status](../images/ads-list.webp)

## The ad edit screen

When you add or edit an ad you get these boxes:

| Box | What it holds |
|-----|---------------|
| Ad settings | The ad type (shown as icon cards) and its creative fields |
| Preview | A preview of the ad (appears after the first save; closed by default on a new install) |
| Placements | Tick every location the ad may appear, plus any settings that location needs |
| Display rules | Which pages the ad may show on |
| Visitor conditions | Device, login status and role targeting |
| Geo targeting | Country include or exclude |
| Ad status (sidebar) | **On** or **Off**, **Priority** (1-10) with the share of views it wins, **Max views per visitor per day** |
| Sizing (sidebar) | Responsive or a fixed size; for AdSense ads this is the unit's size |
| Schedule (sidebar) | Start and end dates, days of the week, time of day, and a **Total views** cap |
| Use this ad (sidebar) | The ad's shortcode with a Copy button, plus how to use the WB Ad block or widget |

You can drag, collapse or hide any box with WordPress's own screen controls.

## Create an ad

1. Go to **Ad Manager -> Ads -> All Ads -> Add New Ad**.
2. Enter a **Title**. It is for you only.
3. Choose an ad type and fill in its content - see [Ad Types](../features/000-ad-types.md).
4. Tick placements.
5. Set **Priority** and any caps in **Ad status**.
6. Add targeting and scheduling if you need it.
7. Click **Publish**. Publishing turns the ad **On**.

If an ad is missing something it needs, such as an AdSense ad with no ad unit ID, it is saved as a draft and the page tells you what to add.

## Turn ads on and off

- **On / Off** in the **Ad status** box switches an ad without deleting it. An ad that is Off never shows, even when published.
- On the Ads list, the row action **Turn on** or **Turn off** does the same in one click.
- To change many ads, tick them and use the bulk actions **Enable ads** or **Disable ads**. Ads waiting for review are left unchanged and the page says how many.
- **Schedule** dates make an ad go live and end on its own.
- Trashing or deleting an ad removes it from rotation, and your page cache is cleared so it disappears from cached pages.

## Find ads on the list

The Ads list shows **Type**, **Placements**, **Views**, **Clicks** and **Status** for each ad. The **Status** badge reads Live, Scheduled, Ended, Not showing, Off, Draft or Waiting for review, with a one-line reason when an ad is not live. Filter by on or off, by ad type, by placement and by ad tag; sort by type or status. Numbers include views and clicks that have already been summarised, so they do not drop as old detail is cleaned up.

## Organize ads with Ad Tags

Ads support a flat **Ad tags** taxonomy (**Ad Manager -> Ads -> Ad Tags**). Tag ads by sponsor, season or campaign so you can find, pause or hand off a sponsor's whole set at once. Tags are admin-only and have no public page.

## Track performance

The **Views** and **Clicks** columns give each ad's totals. The **Ad status** box on each ad says how many other ads share its placements and about what share of views it wins. For charts and revenue use **Analytics** in WB Ad Manager Pro, or the [Analytics REST endpoints](../developer-guide/000-rest-api.md).

A view is counted when at least half of the ad is on screen for one second, once per page view, and a click once per ad per page view. A hidden ad (a sidebar the theme hides on phones, a popup that never opens) is never counted, and neither are your own views as an administrator or search engine bots. Views over the per-visitor hourly limit are left out of every report. Days counted before version 3.2.0 recorded no placement, so per-placement reports show them as **Earlier (placement not recorded)**.

## Next steps

- [Rotation and Split Testing](../features/020-rotation-and-split-testing.md)
- [Settings](010-settings.md)
