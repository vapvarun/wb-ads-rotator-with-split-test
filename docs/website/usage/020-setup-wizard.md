# Setup Wizard

The Setup Wizard runs the first time you activate WB Ad Manager. In three short steps it adds sample ads so you can see where ads show on your site. It is optional: skip it and create your own ads any time. Only administrators see it.

![The Setup Wizard welcome screen: Welcome to WB Ad Manager!, with Start setup and Skip setup](../images/setup-wizard.webp)

## Start or skip it

After activation, a notice at the top of the admin says "Welcome to WB Ad Manager!" with two buttons:

- **Run setup** opens the wizard (`wp-admin/index.php?page=wbam-setup`).
- **Skip setup** hides the notice for good and takes you to the Ads list. Closing the notice with its X does the same.

If WB Ad Manager Pro is active and its own first-run wizard is not finished, **Run setup** opens the Pro wizard instead, so you only go through one guided setup.

## The steps

1. **Welcome** - what the wizard adds, and what Free and Pro each do (Free: show your own ads and AdSense; Pro: sell ad spots to advertisers). Click **Start setup**, or **Skip setup**.
2. **Sample ads** - pick the samples to add (all three are ticked): a header banner, a sidebar ad, and an ad after the second paragraph of posts. Click **Create sample ads**, or **Skip this step**. Only you and other people who can edit posts see the samples while logged in; visitors and members never do. On a theme with widget areas the sidebar sample goes into your first sidebar; on a block theme you add it to a page or template with the WB Ad block.
3. **Ready** - lists where each sample ad shows, links to **View your site**, **View your ads**, **Add New Ad** and **Settings**, and has a **Remove sample ads** button. **Go to all ads** finishes the setup and the welcome notice stops appearing.

**Skip setup** at the bottom leaves the wizard at any step and opens the Ads list. The setup notice does not come back; you can still open the wizard later.

## What the sample ads say

Each sample reads "Sample ad - replace me in WB Ad Manager". With WB Ad Manager Pro and a published Advertise page, the samples add an "Advertise on this site" link to it; otherwise they have no link. Samples rank below your own ads, so a real ad in the same place always wins.

## Removing the sample ads

Use **Remove sample ads** on the Ready step, or **Settings -> Tools & license -> Sample content**. Only the ads the wizard added are removed, together with the widgets that showed them. An ad you have edited since is kept, and the page says so. Your own ads are never touched.

## Next steps

- [Quick Setup](../getting-started/010-quick-setup.md)
- [Settings](010-settings.md)
