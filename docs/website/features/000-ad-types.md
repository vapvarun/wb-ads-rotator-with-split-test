# Ad Types

WB Ad Manager ships five ad types. You pick the type in the **Ad settings** box when creating an ad, shown as icon cards. Each ad keeps its own content, so you can change placements or targeting later without re-entering anything.

| Type | Best for |
|------|----------|
| Image ad | Banners and affiliate graphics |
| Rich content | Native, styled promotions written as simple HTML |
| HTML/JS code | Ad-network tags and custom scripts |
| Google AdSense | Google AdSense units |
| Email capture | Newsletter and lead-capture forms |

## Image ad

![The ad editor for an image ad, with the ad type cards, image fields, and the status and sizing boxes on the right](../images/ad-editor.webp)

Display a banner image with click tracking.

| Field | What it does |
|-------|--------------|
| Image URL | Type a URL, or click **Upload** to pick from the media library (**Remove** clears it) |
| Link URL | Where a click goes |
| Alt text | The image's description for screen readers |
| Link target | **New tab** (default) or **Same tab** |

Tips: use standard banner sizes (300x250, 728x90, 160x600), compress images, and always set alt text. Leave **Format** in the Sizing box on its auto-detect option and the plugin picks the ad's shape from the image.

## Rich content

![A Rich content ad in the editor: formatted text and links written in the editor, shown in the chosen placements](../images/ad-editor-rich-content.webp)

Write an ad in simple HTML: text, links and images.

| Field | What it does |
|-------|--------------|
| Ad content | The ad's HTML. Scripts are removed; for ad network code use HTML/JS code |
| Link URL | Where a click goes. Leave empty if the content has its own links |
| Link target | **New tab** (default) or **Same tab** |

Best for native advertising that matches your site design. Keep it short; it is an ad, not an article.

## HTML/JS code

![An HTML/JS code ad in the editor: the pasted ad code with its placements](../images/ad-editor-code.webp)

Paste a tag from an ad network such as Media.net or Ezoic, or your own script.

| Field | What it does |
|-------|--------------|
| Ad code | The HTML or JavaScript to run |
| Run in a sandbox (isolated frame) | Shows the code inside its own frame so it cannot change the rest of the page. Some ad networks do not work in a frame |

Only paste code you trust: it runs on every page the ad shows on. Scripts are kept only when an administrator or editor (anyone with WordPress's unfiltered HTML permission) saves the ad; for anyone else they are removed. For Google AdSense use the AdSense type instead. Test the ad and check it on a phone before relying on it.

## Google AdSense

![A Google AdSense ad in the editor: AdSense ad unit ID, Publisher ID and Ad unit type, placed after a paragraph](../images/ad-editor-adsense.webp)

Native AdSense support, with the AdSense script loaded once per page however many units you add.

| Field | What it does |
|-------|--------------|
| AdSense ad unit ID | Required. The unit ID from your AdSense account, for example `1234567890` |
| Publisher ID | Uses the site Publisher ID from Settings when empty. Fill it in only for an ad that belongs to a different account |
| Ad unit type | Display (default), Display wide shape, Display tall shape, Display box shape, In-article, In-feed or Multiplex |
| Layout key | For In-feed units: the layout key from AdSense |
| Enable full-width responsive | For Display units: lets the unit fill the screen width on phones |

An AdSense ad with no unit ID, or with no Publisher ID on the ad or in Settings, cannot be published; the page tells you which is missing. The unit's size comes from the ad's **Sizing** box: **Responsive** lets AdSense fit the space, **Fixed size** makes a fixed-size unit. AdSense ads saved before 3.2.0 keep the size they had; the Sizing box shows it, and the next Update stores it there.

Set your site-wide Publisher ID once under **Settings -> Ads & display -> Google AdSense** (see [Google AdSense](../integrations/030-google-adsense.md)).

## Email capture

![An Email capture ad in the editor: a newsletter signup with headline, description, button and colours, placed before or after post content](../images/ad-editor-email-capture.webp)

An inline newsletter signup form shown as an ad, so you can grow your own list from any placement.

| Field | What it does | Default |
|-------|--------------|---------|
| Headline | Form heading | Subscribe to our newsletter |
| Description | Optional text below the headline | - |
| Button text | Submit label | Subscribe |
| Success message | Shown after a successful signup | Thank you for subscribing! |
| Show name field | Adds a name input; the email field is always there | Off |
| Redirect URL (optional) | Sends the visitor to this page after signing up instead of showing the message | - |
| Privacy text | Small print under the button; empty shows nothing | - |
| Colors: Background, Text, Button | Form styling | `#ffffff`, `#1d2327`, `#2271b1` |

A visitor can close the form; it stays hidden for 7 days (developers can change this with the `wbam_email_capture_cookie_days` filter). Captured leads are saved under **Ad Manager -> Email Captures**, where you can search, filter by ad and export them. See [Email Capture](050-email-capture.md).

## Next steps

- [Placements](010-placements.md) - where each ad can appear.
- [Creating and Managing Ads](../usage/000-creating-and-managing-ads.md) - the full edit workflow.
