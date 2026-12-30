# Targeting and Scheduling

Each ad has boxes that control where, when and to whom it shows: **Display rules**, **Visitor conditions**, **Schedule** and **Geo targeting**. All of them are in the free plugin and are checked on every request before an ad is chosen. An ad shows only when every rule it has passes. Anyone who can edit ads sees a short reason on the page when an ad is held back.

## Display rules

Decide which pages an ad may appear on. Under **Show this ad on:** pick one of two modes.

- **All pages** - the default. The ad shows everywhere, except where you tick an exclusion under **Exclude from:** (special templates, single pages and posts, categories or tags). The **Pages and posts** box lists pages, posts and other public content; type to search, or scroll for more.
- **Specific pages** - the ad shows only where one of the choices under **Target by:** matches. Pick at least one, or the ad shows nowhere.

| Choice | What it matches |
|--------|-----------------|
| Selected pages | Individual pages you search for and pick |
| Special templates | Front page, Blog page, Archives, Search results, 404 Page |
| Content types | Every post, page or custom content type you tick |
| Categories | Posts in the category, and that category's archive |
| Tags | Posts with the tag, and that tag's archive |

## Visitor conditions

Target by who is viewing.

| Condition | Options |
|-----------|---------|
| Devices | Desktop, Tablet, Mobile (tick one or more; none ticked means all devices) |
| User status | All visitors, Logged in only, Logged out only |
| User roles | Tick the roles that should see it; none ticked means every role |

Device detection uses Client Hints where the browser sends them and falls back to the browser's user-agent. On a site with a page cache, turn on your cache plugin's separate mobile cache, or one saved copy of the page goes to every device.

## Schedule

Limit an ad to a time window. Leave a field empty for no limit.

| Field | Effect |
|-------|--------|
| Start date | The ad goes live on this date; empty starts it at once |
| End date | The ad stops after this date; empty runs it indefinitely |
| Days of week | Show only on the days you tick; none ticked means every day |
| Time of day | Show only between two times, in your site's timezone. An overnight window such as 22:00 to 06:00 works |
| Total views | Stop showing the ad once it has been shown this many times in total, across every visitor and placement |

When a **Total views** cap is set, the box shows how many views were delivered and what percent of the cap is used, and says when the cap is reached. Tick **Reset the delivered count on save** to start counting again. Start and end dates also clear your page cache at the right moment, so a cached page does not keep showing an ended ad.

## Geo targeting

Show or hide an ad by the visitor's country. It needs a location source, which is off until you choose one under **Settings -> Location** (see [Target ads by device and country](../how-to/000-target-ads-by-device-and-country.md)).

1. Open the **Geo targeting** box on the ad.
2. Tick **Enable geo targeting for this ad**.
3. Choose a **Targeting mode**: **Show only in selected countries** or **Show everywhere except selected countries**.
4. Pick the countries, and decide whether to **Show ad to visitors with unknown location**.

The country comes from a logged-in member's BuddyPress profile when it has one, otherwise from the visitor's IP address. Geo targeting in the free plugin is country-level.

## Limit how often one visitor sees an ad

The **Ad status** box has **Max views per visitor per day**: the most times a single visitor sees the ad in a day. Each copy on a page counts, so with a limit of 1 an ad placed twice on a page shows once. It is counted in a browser cookie and resets at midnight site time; a visitor who blocks cookies is not capped. It works with a page cache too: the visitor's own browser counts the views and takes the ad out once the limit is reached. With a cache run by your host or CDN, a page saved for a visitor who already reached the limit can be missing the ad until that cache refreshes. Leave it empty for no limit.

## Next steps

- [Rotation and Split Testing](020-rotation-and-split-testing.md)
- [Settings](../usage/010-settings.md) - the geo provider and global display options.
