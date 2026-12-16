# Quick Setup

Publish your first ad and see it on the front end. There is nothing to build first: each ad carries its own placement checkboxes, and ads sharing a placement rotate automatically.

## Step 1 - Create an ad

1. Go to **Ad Manager -> Ads -> All Ads -> Add New Ad**.
2. Enter a **Title**. It is for you only; visitors never see it.
3. In the **Ad settings** box, choose an ad type: Image ad, Rich content, Ad code, Google AdSense or Email capture.
4. Fill in the content for that type (see [Ad Types](../features/000-ad-types.md)).
5. In the **Placements** box, tick where the ad should appear (header, footer, content and more).
6. In the **Ad status** box, leave the ad **On** and set **Priority** from 1 to 10 (default 5). When ads compete for the same placement, a higher number wins a bigger share of views.
7. Click **Publish**. Publishing an ad turns it on, so it can go live straight away.

![The ad editor for an image ad, with the ad type cards, image fields, and the status and sizing boxes on the right](../images/ad-editor.webp)

An ad that is missing something it needs stays a draft and tells you what to add. An AdSense ad with no ad unit ID is one example.

## Step 2 - Display the ad

You have three ways to show an ad:

- **Automatic placements** - the boxes you ticked in the **Placements** box. No shortcode needed.
- **Shortcode** - put an ad anywhere by ID. The **Use this ad** box on the ad's edit screen has the exact shortcode with a Copy button.

  ```
  [wbam_ad id="123"]
  ```

- **Blocks and widgets** - the **WB Ad** block (one ad you pick) and the **WB Ad Placement** block (the ad a placement chooses), or the **WB Ad** widget on a classic theme.

To show several specific ads at once:

```
[wbam_ads ids="1,2,3"]
```

See [Ad Shortcodes](../shortcodes/000-ad-shortcodes.md) for all attributes.

## Step 3 - Check that it works

1. Open a page where the ad should show. Visitors who are not logged in see exactly what your readers see.
2. Open **Ad Manager -> Ads -> All Ads**. The **Status** column shows **Live**, **Scheduled**, **Ended**, **Not showing**, **Off**, **Draft** or **Waiting for review**, with a one-line reason when the ad is not live.
3. After a few visits, the **Views** and **Clicks** columns fill in for each ad. Your own views as an administrator and search engine bots are not counted.

## Ad statuses

| Status | Meaning |
|--------|---------|
| Live | Published, switched on, in its dates, and set to show somewhere |
| Scheduled | Has a start date in the future |
| Ended | Past its end date, or used up its total views |
| Not showing | Published but something keeps it off, for example no placement is on the site yet |
| Off | Switched off in the **Ad status** box |
| Draft | Saved but not published |
| Waiting for review | Submitted and waiting for you to publish it |

## Next steps

- [Placements](../features/010-placements.md) - every location an ad can appear.
- [Rotation and Split Testing](../features/020-rotation-and-split-testing.md) - how the winning ad is chosen.
- [Targeting and Scheduling](../features/030-targeting-and-scheduling.md) - control who sees each ad and when.
