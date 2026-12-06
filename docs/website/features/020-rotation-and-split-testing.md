# Rotation and Split Testing

When more than one ad targets the same placement, WB Ad Manager rotates them by priority and lets you compare how they perform side by side.

## How rotation works

For each placement, on each page load, the plugin:

1. Collects every published, switched-on ad that has this placement ticked.
2. Drops any ad that fails its targeting or scheduling, or has used up its view caps (see [Targeting and Scheduling](030-targeting-and-scheduling.md)).
3. Draws one winner at random, weighted by each ad's **Priority** (1-10, default 5). A priority-8 ad is shown roughly twice as often as a priority-4 ad.

If the drawn ad cannot render, the next one is drawn until none are left. By default an ad shows at most once per page, so two placements on the same page pick different ads instead of repeating one.

Ads are also grouped by who they are for. Ads sold to advertisers (Pro) are served first, then your own house ads, then the setup wizard's sample ads, so a sample never pushes out a real ad. Priority decides between ads of the same group.

## Setting priority

Open an ad and drag the **Priority** slider in the **Ad status** box (1-10). The higher the number, the bigger the share of views when ads compete for a placement.

## Comparing ads

The line under the Priority slider tells you how many other ads share this ad's placements and about what share of views this ad wins at its priority. The **Views** and **Clicks** columns on the Ads list give each ad's totals side by side.

To compare two creatives:

1. Create two or more ads with the same placement ticked.
2. Give them the same priority so they split traffic evenly.
3. Let them run, then compare their **Views** and **Clicks** on the Ads list.
4. Turn the weaker ones **Off** in their **Ad status** box.

## What the free plugin does and does not do

- Free: priority-weighted rotation, view and click tracking, the share-of-views hint, and the side-by-side comparison on the Ads list.
- Pro (**WB Ad Manager Pro**): A/B tests that split traffic between an original ad and its variants with a significance readout, campaigns with budgets and pacing, and a setting for how many ads a placement shows at once. An A/B test box appears in the ad editor only when Pro is active.

## Next steps

- [Targeting and Scheduling](030-targeting-and-scheduling.md)
- [Creating and Managing Ads](../usage/000-creating-and-managing-ads.md)
