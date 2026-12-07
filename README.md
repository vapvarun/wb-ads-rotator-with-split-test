# WB Ad Manager

Ad management for WordPress: place ads, rotate and compare them, track affiliate links, and run ads inside BuddyPress, bbPress and Jetonomy.

## What it does

WB Ad Manager places ads on your site and decides who sees them. Create an ad, pick where it shows, and set rules for device, country, schedule and user.

- **Five ad types:** image, rich content, HTML or JavaScript code, Google AdSense and email capture.
- **Many placements:** header, footer, before and after content, after a chosen paragraph, archives, between posts, sticky bars, popups, comments, widgets and a shortcode.
- **Rotation and comparison:** several ads share one placement by weight, with a side-by-side click-through comparison and a winner badge.
- **Targeting:** device, country (your own MaxMind file or ipinfo.io key), schedule, day of week, time of day, user and post type.
- **Frequency control:** limit how often one visitor sees an ad per day.
- **Short links:** clean branded links on your own domain, with click tracking, categories and expiry dates.
- **Link partnerships:** an inquiry form with an accept or reject workflow.
- **Email capture:** an inline subscribe form, with leads shown and exported to CSV in the admin.
- **Community placements:** BuddyPress activity and directories, bbPress forums and topics, and Jetonomy sidebar and reply positions.
- **Privacy:** visitor IP addresses are stored only as a one-way hash, and AdSense waits for consent.

## Who it is for

Publishers, bloggers, affiliate sites and community owners who want to monetise a WordPress site without a separate ad server.

## Free and Pro

This repository is the free plugin. **WB Ad Manager Pro** is a separate add-on that adds an advertiser portal, a credit wallet, campaigns, classifieds, full A/B testing with traffic splitting, advanced analytics and priority support. See the [Pro page](https://wbcomdesigns.com/downloads/wb-ad-manager-pro/) for what it includes.

## Where to get it

- Free: [WordPress.org](https://wordpress.org/plugins/wb-ads-rotator-with-split-test/)
- Product page: https://wbcomdesigns.com/downloads/wb-ad-manager/
- Pro: https://wbcomdesigns.com/downloads/wb-ad-manager-pro/

## Documentation

- Docs hub: https://docs.wbcomdesigns.com/products/wb-ad-manager/
- Release notes: https://wbcomdesigns.com/release-notes/wb-ad-manager/
- In this repo: [`docs/website/`](docs/website/)

## Requirements

- WordPress 6.9 or later
- PHP 8.1 or later
- BuddyPress, bbPress and Jetonomy are optional and only needed for their placements

## Install

1. Install the plugin from the WordPress.org directory, or upload the zip under Plugins, Add New.
2. Activate it.
3. Follow the setup wizard, which creates sample ads you can delete in one click.

Step-by-step: [`docs/website/getting-started/`](docs/website/getting-started/).

## Developer info

- REST namespace: `wbam/v1`, with endpoints for ads, analytics, links, partnerships and email captures.
- Hooks and filters: [`docs/website/developer-guide/010-hooks-and-filters.md`](docs/website/developer-guide/010-hooks-and-filters.md). The `wbam_email_captured` action forwards new leads to your own service.
- Shortcode: `[wbam_ad id="123"]`.
- Text domain and plugin folder: `wb-ads-rotator-with-split-test`. The GitHub repository was renamed, but the slug stays the same so updates and translations keep working.

## Support and licence

Support: https://wbcomdesigns.com/support/

Licensed under GPLv2 or later.
