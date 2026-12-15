# Common Issues

Work through the quick fixes first, then the specific sections.

## Quick fixes

1. Clear caches - browser, WordPress page cache, and CDN.
2. Flush permalinks - **Settings -> Permalinks -> Save Changes** (needed after changing the link prefix).
3. Test in an incognito window to rule out per-visitor daily limits (they reset at midnight, site time).
4. Temporarily deactivate other plugins to check for conflicts.

## Plugin will not activate

- Confirm PHP 8.1+ (**Tools -> Site Health -> Info -> Server**).
- Confirm WordPress 6.9+.
- Raise the PHP memory limit to 128MB+.
- Check the error log for the specific fatal message.

## Menu not appearing

- Clear the browser cache and refresh.
- Log out and back in.
- Confirm the user has administrator (`manage_options`) capabilities.

## Ads on a cached site

A page cache (WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Optimizer, Cloudflare APO or your host's cache) saves each page with the ad it showed. Visitors then see that ad until the cache refreshes, so rotation between ads moves at the pace of your cache.

When an ad goes live, is paused or resumed, ends, uses up its views or is taken down, the plugin clears the ad from WordPress's object cache and asks the active cache plugin to clear its saved pages, so the change shows on the next visit. Start and end dates do the same at the moment they pass (WordPress cron runs on the next visit).

- **Device targeting** needs your cache plugin's separate mobile cache (in WP Rocket: **Separate cache files for mobile devices**; in LiteSpeed Cache: **Cache Mobile**). Without it one saved copy goes to every device.
- **Day and time windows** change when the cache refreshes.
- A cache this plugin does not know can clear itself on the `wbam_ad_serving_changed` action (see [Hooks and Filters](../developer-guide/010-hooks-and-filters.md)).

## Ads not showing

Open **Ad Manager -> Ads -> All Ads** first: the **Status** column says Live, Scheduled, Ended, Not showing, Off, Draft or Waiting for review, with the reason (for example "Display Rules say "Specific pages" but nothing is picked."). Anyone who can edit ads also sees the reason on the page where a shortcode, block or widget shows nothing. Otherwise check each item:

- The ad is **Published**, not Draft.
- The ad is **On** in its **Ad status** box (an ad that is Off never shows).
- At least one placement is checked, or you are using a shortcode with the correct ID.
- The start date has passed and the end date has not.
- The ad's **Max views per visitor per day** (**Ad status** box) or **Total views** (**Schedule** box) has not been reached - test in incognito.
- **Hide from administrators** or **Hide from logged-in users** is not hiding the ad from you (**Settings -> Ads & display -> Who sees ads**).
- The placement's **On** box is ticked under **Settings -> Ads & display -> Placements**, and the ad's size fits it when **Format matching** is on.
- **Maximum ads per page** has not already been reached on that page.

Debug: try `[wbam_ad id="123"]` directly on a page, and view the page source to see whether the ad container renders.

## Shortcode shows as plain text

- Confirm the plugin is active.
- Check the spelling: `wbam_ad`, not `wbam-ad`.
- Remove stray spaces inside the shortcode.
- Switch to a default theme temporarily to rule out a theme issue.

## Same ad always shows

- Only one ad is assigned to that placement - add more ads with the same placement checked.
- Aggressive page caching is serving a cached pick - clear caches and test in incognito.

## Clicks or impressions not tracking

- Test in incognito - ad blockers can interfere with the tracking request.
- Check the browser console for JavaScript errors.
- Confirm the tracking request is not blocked by a CDN or security plugin (the tracking routes are rate-limited per IP).

## Short links 404 or redirect unexpectedly

- Links published under an earlier **Link URL prefix** keep working; if a new prefix 404s, flush permalinks once.
- Check **Settings -> Links -> Inactive link action** - an expired or inactive link follows that setting (404, home, or custom URL).

## Partnership form submits but nothing happens

- Check the browser console for JavaScript errors.
- The same email and website URL cannot send another request within 24 hours; the form then says "You sent a request recently" and how long to wait.
- Confirm WordPress can send email (the accept/reject flow relies on it).

## Still stuck?

Gather the plugin version, WordPress version, PHP version, and the exact steps to reproduce, then contact support.
