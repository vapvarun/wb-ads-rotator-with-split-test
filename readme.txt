=== Wbcom Designs - WB Ad Manager ===
Contributors: vapvarun, wbcomdesigns
Tags: ads, ad manager, ad rotation, split test, adsense
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 3.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ad management for WordPress: ad rotation, split testing, multiple placements, Google AdSense, plus BuddyPress, bbPress, and Jetonomy integration.

== Description ==

WB Ad Manager places ads on your WordPress site and decides who sees them. Create an ad, pick where it shows, and set targeting rules for device, location, schedule and user. It also works inside BuddyPress, bbPress and Jetonomy.

**Key Features:**

* **Ad Rotation & A/B Comparison** - Multiple ads rotate in same placement with weighted priority; side-by-side CTR comparison metabox with "winner" badge (full statistical A/B testing with traffic splitting is in Pro)
* **5 Ad Types** - Image, Rich Content, Ad code, Google AdSense, and Email Capture
* **16+ Placements** - Header, Footer, Content, Paragraph, Sticky, Popup, Comments, Archive, Shortcode, Widget, BuddyPress, bbPress, Jetonomy
* **Google AdSense** - Native AdSense support with automatic script management and Auto Ads
* **Email Capture** - Inline newsletter/subscribe form with customizable colours and optional name field; captured leads are viewable and exportable to CSV from the admin (with per-row delete for GDPR erasure), plus a `wbam_email_captured` hook for forwarding to Mailchimp / ConvertKit / webhooks
* **Link Management & Short Links** - Turn long, messy URLs like `amazon.com/gp/product/B07XYZ?ref=affiliate_123` into clean, branded links on your own domain (e.g. `yoursite.com/go/book`). Every click is tracked, and you can group links into categories, set expiration dates for time-limited offers, and add SEO-correct `rel=nofollow` / `rel=sponsored` attributes. Use the short URL directly in your content or drop `[wbam_link id="123"]Anchor text[/wbam_link]` in any post.
* **Link Partnerships** - Shortcode-driven inquiry form (paid link / exchange / sponsored post) with accept / reject admin workflow and auto emails
* **BuddyPress Integration** - Activity stream + 4 directory positions (members + groups)
* **bbPress Integration** - 7 positions (forums, topics, between replies with configurable frequency)
* **Jetonomy Integration** - 7 positions: sidebar (top / after About / bottom), after topic body, before/between/after replies (requires [Jetonomy](https://store.wbcomdesigns.com/jetonomy/) v1.3.0+)
* **Geo-Targeting** - Target ads by country, using a MaxMind database file on your own server or the ipinfo.io API with your own key (off until you turn it on)
* **Device Targeting** - Desktop, tablet, or mobile specific ads
* **Scheduling** - Start/end dates, day-of-week, and time-of-day targeting
* **Frequency Control** - Limit how often one visitor sees an ad per day (cookie-based, resets at midnight site time)
* **Setup Wizard** - Easy first-time configuration with sample ads + one-click demo-data cleanup
* **REST API** - Endpoints for ads, analytics, links, partnerships, and email captures
* **Privacy & GDPR** - Visitor IP addresses are only ever stored as a one-way hash, consent-gated AdSense, opt-in delete on uninstall

**Ad Types:**

1. **Image Ad** - Banner images with link, alt text, and target options
2. **Rich Content** - HTML and text content with links, images and formatting
3. **Ad code** - Paste ad network code (custom scripts)
4. **Google AdSense** - Native integration with auto script management
5. **Email Capture** - Inline newsletter subscribe form as an ad type

**Placements:**

* Header (wp_head)
* Footer (wp_footer)
* Before/After Post Content
* After Paragraph X (with repeat option)
* Before/After Archive Pages (above or below the post list)
* Between Posts on blog, archive and search pages (after every N posts, up to 3 per page)
* Sticky/Floating Ads (corners, bars)
* Popup/Modal Ads (time delay, scroll, exit intent)
* Comment Areas
* Shortcode `[wbam_ad id="123"]`
* Widget Areas
* BuddyPress Activity Stream
* BuddyPress Member/Group Directories
* bbPress Forums and Topics
* Jetonomy: Sidebar (top, after About, bottom), After Topic Body, Before/Between/After Replies

**Targeting Options:**

* Post types and page types
* Categories and tags
* Device type (desktop/tablet/mobile)
* User status (logged in/out)
* User roles
* Geographic location (country)
* Custom scheduling

**Everything listed above is included in the free plugin.** No account, no ad limit, no add-on required. The features below are part of the separate **WB Ad Manager Pro** upgrade and are not included in this free plugin.

= Turn your site into a revenue engine with WB Ad Manager Pro =

Free gets your ads on the page. [WB Ad Manager Pro](https://wbcomdesigns.com/downloads/wb-ad-manager-pro/) turns your site into an ad marketplace. Let advertisers sign up, pick a package, pay from their prepaid balance, and manage their own campaigns. You review, approve, and collect the revenue. Everything in the free plugin keeps working, with a full monetization layer added on top.

**Who Pro is for:**

* **Niche publishers and bloggers** who want to sell banner space to 3-5 regular sponsors without emailing back and forth every month.
* **Community sites** (BuddyPress, bbPress, Jetonomy) that want to sell classified listings, featured placements, or sponsored activity posts to members.
* **Agencies** managing ad inventory across multiple client sites that need reporting, audit logs, and per-advertiser share-of-voice.
* **Directory and marketplace operators** who want a full classifieds system with paid upgrades, seller profiles, and buyer-seller messaging built in.

**Advertiser Portal:**

Let advertisers sign up, submit ads, track performance, and manage billing themselves. You stay in control with a built-in review queue. The self-service dashboard covers:

* Overview, My ads (with their campaigns), Classifieds, Inbox
* Favorites, Following, Link partnerships
* Balance (credit balance and transaction history)
* Membership, Analytics (with share of voice), Profile

**Balance, Credits, and Payments:**

* Prepaid credit balance for every advertiser with a hold -> deduct -> refund lifecycle (failed ads refund automatically)
* WooCommerce, Stripe, PayPal, and manual top-up integrations
* Full transaction ledger with audit trail and CSV export
* CPM, CPC, and flat-rate billing models

**Campaigns and Packages:**

* Publish ad packages (price, duration, impression cap) that advertisers buy in one click
* Campaigns with start/end dates, budget caps, and budget-aware pacing
* Per-advertiser session caps so one big spender cannot dominate every slot
* Subscription membership plans (monthly, quarterly, yearly) with listing limits and auto-renewal

**Classifieds Marketplace:**

* Full classified listings system with image galleries and custom fields
* Category and location taxonomies with sidebar filters and search
* Paid upgrades: Featured, Highlighted, Urgent, Bump to top
* Three price types: fixed, negotiable, free
* Buyer inquiry system, favorites and saved listings, seller profiles with reviews and ratings

**Advanced Analytics and A/B Testing:**

* Daily impression and click aggregation with time-series reports
* CTR and revenue reports with geo and device breakdowns, CSV export
* A/B testing with statistical significance and traffic splitting
* Slot inventory view (AdSense-style capacity overview across your whole site)
* Share of voice per advertiser, in Analytics

**Advanced Link Management:**

* Keyword auto-linking: the plugin turns mentions of your keywords into affiliate links automatically
* Link Scanner: finds monetization opportunities in your existing content
* Broken-link detection and redirect management
* CSV bulk import for links and keywords
* Advanced link analytics (referrer, device, country)

**Community and Developer Extras:**

* Enhanced BuddyPress integration: seller profiles in the member directory, following/favorites system
* Admin audit logs of every ad, credit, and campaign action
* Ad review queue with approval workflow
* Priority support from Wbcom Designs

[Learn more about WB Ad Manager Pro](https://wbcomdesigns.com/downloads/wb-ad-manager-pro/)

== External services ==

The plugin works without any outside service. It contacts one only when you set up a feature that needs it:

* **ipinfo.io** (geolocation, only when you choose the "HTTPS API" provider in Settings > Location). To match country rules, the visitor's IP address is sent to ipinfo.io over HTTPS with your own API key, at most once per IP address per day (the result is cached for 24 hours). [Terms](https://ipinfo.io/terms-of-service), [Privacy policy](https://ipinfo.io/privacy-policy).
* **ip-api.com** (geolocation, legacy: only on sites upgraded from before 3.2.0 that already used it and have not switched). The visitor's IP address is sent to ip-api.com over plain HTTP, because its free tier offers no HTTPS; the settings screen recommends switching to MaxMind or ipinfo.io. [Terms and privacy](https://ip-api.com/docs/legal).
* **ipapi.co** (geolocation, legacy: only on sites upgraded from before 3.2.0 that already used it). The visitor's IP address is sent to ipapi.co over HTTPS. [Terms](https://ipapi.co/terms/), [Privacy policy](https://ipapi.co/privacy/).
* **MaxMind GeoLite2** (geolocation, when you choose the local database). No request is made: you download the .mmdb file from your own MaxMind account and upload it here, and lookups read that file on your server. [GeoLite2 license](https://www.maxmind.com/en/geolite2/eula), [Privacy policy](https://www.maxmind.com/en/privacy-policy).
* **Google AdSense** (only when you publish an AdSense ad or turn on Auto Ads). Visitors' browsers load `pagead2.googlesyndication.com/pagead/js/adsbygoogle.js` and Google serves the ads; with "Require Consent for AdSense" on, the script waits for the visitor's consent. [Google Terms of Service](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy).

== Installation ==

1. In your WordPress admin, go to Plugins > Add New, search for "WB Ad Manager", and click Install Now. Or upload the plugin folder to `/wp-content/plugins/wb-ads-rotator-with-split-test/`.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Complete the Setup Wizard or go to WB Ad Manager menu to create your first ad.

== Frequently Asked Questions ==

= How do I create an ad? =

Go to Ad Manager > Ads > All Ads > Add New Ad. Enter a title, select the ad type, add your content, choose placements, and publish.

= How do I display an ad using shortcode? =

Use the shortcode `[wbam_ad id="123"]` where 123 is your ad ID. For multiple ads: `[wbam_ads ids="1,2,3"]`

= Does this plugin support Google AdSense? =

Yes. WB Ad Manager has native AdSense support. Set your Publisher ID in Settings, then create AdSense ad types. The AdSense script is automatically managed and only loads once per page.

= Does this plugin support BuddyPress? =

Yes. If BuddyPress is active, you can display ads in activity streams, member directories, group directories, and use BuddyPress-specific widgets.

= Does this plugin support bbPress? =

Yes. If bbPress is active, you can display ads in forums, topics, and between replies.

= Can I schedule ads? =

Yes, you can set start/end dates, specific days of the week, and time-of-day ranges for each ad.

= What geo-targeting providers are supported? =

Two: a MaxMind GeoLite2 database file kept on your own server (nothing is sent anywhere), or the ipinfo.io API with your own key. Geolocation is off until you turn it on. Sites upgraded from before 3.2.0 keep the provider they already used (ip-api.com or ipapi.co) until they switch; the settings screen recommends switching.

== Screenshots ==

1. All Ads list. Impressions, clicks, placement, and status for every ad at a glance.
2. Ad editor. Five ad types (Image, Rich Content, Ad code, Google AdSense, Email Capture) with a weighted-priority slider, session-limit cap, and responsive/fixed sizing.
3. Settings page. General, display, performance, geo, AdSense, privacy, and advanced options in one place.
4. Setup Wizard. Three-step first-run flow that seeds sample ads so you see the plugin in action in under a minute.
5. Help & Docs, Features tab. Full inventory of what the free plugin ships (5 ad types, 16+ placements, community integrations, A/B comparison, link partnerships, email capture, and more).
6. Help & Docs, "What's in PRO". Clear breakdown of Pro-only additions (advertiser portal, prepaid balance, campaigns, classifieds marketplace, advanced analytics, link scanner).
7. Free vs PRO comparison. Row-by-row feature table so you know exactly what you're getting at each tier.

== More from Wbcom Designs ==

* [BuddyX](https://wordpress.org/themes/buddyx/) - free community theme for BuddyPress and BuddyBoss sites.
* [BuddyNext](https://buddynext.com/features/) - a complete community platform for WordPress.
* [Jetonomy](https://jetonomy.org/features/) - modern discussion forums for WordPress.
* [WB Gamification](https://wbcomdesigns.com/downloads/wordpress-gamification-plugin/) - points, badges and leaderboards for your members.

== Changelog ==

= 3.2.2 - December 2026 =

* New      - Display rules: keep an ad off single pages and posts with the "Pages and posts" box under Exclude from. A rule saved by an older version stays when the ad is saved again.
* New      - AI abilities read and change the settings, finish the setup and give a count of what the site holds, for administrators only.
* Improve  - AI abilities ask for a confirmation before they delete something, and lists return up to 50 rows per call.
* Improve  - Animations and smooth scrolling stop for visitors whose device asks for reduced motion.
* Fix      - The AI ability that lists the ad types works again.
* Fix      - Saving the location settings through the REST API works instead of ending in an error.
* Fix      - Searching and filtering Short Links and Partnership requests works from the menu instead of opening an empty page.
* Fix      - Searching a list works on every Ad Manager screen, however you opened the screen.
* Fix      - Short Links and Email Captures say when a search or filter matches nothing, with a Clear filters button, instead of saying there is nothing yet.
* Fix      - The last fixed English messages in the scripts can be translated.
* Fix      - One click on a short link placed with its shortcode is counted once, not twice.
* Fix      - Searching or filtering Short links keeps the tab you are on.
* Fix      - `[wbam_links category="..."]` takes the category's slug as well as its ID, and an unknown category lists nothing.
* Fix      - "Max views per visitor per day" holds on pages saved by a cache plugin, and a saved page no longer carries one visitor's counts.
* Fix      - A picture of an unusual size shows its real size beside each placement, with the way to use it there.
* Fix      - The label on primary admin buttons stays readable on hover and focus.
* Fix      - Sample ads are labelled "visitors do not see this", because everyone who can edit posts sees them.
* Fix      - CSV files and link partnership email subjects show names as typed, with no "&amp;".
* Fix      - Column headings in the Short Links list and other admin lists are whole on a 1280px screen.
* Fix      - A daily view limit counts every copy of an ad on the page, so an ad limited to one view a day shows once even when it is placed twice.
* Fix      - The "Pages and posts" exclusion box lists posts and other content from the start, and scrolling loads more.
* Fix      - The Short Links list has its All, Active, Inactive and Expired tabs.
* Security - Every AI ability now needs the administrator capability, like the plugin's screens.
* Compat   - Aligned with WB Ad Manager Pro 3.2.2. Install both updates together.

= 3.2.1 - December 2026 =

Ads that cannot go live stay off on every path, and the Ad Manager menu is grouped into seven hubs.

* Improve  - The Ad Manager menu is grouped into seven hubs, each with a tab row for its screens.
* Improve  - The Settings "On this page" row stays in view and follows the card you are on, and saving a section keeps that card in view.
* Improve  - The code ad type has one name, "Ad code", in the editor, notices, help and docs.
* Improve  - Every colour in the plugin's stylesheets comes from the shared colour tokens, so dark mode and theme colour settings reach every screen.
* Fix      - A rejected, sent-back, cancelled or unpaid ad is never switched on or served, and gives up its slot in rotation.
* Fix      - Every "Skip setup" link in the setup wizard is remembered and opens the Ads list.
* Fix      - All Ads, Ad Tags and the ad taxonomy screens keep their header and hub tabs when a plugin hides admin notices.
* Fix      - Deleting an ad for good also clears its scheduled start and end events.
* Fix      - Expired rate-limit records are cleared within a day after a traffic burst.
* Compat   - Aligned with WB Ad Manager Pro 3.2.1. Install both updates together.

= 3.2.0 - December 2026 =

Ads are counted once they are seen, every screen reads the same numbers, and paid clicks and views are protected from inflation.

* New      - An impression counts when at least half of the ad is on screen for one second, once per page view, and a click counts once per ad per page view. A hidden ad, such as a sidebar the theme hides on phones, is never counted.
* New      - Image ads accept high-resolution creatives at exactly 2x or 3x an accepted size, and show them at the normal size so they stay sharp on high-density screens.
* New      - When an ad starts or stops serving, the page cache of common caching plugins and hosts is cleared, so visitors see the change. Return false from the `wbam_purge_page_cache` filter to keep your cache's own expiry.
* Improve  - All Ads, Ad Analytics and the advertiser screens read impressions and clicks from one place, so the same ad shows the same numbers everywhere.
* Improve  - Daily totals keep the placement, so placement reports cover older days too. Days counted before this update show as "Before 3.2.0 (placement not recorded)".
* Improve  - A visitor's country is looked up in the background, so showing, counting or redirecting never waits on the location provider. Until it is known, the ad's "show to unknown locations" rule applies.
* Improve  - Link Cloaking is now called Short links on every screen, in the help and in the docs. Existing links, prefixes and settings are unchanged.
* Improve  - Short link click totals and the link reports always agree, whichever way the click was recorded.
* Improve  - Campaign reports load faster on large sites thanks to a new analytics index.
* Improve  - If a second copy of the plugin is installed in another folder, only one loads, so the site never fails on the duplicate.
* Fix      - Views and clicks over the per-visitor hourly limit are left out of every report, the same as billing.
* Fix      - Report date ranges, the audit log and short link stats follow the site's time zone.
* Fix      - The update that moves stored dates to UTC converts each row once, and resumes after the plugin is deactivated and activated again.
* Fix      - Activating the plugin from WP-CLI or a script no longer stops the next command, such as installing Pro straight after.
* Security - The hourly limit on billable views and clicks no longer resets when a visitor changes their browser details, so paid ads cannot be inflated by a script.
* Dev      - REST POST /wbam/v1/ads/track and /analytics/track now require the ad's view key (k, its data-wbam-k attribute); add_filter( 'wbam_allow_keyless_track', '__return_true' ) re-allows keyless calls for headless clients in 3.2.x.
* Dev      - New filter `wbam_is_known_placement` lets an add-on accept clicks from its own placement, and new action `wbam_ad_serving_changed` fires whenever an ad starts or stops serving.
* Dev      - `wbam_link_clicked` passes the link on every path, and the hooks reference lists argument types for every hook.
* Compat   - Aligned with WB Ad Manager Pro 3.2.0. Install both updates together, then purge your page cache so ad views count.

= 3.1.2 - November 2026 =

* Dev      - Tested up to WordPress 7.1. No code changes; readme refreshed.

= 3.1.1 - September 2026 =

* Fix      - Video ads no longer render as standalone banners in header, footer or content placements. They are served in-stream by the host plugin only, which is what the ad edit screen has said since 2.11.1.
* Fix      - Seller ratings show as filled stars again. A four-star rating rendered as five identical outlines, which read as no rating at all, on classified listings, the advertiser portal and the admin reviews table.
* Dev      - The combined download is named for a single version when free and Pro ship together, instead of carrying both version numbers in the file name.
* Compat   - Aligned with WB Ad Manager Pro 3.1.1, which fixes a critical error on credit charges when another Wbcom plugin bundles an older credits library. Install both updates together.

= 3.1.0 - August 2026 =

Ad tags for grouping and bulk-switching ads, plus a round of delivery and rendering fixes.

* New      - Ad tags. Group ads by sponsor, season, format or anything else, with as many tags on one ad as you need. Filter the ads list by tag, then use the existing Enable or Disable bulk actions to act on that whole group at once.
* Improve  - The BuddyPress and Jetonomy notices appear on the ads list only, instead of stacking above the form on every Settings tab.
* Fix      - Rich Content ads render again. The type name was normalized so saved ads using older slug variants resolve to the same handler.
* Fix      - Ads rendered directly by ID now respect the full delivery gate set, including schedule, frequency caps and geo targeting, matching rotation-served ads.
* Fix      - An ad whose creative is missing or broken gives up its slot to the next eligible ad instead of rendering an empty space.
* Fix      - Partnership links no longer advertise the cloaked URL when link cloaking is turned off.
* Fix      - Ads rendered by the placement shortcode keep their configured spacing, and the ads-list tag filter shows clean counts.
* Fix      - A click on an ad is recorded once when WB Ad Manager Pro is active, not twice, so click counts and click-based billing are no longer doubled.
* Fix      - The ads list Impressions and Clicks columns include aggregated daily rows, so they agree with Ad Analytics instead of dropping to zero once older events roll up.
* Fix      - Finishing the Pro setup wizard clears the free plugin's "Run Setup Wizard" prompt as well.
* Fix      - Saving Placements no longer clears which slots may be sold to advertisers. The Advertisers column is hidden when Pro is absent, and a hidden column previously read as "sell nothing", so a site that saved Placements with Pro deactivated could not sell any slot when Pro came back.
* Dev      - New wbam_ad_tag taxonomy on the ad post type, flat, admin-only, with term management gated on manage_options and assignment on edit_posts. Registration arguments are filterable through wbam_ad_tag_taxonomy_args.
* Dev      - Uninstall now removes ad tag terms. WordPress leaves terms behind when a taxonomy stops being registered, so they would otherwise persist invisibly.
* Compat   - Aligned with WB Ad Manager Pro 3.1.0. Install both updates together; the Pro Ad Folders screen builds on this release's tags and menu.

= 3.0.0 - July 2026 =

Ad slots you control at two levels, a security fix for the setup wizard, one consistent admin design, and Email Capture leads you can finally see and export.

* New      - Ad slot control. Choose which placements your site uses, and separately which of those advertisers may sell into. Closing a site slot stops delivery; closing an advertiser slot only removes it from their picker, so a creative someone already paid for keeps running. An empty list means every placement, so nothing changes until you tick something.
* New      - Email Captures admin screen: view, export to CSV, and delete (for GDPR erasure) the leads collected by the Email Capture ad type, plus a GET /wbam/v1/email-captures REST endpoint. Previously the captured names and emails were stored with no way to see or remove them.
* New      - Link Cloaking settings section lets you set the cloak URL prefix and choose what happens to inactive or expired links (404, homepage, or a custom URL). These were read at runtime but had no way to configure them before.
* New      - Total impression cap on the ad Schedule, so an ad automatically stops serving after a set number of impressions.
* New      - Ad disclosure label now renders above or below each ad when a label is set in Display settings.
* Improve  - Redesigned admin: every screen now shares one consistent design system (cards, tokens, buttons), and the WB Ad Manager submenu is grouped into labelled sections.
* Improve  - Admin list tables now use that same design system for spacing and headers, so a list screen and a settings screen read as one product.
* Improve  - Confirmation prompts are now in-page dialogs rather than browser alerts, and they no longer block the page while open.
* Improve  - Link Manager is now an optional module you can turn off if you only need ad rotation.
* Improve  - Accessibility: admin form fields are properly labelled and controls show a visible focus outline.
* Fix      - Link click tracking now works again for non-cloaked links (a script variable mismatch stopped clicks from recording), and the REST link tracking and category endpoints record and count correctly.
* Fix      - Cloaked links reach external destinations again instead of being blocked as unsafe redirects.
* Fix      - An ad now goes live when you publish it, without needing a second save.
* Fix      - Resolved HTTP 500 errors on the placements and ad-types REST endpoints, and invisible icons in the Setup Wizard.
* Fix      - Links admin screens now link to the correct menu parent instead of a 403 page.
* Fix      - Settings fields no longer touch their card border, and the BuddyPress directory placement count is corrected to 4 (before and after members and groups).
* Fix      - The plugin zip now bundles its vendor assets, fixing a missing-icon 404, and the Link Partnership form follows dark mode on BuddyX 5.1+ and Reign.
* Fix      - The ad sizing summary now reflects only the placements you ticked, the placement matrix stacks correctly on mobile, and video ads no longer show size panels that do not apply to them.
* Security - The setup wizard now checks permissions. It rendered from an early hook that runs before WordPress applies the capability attached to its menu, and matched on the page parameter alone, so any logged-in user could open it and create sample ads. Sites that already completed setup were not affected.
* Security - The public ads REST endpoint no longer exposes disabled ads.
* Security - Link bulk actions and admin notice dismissal now verify capability alongside the existing nonce.
* Dev      - Removed three settings toggles that did nothing (minimum content length, cache ads, lazy load) and the unused settings-filter framework; impressions are now counted atomically so caps cannot over-deliver.
* Dev      - Added an atomic impression-claim and per-visitor view recording to the frequency manager so in-stream video players can enforce session and total-impression caps per ad break.
* Dev      - New Placement_Engine::get_selectable_placements() is the single source of truth for which slots may be offered, so the ad editor, the advertiser portal, the REST route and the Abilities endpoint can no longer disagree.
* Dev      - Shared toast/confirm toolkit and wp-pointer emitter now live here and are consumed by Pro, replacing two copies of each.
* Dev      - Database: added visitor_hash and referrer columns to the link-clicks table (DB version 1.7.0, applied automatically on update); the rate-limits table is dropped on uninstall.
* Compat   - Pairs with WB Ad Manager Pro 3.0.0. If you run Pro, update both together.

= 2.9.0 - June 2026 =

Frontend dark mode that follows your active theme, plus RTL support.

* New      - Dark mode for all frontend ad, link, and partnership output. The plugin adopts your theme's dark palette automatically instead of staying light on a dark site.
* New      - Right-to-left stylesheet for frontend output, so ads and link blocks lay out correctly on Arabic, Hebrew, and other RTL sites.
* Improve  - Frontend styling now inherits BuddyX 5.1+ and Reign color tokens, so ad blocks match the active theme out of the box.
* Fix      - Dark mode now engages when BuddyX 5.1+ or Reign switch to dark with their runtime toggle, not only on the older theme setting.
* Dev      - Clean pass on WordPress Plugin Check (zero errors and warnings) and PHPStan level 7, plus a documented RTL stylesheet load.

= 2.8.1 =
* Performance: The Google AdSense script is now loaded only on pages that actually display an AdSense ad. Pages with no AdSense ad no longer pay for the extra script request - faster page loads and a cleaner Lighthouse score across the rest of the site.
* Fix: A/B test winners are now declared only when one variant beats the other by a meaningful margin. Previously the dashboard could flag a winner when the two variants were within normal click-rate noise, so admins could be misled into picking a variant that wasn't actually better.
* Fix: The analytics dashboard now records the visitor's device type (desktop / mobile / tablet) on every event. The "Device" breakdown chart now reflects real traffic instead of showing every event as Unknown.

= 2.8.0 =
* New: Jetonomy integration module with 7 placement positions: sidebar (top / after About card / bottom), after topic body, before / between / after replies. Requires Jetonomy v1.3.0+.
* New: Admin notice suggesting Jetonomy installation when not detected, with direct link to https://store.wbcomdesigns.com/jetonomy/
* New: REST API (21 routes across ads, analytics, links, partnerships) and WordPress Abilities API (15 abilities)
* New: Full Lucide icon migration across admin and frontend. Replaces dashicons with a consistent icon set that renders at any size without pixelation
* New: Semantic CSS token layer with theme.json inheritance and prefers-color-scheme dark-mode override across 9 stylesheets. Plugin now re-skins automatically to the active theme's palette
* New: Email Capture ad type documented and surfaced. Inline newsletter subscribe form with customisable colours, optional name field, and wbam_email_captured action for Mailchimp / ConvertKit / webhook integrations
* New: Link Partnerships admin module. [wbam_partnership_inquiry] shortcode, admin list with accept/reject workflow, automatic email notifications, 24-hour duplicate-submission window
* New: Before Archive / After Archive placements (loop_start / loop_end)
* New: Four BuddyPress directory placements. Before / after members and before / after groups
* Improvement: Third-party admin notices are now suppressed on WB Ad Manager screens only (keeps your own notices intact, other admin pages unaffected)
* Improvement: Setup wizard is now fully self-contained. Renders correctly regardless of the active theme or admin-chrome state
* Fix: WordPress.org hardening pass. Zero PCP errors on clean dist, all admin $_POST / $_GET reads wrapped in wp_unslash() before sanitization

= 2.7.0 =
* Improvement: Updated translation strings

= 2.6.0 =
* New: Complete rewrite of upgrade page with comprehensive Free vs Pro comparison
* New: 47 features across 9 sections (Ad Management, Link Management, Advertiser Portal, Payments, Analytics, Classifieds, Developer, Support)
* Improvement: Add CSS variables with multi-theme dark mode support to partnership form
* Improvement: Frontend CSS for link shortcodes ([wbam_link] and [wbam_links])
* Improvement: Comprehensive documentation with screenshots
* Fix: Distribution excludes development files
* Dev: Updated POT file for translations

= 2.5.0 =
* Fix: Add GDPR privacy helper for IP anonymization in frequency tracking
* Fix: Frequency tracking now properly calls track_impression via wbam_ad_output filter
* Improvement: Add npm scripts for build/dist/watch commands
* Improvement: Fix Gruntfile makepot config for correct plugin name
* Improvement: Add future roadmap for planned features
* Dev: Update POT file for translations

= 2.4.0 =
* Security: GDPR compliance - stop storing raw IP addresses in analytics
* Security: Add user-based rate limiting to AJAX handlers
* Security: Add capability check to setup wizard dismiss handler
* Security: Document security model for unescaped ad output in placements
* Security: Add security measures for code ad type
* Performance: Add object caching for placement ad queries
* Performance: Cache table existence checks to avoid repeated queries
* Fix: Impressions not being recorded properly
* Fix: Image upload/remove button functionality
* Fix: Paragraph placement HTML corruption with preg_replace_callback
* Fix: wp_send_json_error signature and add missing HTTP status codes
* Fix: Raw $_POST passed to hooks before sanitization
* Fix: Geo targeting UI simplified with single mode selector
* Fix: Device detection reliability improvements
* Fix: Image ad UI with proper container width constraints
* Fix: Display Rules UI clarity and organization
* Fix: Specific Pages dropdown now only shows pages
* Fix: 16 additional bugs from comprehensive audit
* New: Comprehensive marketing materials included

= 2.0.0 =
* Complete rewrite with modern architecture
* Ad rotation and split testing with weighted priority system
* 4 ad types: Image, Rich Content, Code, Google AdSense
* 14+ placement options including sticky, popup, and comment ads
* Google AdSense integration with Auto Ads support
* BuddyPress integration (activity stream, directories, widgets)
* bbPress integration (forums, topics, replies)
* Geo-targeting with 3 IP providers
* Device, schedule, and user targeting
* Frequency control and ad priority
* Setup wizard with sample ads
* Full internationalization support
* PSR-4 style namespaces and modular architecture

= 1.0.0 =
* Legacy version

== Upgrade Notice ==

= 3.1.2 =
Tested with WordPress 7.1. No code changes. WB Ad Manager Pro 3.1.1 keeps working with this version.

= 2.5.0 =
Build system improvements and translation updates.

= 2.4.0 =
Security and stability update with GDPR compliance, performance caching, and 20+ bug fixes. Recommended update for all users.

= 2.0.0 =
Major update! Complete rewrite with modern architecture, 14+ placements, Google AdSense Auto Ads, BuddyPress & bbPress integration. Backup recommended before updating.
