# Ad Shortcodes

Use these shortcodes to display ads by ID anywhere shortcodes run - posts, pages, and text/HTML widgets. The **Use this ad** box on every saved ad's edit screen gives you the exact shortcode with a Copy button. For automatic placement (header, footer, content), use the **Placements** box on the ad instead - no shortcode needed.

## `[wbam_ad]` - one ad by ID

```
[wbam_ad id="123"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `id` | `0` | Ad post ID (required) |
| `class` | (empty) | Extra CSS class on the ad wrapper |

Example with a class:

```
[wbam_ad id="123" class="my-custom-ad"]
```

## `[wbam_ads]` - several ads by ID

```
[wbam_ads ids="1,2,3"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `ids` | (empty) | Comma-separated ad post IDs (required) |
| `class` | (empty) | Extra CSS class on each ad wrapper |

Example:

```
[wbam_ads ids="10,20,30" class="partner-logo"]
```

## What visitors and editors see

A shortcode shows the ad you named even if no placement is ticked on it. It still obeys the ad's schedule, caps, device and country rules, and an ad that is Off or not published never shows. If an ad cannot show, visitors see nothing, while anyone who can edit ads sees a short note saying why (for example "There is no ad with ID 7" or "Turned off in Ad status."). `[wbam_ads]` wraps the ads it shows in one container.

## Blocks and widgets

You can also place an ad without a shortcode:

- **WB Ad** block - shows the one ad you pick.
- **WB Ad Placement** block - shows the ad a placement's rotation and targeting pick on each page load, which is how you use [your own placements](../features/010-placements.md#your-own-placements) in a block theme.
- **WB Ad** widget - on a classic theme, under **Appearance -> Widgets**: pick one ad, or choose a placement in **Rotate ads from**.

## Using shortcodes in templates

In a PHP theme template:

```php
echo do_shortcode( '[wbam_ad id="123"]' );
```

Or call the helper directly - see [Helper Functions](../developer-guide/020-helper-functions.md).

## Next steps

- [Link Shortcodes](010-link-shortcodes.md)
- [Partnership Inquiry Form](020-partnership-inquiry-form.md)
