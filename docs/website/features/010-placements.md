# Placements

A placement is a location where an ad can render. Each ad carries a **Placements** metabox - check every location where it should appear. Assign the same placement to several ads and they rotate (see [Rotation and Split Testing](020-rotation-and-split-testing.md)).

## Built-in placements

These twelve placements are always available.

| Placement | Where it renders |
|-----------|------------------|
| Header | Top of the page (`wp_body_open`, plus common theme hooks) |
| Footer | Bottom of the page (`wp_footer`) |
| Before/After Content | Around single post/page content (`the_content`) |
| After Paragraph | After a chosen paragraph, with an optional repeat |
| Before Posts Archive | Before the first post on archive/blog pages (`loop_start`) |
| After Posts Archive | After the last post on archive/blog pages (`loop_end`) |
| Between Posts | Between posts on the blog, archive and search result lists: after every 3 posts by default, up to 3 per page |
| Widget | Any widget area, via a WB ad widget set to rotate Widget (the default) |
| Sticky/Floating | Fixed bar or corner (`wp_footer`) |
| Popup/Modal | Overlay with trigger conditions (`wp_footer`) |
| Comments | Around the comment section |
| Shortcode | Manual placement with `[wbam_ad]` / `[wbam_ads]` |

The **Shortcode** placement is used only through shortcodes, so it does not appear as a checkbox in the placement picker.

## Choosing which placements are open

Under **Settings -> Ads & Display -> Placements**, the **On** column decides which placements may show ads on your site (a site-wide allowlist). By default every placement is open. This is a site owner gate, not a Free/Pro gate - all twelve placements above are in the free plugin, including sticky and popup.

## Between Posts

Between Posts shows an ad inside the list of posts on your blog page, category, tag, author and date archives, and search results.

Where it goes is set once for the whole site, on its row in **Settings -> Ads & Display -> Placements**:

- **After every** - how many posts come before each ad (default 3, so after post 3, 6 and 9).
- **Up to** - how many ads one page shows (1, 2 or 3; default 3). Pick 1 for a single ad after the first group of posts.

Because the position belongs to the placement and not to each ad, every ad that runs there shows in the same spot, so you can sell it as "after post 3". When several ads share it, each position on the page shows a different ad while there are unshown ones left.

How it fits your theme:

- The ad takes a full row of the list. In a grid or masonry layout it spans every column, lined up with the cards.
- In a grid, choose a number that fills whole rows (for example 2 or 4 in a two-column grid), or the row holding the last post before the ad has an empty cell. Some grids move a later post into that cell, so the ad shows one post further down.
- It shows only in the page's own post list: not on single posts and pages, not in "Related posts" or "Latest posts" blocks, not in sidebars or feeds.
- A list with fewer posts than the number you set shows no ad and leaves no gap. Each page of an archive starts counting again, and so does each batch a "load more" button adds.

## Your own placements

The built-in **Widget** placement is one pool: every ad widget rotates the same ads. To sell two spots in one sidebar separately, for example a "Top Sidebar" and a "Bottom Sidebar" package, add your own placements.

1. Go to **Settings -> Ads & Display -> Placements**. Under the table, in **Add a placement**, type a name (for example `Top Sidebar`), pick a **Size** (Box, Banner, Tower or Billboard) and click **Add placement**. Repeat for `Bottom Sidebar`.
2. Both appear in the placements table with the built-in ones, with the same **On**, **Advertisers** and **Live ads** columns. Ads, packages and the advertiser's placement step list them by name and size.
3. Show each one on the site:
   - **Classic theme:** under **Appearance -> Widgets**, add a WB Ad Manager widget (or a BuddyPress or bbPress ad widget) and set **Rotate ads from** to `Top Sidebar`. Add a second widget set to `Bottom Sidebar`. Each widget rotates only the ads in its own placement.
   - **Block theme:** add the **WB Ad Placement** block to a template or page and pick the placement in the block settings.
4. Tick the placement on the ads that should run there, or sell it in a package (Pro).

A placement only shows where a widget or block is set to it. Until one is, advertisers are not offered it and a package selling only that placement shows as unavailable. A widget or block shows nothing when its placement has no live ad, so the sidebar never shows an empty box.

**Rename** a placement from its row (**Rename or remove**). Only the name changes: ads, packages and widgets keep working.

**Remove** is offered only while nothing uses the placement. While a running ad or an active package (Pro) uses it, the row lists them instead of a Remove button; take the placement off those first. A widget whose placement was removed rotates Widget again.

Your placements are stored with the plugin settings, so they stay the same when you switch theme. After a switch, put the widgets back in the new theme's widget areas.

## Community placements

When a supported community platform is active, its placements register automatically:

- **BuddyPress** - activity stream plus four directory positions. See [BuddyPress](../integrations/000-buddypress.md).
- **bbPress** - one `bbpress` placement covering seven forum/topic/reply positions. See [bbPress](../integrations/010-bbpress.md).
- **Jetonomy** - seven sidebar and topic/reply positions. See [Jetonomy](../integrations/020-jetonomy.md).

## Next steps

- [Rotation and Split Testing](020-rotation-and-split-testing.md) - how a placement picks which ad to show.
- [Targeting and Scheduling](030-targeting-and-scheduling.md) - narrow where and to whom an ad runs.
