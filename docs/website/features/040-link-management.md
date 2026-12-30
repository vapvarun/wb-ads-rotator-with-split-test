# Link Management

The Links module turns long, messy outbound URLs into clean branded links on your own domain, tracks every click, and lets you manage SEO attributes in one place. Find it under **Ad Manager -> Short Links -> All Links**. If the menu is missing, turn on **Enable the link manager** under **Settings -> General**.

## Why short links

Instead of pasting a raw affiliate URL like `amazon.com/gp/product/B07XYZ?ref=affiliate_123`, you publish a short branded link like `yoursite.com/go/book`. Benefits:

- **Click tracking** - a click count per link, shown in the **Clicks** column. Crawlers, link-preview fetchers and other bots are not counted.
- **One place to edit** - change the destination once, every use updates.
- **SEO control** - add `rel="nofollow"` or `rel="sponsored"`.
- **Organization** - group links into categories.
- **Expiry** - set an **Expiration date**, or switch a link to **Inactive**, without deleting its click history.

## Create a link

1. Go to **Ad Manager -> Short Links -> All Links -> Add new link**.
2. Enter a **Name** (a private label, also the default anchor text) and the **Destination URL**, including any affiliate or tracking parameters. Visitors never see them in your content.
3. Pick a **Link type**: Affiliate, Guest post, External, Internal, Paid link, Link exchange or Sponsored post. It labels the link so you can filter and report by type, and sets the starting options: an **Internal** link starts as a normal followed link that opens in the same tab; every other type starts with **Add rel="nofollow"**, **Add rel="sponsored"** and **Open in new tab** ticked. You can change each box before saving.
4. Optionally set a **Slug**, a **Category**, an **Expiration date** and a **Description**.
5. Choose a **Redirect type**: **307 Temporary** (the safe default), **302 Found** or **301 Permanent**. Only pick 301 for a destination that will never change.
6. Click **Create link**. The page then shows your **Short URL** and the **Shortcode**, each with a copy button, and a **Test link** button. The edit screen also lists the link's clicks and dates.

**Use a short URL** can be switched off per link, so the link points straight at the destination instead of going through your site. **Open in new tab** only applies when you use the `[wbam_link]` shortcode; a pasted short URL opens in the same tab.

## Link categories

Group links under **Ad Manager -> Short Links -> Link Categories** (for example: sponsors, partners, resources, affiliates) with **Add new category**. Each category has a name, slug and description, and the list shows how many links it holds. Use a category to filter the links list and to show a group with `[wbam_links]`.

## Manage many links

The **All Links** list shows Name, Destination, Short URL, Type, Clicks, Status and Created. The tabs above it show **All**, **Active**, **Inactive** or **Expired** links. An active link past its expiration date is listed under Expired. Search, filter by type or category, and sort by name, clicks, status or date. Tick links to **Activate**, **Deactivate** or **Delete** many at once.

## Link prefix and inactive links

Under **Settings -> Links -> Short links**:

| Setting | What it does | Default |
|---------|--------------|---------|
| Link URL prefix | The URL segment for short links, e.g. `go`. Links already published under an earlier prefix keep working after you change it. | `go` |
| Inactive link action | What happens when an inactive or expired link is opened: **Show 404 page**, **Redirect to homepage** or **Redirect to custom URL**. | Show 404 page |
| Inactive link URL | The custom URL for the "redirect to custom URL" action (shown only for that action). | (empty) |

## Display links

- Single link: `[wbam_link id="123"]Anchor text[/wbam_link]`
- A list of links: `[wbam_links category="partners"]`, with the category's slug or ID
- Just the URL: `[wbam_link_url id="123"]`

See [Link Shortcodes](../shortcodes/010-link-shortcodes.md) for every attribute.

## Link partnerships

The module also accepts inbound partnership requests (paid link, link exchange, sponsored or guest post) through an on-site form. They land under **Ad Manager -> Short Links -> Partnerships**, where you accept, reject or mark each one as spam; you get an email for each new request, and the requester is emailed when you accept or reject. On each request you can write a **Reply to requester**: the requester sees it on their dashboard and in the accepted or not accepted email. **Internal notes** stay with you and are never shown or sent. See [Partnership Inquiry Form](../shortcodes/020-partnership-inquiry-form.md).

## Next steps

- [Link Shortcodes](../shortcodes/010-link-shortcodes.md)
- [Settings](../usage/010-settings.md)
