# Link Management

The Links module turns long, messy outbound URLs into clean branded links on your own domain, tracks every click, and lets you manage SEO attributes in one place. Find it under **WB Ad Manager -> Links** (enable the Links module under **Settings -> Features** if the menu is hidden).

## Why cloaked links

Instead of pasting a raw affiliate URL like `amazon.com/gp/product/B07XYZ?ref=affiliate_123`, you publish a short branded link like `yoursite.com/go/book`. Benefits:

- **Click tracking** - counts per link, including unique clicks.
- **One place to edit** - change the destination once, every use updates.
- **SEO control** - add `rel="nofollow"` or `rel="sponsored"`.
- **Organization** - group links into categories.
- **Expiry** - set links to deactivate after a date.

## Create a link

1. Go to **WB Ad Manager -> Links -> Add New**.
2. Enter a **Name** (used as default anchor text) and the **Destination URL**.
3. Pick a **Link Type**. It sets the starting link options: an **Internal** link starts as a normal followed link that opens in the same tab; every other type starts with `rel="nofollow"`, `rel="sponsored"` and open-in-new-tab. You can change each box before saving.
4. Optionally set a slug and a category.
5. Save. The edit screen shows the **Short URL** (your cloak prefix, for example `yoursite.com/go/your-slug`) and the shortcode once each, in full, with a Copy button, plus the link's clicks and dates.

## Link categories

Group links under **WB Ad Manager -> Links -> Categories** (for example: sponsors, partners, resources, affiliates). Categories can be used to render link lists with `[wbam_links]`.

## Cloak prefix and inactive links

Under **Settings -> Links -> Link Cloaking**:

| Setting | What it does | Default |
|---------|--------------|---------|
| Link URL Prefix | The URL segment for cloaked links, e.g. `go`. Links already published under an earlier prefix keep working after you change it. | `go` |
| Inactive link action | What happens when an inactive or expired link is opened: show 404, redirect home, or redirect to a custom URL. | Show 404 |
| Inactive link URL | The custom URL for the "redirect to custom URL" action (shown only for that action). | (empty) |

## Display links

- Single link: `[wbam_link id="123"]Anchor text[/wbam_link]`
- A list of links: `[wbam_links category="5"]`
- Just the URL: `[wbam_link_url id="123"]`

See [Link Shortcodes](../shortcodes/010-link-shortcodes.md) for every attribute.

## Link partnerships

The module also accepts inbound partnership requests (paid link, link exchange, sponsored post) through an on-site form, with an accept/reject workflow and automatic emails. On each request you can write a **Reply to requester**: the requester sees it on their dashboard and in the accepted or not accepted email. **Internal notes** stay with you and are never shown or sent. See [Partnership Inquiry Form](../shortcodes/020-partnership-inquiry-form.md).

## Next steps

- [Link Shortcodes](../shortcodes/010-link-shortcodes.md)
- [Settings](../usage/010-settings.md)
