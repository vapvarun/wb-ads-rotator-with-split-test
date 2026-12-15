# Frequently Asked Questions

## How do I create an ad?

Go to **Ad Manager -> Ads -> All Ads -> Add New Ad**. Enter a title, choose an ad type, add your content, check placements, and publish. See [Quick Setup](../getting-started/010-quick-setup.md).

## How do I display an ad with a shortcode?

Use `[wbam_ad id="123"]`, where `123` is the ad ID. For several ads: `[wbam_ads ids="1,2,3"]`. See [Ad Shortcodes](../shortcodes/000-ad-shortcodes.md).

## How many ads can I create?

Unlimited. There is no ad cap in the free plugin.

## How does rotation work?

When several ads share a placement, the plugin picks one at weighted random based on each ad's Priority (1-10). Higher priority means a larger share of views. See [Rotation and Split Testing](../features/020-rotation-and-split-testing.md).

## Can I A/B test ads?

Yes. Run two or more ads on the same placement at equal priority, then compare their **Views** and **Clicks** on the Ads list. The **Ad status** box on each ad says how many ads share its placements and its share of views. WB Ad Manager Pro adds true A/B tests with a traffic split between an original ad and its variants, plus a statistical significance readout to help you pick the winner.

## Does this support Google AdSense?

Yes. Set your Publisher ID under **Settings -> Ads & display -> Google AdSense**, then create AdSense ad types. The AdSense script is managed automatically and loads once per page. See [Google AdSense](../integrations/030-google-adsense.md).

## Does this work with BuddyPress and bbPress?

Yes. When BuddyPress or bbPress is active, extra placements register automatically. See [BuddyPress](../integrations/000-buddypress.md) and [bbPress](../integrations/010-bbpress.md).

## Can I schedule ads?

Yes. Set start/end dates, specific days of the week, and a time-of-day range per ad in the **Schedule** box. See [Targeting and Scheduling](../features/030-targeting-and-scheduling.md).

## Which geo-targeting providers are supported?

Two, and geolocation is off until you choose one: a MaxMind GeoLite2 database file kept on your own server (nothing is sent anywhere), or the ipinfo.io API with your own key. Sites upgraded from before 3.2.0 keep ip-api.com or ipapi.co until they switch. See [Settings](../usage/010-settings.md#location).

## When is a view counted?

When at least half of the ad is on screen for one second, once per page view. An ad the visitor never sees is not counted: one lower on the page that they never scroll to, a sidebar your theme hides on phones, a popup that never opens, or an ad network unit that stays empty. Reloading the page is a new page view. A click counts once per ad per page view. Your own views while logged in as an administrator, and search engine bots, are never counted.

The count is sent by the visitor's browser, so a visitor with JavaScript turned off is not counted. Pages saved by a cache plugin or your host keep counting, but pages cached before you updated to 3.2.0 are not counted until they are refreshed: purge your page cache once after the update.

Frequency caps ("show at most N times") work when the page is built, so their numbers are "times shown", not views.

## Are ads counted on AMP pages?

Yes, with the official AMP plugin or AMP for WP: each ad is counted when at least half of it is on screen for one second, the same rule as other pages. If a page asks for AMP (`?amp` or `/amp/`) and neither plugin is active to build it, the plugin cannot count views there, so it shows only your own house ads on that page, never an ad someone paid for.

## Will my data be removed if I uninstall?

No, unless you opt in. Enable **Delete data on uninstall** under **Settings -> Privacy & data** first. By default, uninstalling keeps all your ads, links, and analytics.

## What is in the Pro version?

WB Ad Manager Pro adds an advertiser portal, a balance for each advertiser, paid for with Stripe or PayPal, by buying a WooCommerce or membership product that adds to it, or by adding funds by hand, packages and campaigns with budgets, ad review and approval, a classifieds marketplace, advanced analytics, and A/B testing with traffic splitting. The free plugin's features keep working alongside it.
