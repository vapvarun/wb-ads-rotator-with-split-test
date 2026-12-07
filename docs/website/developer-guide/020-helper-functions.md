# Helper Functions

WB Ad Manager defines a few global PHP helpers you can call from a theme template or another plugin.

## `wbam_display_ad( $ad_id, $options = array() )`

Returns the rendered HTML for one ad by ID. Because you named the ad, it shows even when no placement is ticked on it, but its schedule, caps, device and country rules, and its On/Off switch still apply; an ad that cannot show returns an empty string.

```php
echo wbam_display_ad( 123 );
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$ad_id` | int | The ad post ID |
| `$options` | array | Optional display options passed to the placement engine (for example `class`, an extra CSS class) |

## `wbam_get_ads( $placement_id )`

Returns the IDs of the ads that pass targeting and scheduling for a given placement, highest delivery tier and priority first.

```php
$ads = wbam_get_ads( 'header' );
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$placement_id` | string | A placement ID such as `header`, `footer`, `content` or `widget` (see [Placements](../features/010-placements.md)) |

## `wbam()`

Returns the main plugin instance, from which you can reach the placement engine and other subsystems.

```php
$engine = wbam()->placements();
```

## Rendering an ad by shortcode in PHP

If you prefer shortcodes in templates:

```php
echo do_shortcode( '[wbam_ad id="123"]' );
```

## Next steps

- [Hooks and Filters](010-hooks-and-filters.md)
- [Ad Shortcodes](../shortcodes/000-ad-shortcodes.md)
- [Add-on UI Kit](040-addon-ui-kit.md)
