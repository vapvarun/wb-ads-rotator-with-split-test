# Target ads by device and country

> **Included in Free** - no Pro license needed.

Show a mobile app banner only to phone visitors, or hide a promotion from countries you do not ship to. Both rules are set on the ad itself and checked before the ad is chosen.

## Target by device

1. Open the ad: **Ad Manager -> Ads -> All Ads**, then the ad.
2. In the **Visitor conditions** box, find **Devices**.
3. Tick **Desktop**, **Tablet** and/or **Mobile**. Leave all three unticked to show the ad on every device.
4. Click **Update**.

Visit the page on a phone and on a desktop to confirm the ad appears only where you expect. On a site with a page cache, turn on your cache plugin's separate mobile cache, or one saved copy of the page goes to every device. See [Ads on a cached site](../troubleshooting/000-common-issues.md#ads-on-a-cached-site).

## Target by country

Country targeting needs a location source, which is off until you choose one.

1. Go to **Settings -> Location**.
2. Turn on **Geolocation** and pick a **Provider**:
   - **MaxMind database (local file)**: a GeoLite2 Country file you upload with **Upload .mmdb file**. It stays on your server and nothing is sent anywhere.
   - **HTTPS API (ipinfo.io)**: needs a free API key; the visitor's IP address is sent to ipinfo.io over HTTPS.
3. Click **Save Changes**. If the provider has a problem, the screen tells you.

Once geolocation is on, the country breakdown in reports is filled too. Counting an ad never waits on the provider: a new visitor's country is looked up in the background and added to their views a moment later. If the provider cannot be reached, those views keep no country.

Then, on the ad:

1. Open the **Geo targeting** box and tick **Enable geo targeting for this ad**.
2. Choose a **Targeting mode**: **Show only in selected countries** or **Show everywhere except selected countries**.
3. Pick the countries.
4. Decide whether to **Show ad to visitors with unknown location**. Location can be unknown behind a VPN or on a local address. It is also unknown on a new visitor's first page view: the country is looked up in the background so the page never waits, and from the next page view the visitor's country is used.
5. Click **Update**.

If Geolocation is still off, the box warns you that the rules have no effect yet and links to the setting.

## Combine with other rules

Device and country rules work together with display rules, user status and the schedule: an ad shows only when every rule it has passes. See [Targeting and Scheduling](../features/030-targeting-and-scheduling.md).

## Next steps

- [Settings](../usage/010-settings.md)
- [Rotation and Split Testing](../features/020-rotation-and-split-testing.md)
