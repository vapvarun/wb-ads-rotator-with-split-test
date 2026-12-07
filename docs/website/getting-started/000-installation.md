# Installing WB Ad Manager

WB Ad Manager is the free ad-management plugin from Wbcom Designs. This guide takes you from zero to an active install you can verify.

## Requirements

| Requirement | Minimum |
|-------------|---------|
| WordPress | 6.9 or higher |
| PHP | 8.1 or higher |
| User role | Administrator (`manage_options`) |

## Install from the WordPress dashboard

1. Go to **Plugins -> Add New**.
2. Search for **WB Ad Manager**.
3. Click **Install Now**, then **Activate**.

## Install by uploading a ZIP

If you downloaded the plugin ZIP from wbcomdesigns.com:

1. Go to **Plugins -> Add New -> Upload Plugin**.
2. Choose the ZIP file.
3. Click **Install Now**, then **Activate**.

## What happens on activation

On first activation the plugin:

- Adds an **Ad Manager** menu to the admin sidebar (megaphone icon).
- Creates the tables that hold view and click counts, short links, link categories, partnership requests and captured emails.
- Takes you to the **Setup Wizard** so you can add three sample ads and see where ads show (see [Setup Wizard](../usage/020-setup-wizard.md)). Bulk-activating several plugins at once skips this redirect; the wizard notice then waits on your next admin screen.

## After activation

The **Ad Manager** menu holds:

- **All Ads** and **Add New** - create and manage ads. The list shows each ad's type, placements, views, clicks and a status badge.
- **Email Captures** - the addresses visitors left through Email Capture ads.
- **Ad Tags** - group ads by sponsor, season or campaign.
- **All Links**, **Link Categories** and **Partnerships** - short tracked links and partnership requests. These appear only while the Link Manager is on in **Settings -> General**.
- **Settings** - how and where ads show.
- **Help & Docs**, and **Upgrade to Pro** while Pro is not installed.

## Verify the install

1. Publish one ad (see [Quick Setup](010-quick-setup.md)).
2. Copy the shortcode from the **Use this ad** box on the ad's edit screen, for example `[wbam_ad id="123"]`.
3. Paste it into any page and view the page on your site. The ad should show.
4. If it does not, the line under **Status** on the Ads list says why, and anyone who can edit ads sees the same reason where the shortcode sits.

## Next steps

- [Quick Setup](010-quick-setup.md) - publish your first ad in a few minutes.
- [Ad Types](../features/000-ad-types.md) - pick the right ad format.

## Troubleshooting

If the plugin will not activate, confirm PHP 8.1+ and WordPress 6.9+, then check the error log. See [Common Issues](../troubleshooting/000-common-issues.md).
