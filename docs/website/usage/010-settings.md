# Settings

Everything lives on one screen: **Ad Manager -> Settings**, with a section menu on the left: **General**, **Ads & display**, **Links**, **Location**, **Privacy & data** and **Tools & license**. With Pro active the **General** section is replaced by Pro's own sections and cards (see the Pro docs). Save with **Save Changes**; a message tells you when a setting could not be applied, for example Auto ads without a Publisher ID.

![The WB Ad Manager settings page](../images/settings.webp)

## General

| Setting | What it does | Default |
|---------|--------------|---------|
| Enable the link manager | Turns the Links menu (outbound and affiliate links, link categories, partnership inquiries) on or off. Off only hides the screens: links you already published keep redirecting and counting clicks, and their data is kept. | On |

## Ads & display

![Settings, Ads & display: who sees ads, display settings, placements, page caching and Google AdSense](../images/settings-ads-display.webp)

### Who sees ads

Everyone sees ads unless you hide them from someone here.

| Setting | What it does | Default |
|---------|--------------|---------|
| Hide from logged-in users | Only visitors who are not logged in see ads | Off |
| Hide from administrators | Site administrators browse without ads (handy while testing) | Off |

### Display Settings

| Setting | What it does | Default |
|---------|--------------|---------|
| Hide ads on single pages of these types | A single post, page or item of a ticked type shows no ads. Archives and lists still do. | None |
| Maximum ads per page | The most ads one page shows, counted across every placement, widget and shortcode. Limits set per placement still apply inside it. 0 means no limit. | 10 |
| Ad label text | A disclosure label shown with each ad; empty turns it off. Email Capture ads (your own signup form) skip it; developers can change that with the `wbam_show_ad_label` filter. | `Advertisement` |
| Label position | **Above ad** or **Below ad** | Above ad |

To add your own CSS class to ad containers, use the `wbam_ad_container_class` filter (see [Hooks and Filters](../developer-guide/010-hooks-and-filters.md)).

### Placements

A table of every placement: **On** decides whether the placement may show ads on this site, and **Live ads** counts the ads that can show there right now (published, switched on, in date, with their creative, and a size that fits). Unticking a placement with live ads asks you to confirm. Under the table you can **Add a placement** of your own (for example "Top Sidebar"), and the **Between posts** row sets how often an ad appears in post lists (**After every** N posts, **Up to** 1-3 per page; default every 3, up to 3). With Pro an **Advertisers** column appears too.

| Setting | What it does | Default |
|---------|--------------|---------|
| Format matching | Only show an ad in placements that accept its size, so oversize images never break the layout | Off |

See [Placements](../features/010-placements.md).

### Page caching

This section also explains that a cached page keeps the ad it was saved with. When an ad goes live, pauses or ends, the plugin asks WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Optimizer or Cloudflare to clear their cached pages. Device targeting needs your cache plugin's separate mobile cache turned on.

### Google AdSense

| Setting | What it does | Default |
|---------|--------------|---------|
| Publisher ID | Your AdSense Publisher ID (`ca-pub-...`), the default for AdSense ads | (empty) |
| Auto ads | Google places ads across your site on its own. Needs the Publisher ID; without one it stays off. | Off |
| Wait for cookie consent before loading AdSense | AdSense loads only after the visitor consents (works with common consent plugins). It gates AdSense only; counting ad views has its own consent switch in Pro, under Privacy & Data | Off |

See [Google AdSense](../integrations/030-google-adsense.md).

## Links

![Settings, Links: link tracking and redirect options](../images/settings-links.webp)

Shown while the Link Manager is on.

| Setting | What it does | Default |
|---------|--------------|---------|
| Link URL prefix | The path for short links, e.g. `yoursite.com/go/book`. Links published under an earlier prefix keep working after you change it. | `go` |
| Inactive link action | What an inactive or expired short link does: **Show 404 page**, **Redirect to homepage** or **Redirect to custom URL** | Show 404 page |
| Inactive link URL | Where visitors go for the custom URL option (shown only for that option) | (empty) |

## Location

![Settings, Location: location targeting and the location database](../images/settings-location.webp)

Geolocation is off until you turn it on; no visitor IP is looked up or sent anywhere before that.

| Setting | What it does | Default |
|---------|--------------|---------|
| Geolocation | Look up each visitor's country so ads can use country rules | Off |
| Provider | **MaxMind database (local file)**: nothing leaves your site. **HTTPS API (ipinfo.io)**: the visitor's IP goes to ipinfo.io with your own key. | (none) |
| MaxMind database | Click **Upload .mmdb file** and pick the GeoLite2 Country file from your free MaxMind account, then **Save Changes**; the path fills in for you | (empty) |
| ipinfo.io API key | Your ipinfo.io key (a password field) | (empty) |

Sites upgraded from before 3.2.0 keep the provider they used (ip-api.com or ipapi.co) until they switch; the screen recommends switching.

## Privacy & data

![Settings, Privacy & data: consent and how long analytics data is kept](../images/settings-privacy.webp)

Visitor IP addresses are always stored as a one-way hash, never the raw address, for email signups and partnership requests alike. Views and clicks from bots and from administrators are not counted.

| Setting | What it does | Default |
|---------|--------------|---------|
| Delete data on uninstall (under **Delete data**) | When the plugin is deleted, remove everything it lists: ads, links, analytics, email captures, tables and settings. Turning it on asks you to confirm. | Off |

While it is off, deleting the plugin keeps all your data.

## Tools & license

![Settings, Tools & license: import or remove sample content, and the plugin license](../images/settings-tools.webp)

**Sample content** has a **Remove sample ads** button for the ads the setup wizard added, or says there are none to remove. With Pro, this section also holds the license key and Pro's tools.

## Next steps

- [Placements](../features/010-placements.md)
- [Setup Wizard](020-setup-wizard.md)
