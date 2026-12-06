# BuddyPress Integration

When BuddyPress is active, WB Ad Manager adds placements for the activity stream and the member and group directories, plus three widgets for BuddyPress sidebars. No configuration is needed: they appear in the **Placements** box as soon as BuddyPress is on. Without BuddyPress they stay hidden, and the **Placements** table in **Settings -> Ads & display** shows them as "Integration inactive".

## Placements added

| Placement | Where it renders |
|-----------|------------------|
| BuddyPress activity stream | Inside the activity stream, between activity items |
| Before the members list | Above the list of members in the Members directory |
| After the members list | Below the list of members in the Members directory |
| Before the groups list | Above the list of groups in the Groups directory |
| After the groups list | Below the list of groups in the Groups directory |

For the activity stream you choose **Insert after activity** (default 3) and can tick **Keep repeating at that interval** to show the ad again every N items.

## Widgets added

Under **Appearance -> Widgets**, three widgets show ads in BuddyPress sidebars. Each has an optional **Title**, and an **Ad** menu to show one ad (or rotate ads from the placement).

- **WBAM: BuddyPress Profile Ad** - member profile pages only.
- **WBAM: BuddyPress Group Ad** - group pages only.
- **WBAM: BuddyPress Activity Ad** - activity pages only.

## Use it

1. Confirm BuddyPress is active.
2. Create or edit an ad.
3. In the **Placements** box, tick the BuddyPress positions you want.
4. Publish.

Targeting, scheduling and rotation work the same as for any other placement. A logged-in member's BuddyPress profile country can also drive geo targeting - see [Targeting and Scheduling](../features/030-targeting-and-scheduling.md).

## Next steps

- [bbPress Integration](010-bbpress.md)
- [Jetonomy Integration](020-jetonomy.md)
