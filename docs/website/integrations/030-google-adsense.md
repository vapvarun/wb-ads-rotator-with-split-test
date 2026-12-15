# Google AdSense

WB Ad Manager has native AdSense support. It manages the AdSense script for you (loaded once per page) and can gate loading behind visitor consent.

## Set your Publisher ID once

1. Go to **Ad Manager -> Settings -> Ads & display**, **Google AdSense** card.
2. Paste your **Publisher ID** (`ca-pub-...`) from your AdSense account.
3. Click **Save Changes**. This becomes the default for every AdSense ad.

## Create an AdSense ad

1. **Ad Manager -> Ads -> All Ads -> Add New Ad**.
2. Ad type: **Google AdSense**.
3. Enter your **AdSense ad unit ID** (the **Publisher ID** field uses your site setting when left empty).
4. Choose an **Ad unit type** (Display, Display wide shape, Display tall shape, Display box shape, In-article, In-feed or Multiplex), then set the size in the **Sizing** box: **Responsive**, or **Fixed size** for a fixed-size unit.
5. Tick placements and publish. An ad missing its unit ID or a Publisher ID is kept as a draft and tells you what to add.

The **Ad code** type is meant for other ad networks. For AdSense, use the AdSense type so the unit's size and script are handled for you.

## Auto ads

Turn on **Auto ads** in the same **Google AdSense** card to let Google place ads across your site automatically. It needs the Publisher ID above and stays off without one; saving tells you so. This is separate from the per-ad AdSense type.

## Consent and privacy

In the **Google AdSense** card, turn on **Wait for cookie consent before loading AdSense** to load AdSense only after the visitor accepts cookies. It works with Cookie Notice, CookieYes, Complianz and other consent plugins. See [Settings](../usage/010-settings.md).

## Next steps

- [Ad Types](../features/000-ad-types.md)
- [Settings](../usage/010-settings.md)
