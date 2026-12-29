# Link Shortcodes

Display managed (short, tracked) links from the Links module. See [Link Management](../features/040-link-management.md) to create links first.

## `[wbam_link]` - a single tracked link

Renders an `<a>` tag for one managed link, counting every click.

```
[wbam_link id="123"]
[wbam_link id="123"]Custom anchor text[/wbam_link]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `id` | `0` | Link ID (use `id` or `slug`) |
| `slug` | (empty) | Link slug, an alternative to `id` |
| `text` | (empty) | Anchor text; falls back to shortcode content, then the link name |
| `class` | (empty) | Extra CSS class |
| `nofollow` | (empty) | `true`/`false`; empty uses the link's own setting |
| `sponsored` | (empty) | `true`/`false`; empty uses the link's own setting |
| `new_tab` | (empty) | `true`/`false`; empty uses the link's own setting |

If the link is missing or inactive, the shortcode shows just your anchor text with no link, so a sentence never breaks. Anyone who can edit posts also sees a short note saying why.

## `[wbam_links]` - a list of links

Renders multiple active links as a list, inline row, or grid.

```
[wbam_links category="partners" format="grid" limit="6"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `category` | `0` | Link category slug or ID to filter by, for example `partners`. A category that does not exist shows nothing |
| `type` | (empty) | Filter by link type: `affiliate`, `guest_post`, `external`, `internal`, `paid_link`, `exchange` or `sponsored_post` |
| `limit` | `10` | Maximum links to show |
| `orderby` | `name` | `id`, `name`, `click_count`, `created_at`, `updated_at` or `status` (anything else sorts by newest) |
| `order` | `ASC` | `ASC` or `DESC` |
| `class` | (empty) | Extra CSS class on the list wrapper |
| `item_class` | (empty) | Extra CSS class on each item |
| `format` | `list` | `list`, `inline`, or `grid` |

Only active links are shown, and nothing is output when none match. `list` shows a list, `inline` a comma-separated row, `grid` a grid of items.

## `[wbam_link_url]` - just the URL

Outputs the link's URL as plain text, for use inside your own markup: the short URL, or the destination when the link has **Use a short URL** switched off. It outputs nothing for a missing or inactive link.

```
<a href="[wbam_link_url id="123"]">Buy the book</a>
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `id` | `0` | Link ID (use `id` or `slug`) |
| `slug` | (empty) | Link slug, an alternative to `id` |

## Next steps

- [Ad Shortcodes](000-ad-shortcodes.md)
- [Partnership Inquiry Form](020-partnership-inquiry-form.md)
