# Hooks and Filters

WB Ad Manager fires actions and filters throughout its lifecycle so you can extend it without editing the plugin. All hooks use the `wbam_` prefix. Below are the extension points most useful to site developers; the plugin fires many more granular form hooks documented in the relevant class docblocks.

## Actions

| Hook | Arguments | Fires when |
|------|-----------|------------|
| `wbam_init` | - | The plugin finished bootstrapping |
| `wbam_placements_init` | `$engine` | The placement engine is ready |
| `wbam_register_placements` | `$engine` | Register custom placement objects |
| `wbam_register_ad_types` | `$engine` | Register custom ad types |
| `wbam_save_ad_meta` | `$post_id` | An ad's meta was saved |
| `wbam_ad_impression` | `$ad_id, $placement, $context` | A view was recorded |
| `wbam_ad_clicked` | `$ad_id, $placement, $context` | A click was recorded |
| `wbam_ad_cap_reached` | `$ad_id, $delivered` | An ad hit its frequency cap |
| `wbam_ad_serving_changed` | `$ad_id, $reason` | An ad started or stopped serving (`live`, `paused`, `unpublished`, `deleted`, `used_up`, `start`, `end`; Pro adds `campaign_{status}`, `campaign_start`, `campaign_end`). Purge a cache the plugin does not know here |
| `wbam_email_captured` | `$email, $name, $ad_id` | An Email Capture form was submitted |
| `wbam_link_clicked` | `$id, $link` | A short link was clicked |
| `wbam_before_link_redirect` | `$link, $destination` | Just before a short-link redirect |
| `wbam_partnership_created` / `_accepted` / `_rejected` | `$partnership` | Partnership lifecycle events |
| `wbam_setup_wizard_complete` | - | The setup wizard finished |
| `wbam_demo_data_cleared` | `$counts` | Demo data was purged |
| `wbam_placement_candidates` | `$ad_ids`, `$placement_id` | A placement's candidate ads, before each is checked; batch-load data for your `wbam_should_display_ad` callback here |

## Filters

| Hook | Filters |
|------|---------|
| `wbam_ads_for_placement` | The final set of ads chosen for a placement |
| `wbam_ads_eligible_for_placement` | Ads eligible for a placement before the winner is drawn |
| `wbam_ad_delivery_tier` | An ad's tier: paid (20) beats house (10) beats sample (0) for a slot |
| `wbam_rotation_pick` | The winner among same-tier ads (Pro's rotation model hooks here for paid ads) |
| `wbam_ad_link_rel` | rel on an ad's link: `sponsored noopener` for paid ads, `noopener` for house ads. An ad saved with the old per-ad nofollow option on (removed in 3.2.0) starts from its value plus `nofollow`. Return a string with `nofollow` to add it site-wide |
| `wbam_popup_repeat_days` | Days before a visitor sees a popup ad again (`$days`, `$ad_id`; default 1, 0 = every page until closed). An ad saved with the old 'Show again after' field starts from its stored value |
| `wbam_popup_skip_mobile_first_view` | Hold a popup ad back on a phone visitor's first page view (`$skip`, `$ad_id`; default false). An ad saved with the old first-view field starts from its stored value |
| `wbam_ad_output` | The rendered ad HTML |
| `wbam_purge_page_cache` | Whether a serving change asks the active page-cache plugin to clear its pages (`$purge`; default true). Return false to rely on your cache's own expiry |
| `wbam_ad_not_delivering_reason` | Editor-only notice a WB Ad block shows when its ad renders nothing (`$reason`, `$ad_id`). Pro names a missing or ended campaign |
| `wbam_placement_render_mode` | Rotate (draw `wbam_placement_ad_count` ads) vs stack (render every ad of the top delivery tier) for a placement |
| `wbam_placement_ad_count` | Ads a rotating placement shows per page load (`$count`, `$placement_id`; default 1, 0 = every eligible ad). Paid ads take the places first, house and sample ads fill the rest. Pro's "Max ads at once" column sets it |
| `wbam_enforce_page_cap` | Whether the once-per-page cap applies to an ad |
| `wbam_should_display_ad` | Master gate on whether an ad shows |
| `wbam_ad_can_enable` | Whether an ad may be switched on and served (`$can`, `$ad_id`). Every door that switches an ad on asks it, and rendering asks it again. Pro returns false for an ad whose submission was rejected, sent back, cancelled or is unpaid |
| `wbam_ad_display_rules` | The targeting rule set for an ad |
| `wbam_detected_device` | The detected device type |
| `wbam_module_defaults` / `wbam_is_module_enabled` | Optional-module list and on/off state |
| `wbam_enabled_placements` | The site placement gate |
| `wbam_ad_formats` / `wbam_placement_format_map` | Registered ad sizes and placement-to-format mapping |
| `wbam_ad_tag_taxonomy_args` | Arguments for the `wbam_ad_tag` taxonomy (relabel, widen caps, enable hierarchy) |
| `wbam_has_consent` | Consent state used for the AdSense consent gate |
| `wbam_link_redirect_url` / `wbam_link_redirect_type` | Short-link destination and HTTP redirect code |
| `wbam_link_shortcode_defaults` / `wbam_links_shortcode_defaults` | Defaults for the link shortcodes |
| `wbam_code_ad_use_sandbox` / `wbam_code_ad_sandbox_attrs` | Code-ad iframe sandboxing |
| `wbam_partnership_form_duplicate_hours` | The duplicate-submission window (default 24) |

## Recipe: add a settings section

The one Settings screen builds its sidebar from `wbam_settings_sections`, an
ordered map of `slug => array( 'label' => ..., 'render' => callable )`. Add
your own section without touching core files:

```php
// Register your own option group, separate from the plugin's own
// wbam_settings_group - an add-on section owns its own data, never the
// plugin's option.
add_action( 'admin_init', function () {
    register_setting( 'my_addon_settings_group', 'my_addon_settings', array(
        'sanitize_callback' => 'my_addon_sanitize_settings',
        'default'           => array(),
    ) );
} );

add_filter( 'wbam_settings_sections', function ( $sections ) {
    $sections['my-addon'] = array(
        'label'  => __( 'My Add-on', 'my-addon' ),
        'render' => 'my_addon_render_settings_section',
    );
    return $sections;
} );

function my_addon_render_settings_section() {
    $settings = get_option( 'my_addon_settings', array() );
    ?>
    <form action="options.php" method="post">
        <?php settings_fields( 'my_addon_settings_group' ); ?>
        <!-- Your own fields, named my_addon_settings[field] -->
        <?php submit_button(); ?>
    </form>
    <?php
}
```

A section slug the built-in icon map does not recognise falls back to a
plain circle in the settings rail rather than rendering with no icon. Each
section renders its own `<form action="options.php">` and its own Save
button - don't post through the plugin's `wbam_settings_group`; that group
belongs to the plugin's own option and sanitizer.

## Recipe: register a custom placement and a custom ad type

Both the placement engine and the ad-type registry are open at plugin init,
after the built-ins are added and before anything renders:

```php
add_action( 'wbam_register_placements', function ( $engine ) {
    $engine->register_placement( new My_Custom_Placement() );
} );

add_action( 'wbam_register_ad_types', function ( $engine ) {
    $engine->register_ad_type( new My_Custom_Ad_Type() );
} );
```

`My_Custom_Placement` implements `Placement_Interface`
(`includes/Modules/Placements/`); `My_Custom_Ad_Type` implements
`Ad_Type_Interface` (`includes/Modules/AdTypes/`). Look at one of the
built-in placements/ad types for the minimal interface to satisfy. A
placement registered after `wbam_placements_init` has already fired (for
example from a plugin that loads late) still registers immediately - see
`Placement_Engine::register_placement()`.

## Example: forward captured emails

```php
add_action( 'wbam_email_captured', function ( $email, $name, $ad_id ) {
    // Send $email to your ESP.
}, 10, 3 );
```

## Example: set your own accent colour

Ads, buttons and links take the theme's colours: BuddyX and Reign accents first, then a block theme's button colour from theme.json, then the `primary` palette colour. To pick a different accent, set the `--wbam-accent` CSS variable in your theme or in Appearance > Customize > Additional CSS:

```css
html:root {
    --wbam-accent: #0a7d4f;
}
```

Text on buttons and Pro's tints follow it. Dark mode follows the theme's own dark switch, not the visitor's operating system.

## Full hook reference

The tables above are the hooks most site developers reach for. Every
`wbam_` hook in the codebase - including internal form/admin hooks not
listed above - is regenerated from source docblocks by
`php bin/generate-hooks-reference.php` (gate: `bash bin/check-hooks-documented.sh`).
Run it after adding or changing a hook; it also refreshes the `hooks_fired`
inventory in `audit/manifest.json`.

<!-- BEGIN GENERATED HOOKS REFERENCE - DO NOT EDIT BY HAND. Run: php bin/generate-hooks-reference.php -->

### Actions (documented)

| Hook | Arguments | Fires when |
|---|---|---|
| `wbam_ad_cap_reached` | `int $ad_id`, `int $delivered` | Fired the moment an ad reaches its total impression cap. |
| `wbam_ad_clicked` | `int $ad_id`, `string $placement`, `array $context` | An ad was clicked, counted once per ad per page view. |
| `wbam_ad_duplicated` | `int $new_id`, `int $id` | Fires after an ad has been duplicated. |
| `wbam_ad_impression` | `int $ad_id`, `string $placement`, `array $context` | An ad was on screen: at least half of it for one second, once per page view (a video break when it starts playing). |
| `wbam_ad_metabox_options` | `\WP_Post $post` | Action for adding additional metabox options. |
| `wbam_ad_serving_changed` | `int $ad_id`, `string $reason` | Fires when an ad starts or stops serving: it went live, was paused or resumed, ended, used up its views, was rejected or taken down, or its advertiser was suspended. Hook it to purge a cache this plugin does not know (a CDN, a host cache). |
| `wbam_ad_status_prime` | `int[] $ad_ids` | Batch-load anything a `wbam_ad_status` callback reads per ad. |
| `wbam_before_link_delete` | `int $id`, `Link $link` | Fires before a partnership link is deleted, while the link and its click records still exist. |
| `wbam_before_link_redirect` | `Link $link`, `string $destination` | Fires immediately before a partnership link click redirects the visitor. |
| `wbam_before_partnership_delete` | `int $id`, `Partnership $partnership` | Fires before a partnership inquiry is deleted, while it still exists. |
| `wbam_demo_data_cleared` | `array $counts` | Fires after demo data has been cleared. |
| `wbam_email_captured` | `string $email`, `string $name`, `int $ad_id` | Action fired when an email is captured. Use this hook to integrate with email services like Mailchimp, ConvertKit, etc. |
| `wbam_email_form_after` | `int $ad_id`, `array $data` | Fires after the email capture form. |
| `wbam_email_form_after_email` | `int $ad_id`, `array $data` | Fires after the email field. |
| `wbam_email_form_after_fields` | `int $ad_id`, `array $data` | Fires after all fields, before the submit button. Use this to add custom fields like phone, company, etc. |
| `wbam_email_form_after_name` | `int $ad_id`, `array $data` | Fires after the name field. |
| `wbam_email_form_before` | `int $ad_id`, `array $data` | Fires before the email capture form. |
| `wbam_email_form_before_fields` | `int $ad_id`, `array $data` | Fires before the form fields. |
| `wbam_email_form_submission_after` | `string $email`, `string $name`, `int $ad_id` | Fires after successful email capture submission. |
| `wbam_email_form_submission_before` | `string $email`, `string $name`, `int $ad_id`, `array $form_data` | Fires before processing email capture submission. |
| `wbam_inactive_link_accessed` | `Link $link` | Fires when an inactive/expired partnership link is accessed, after the configured inactive-link action (home/custom/404) has run. |
| `wbam_init` | - | Fires once the plugin's components and hooks are fully wired. The safe point for add-ons (including Pro) to register their own placements, ad types and integrations. |
| `wbam_link_category_form_after` | `object\|null $category`, `bool $is_edit` | Fires after the link category form. |
| `wbam_link_category_form_before` | `object\|null $category`, `bool $is_edit` | Fires before the link category form. |
| `wbam_link_category_form_fields_after` | `object\|null $category`, `bool $is_edit` | Fires after all category form fields. Use this to add custom fields to the category form. |
| `wbam_link_category_form_fields_before` | `object\|null $category`, `bool $is_edit` | Fires at the beginning of the category form fields. |
| `wbam_link_category_save_after` | `int $category_id`, `array $data`, `bool $is_edit`, `string $message` | Fires after saving a link category. |
| `wbam_link_category_save_before` | `array $data`, `int $category_id`, `bool $is_edit` | Fires before saving a link category. |
| `wbam_link_click_tracked` | `int $link_id`, `array $_post` | Fires after a link click AJAX request has incremented the click count, so an extension (Pro's Link_Tracker) can record richer per-click data (referrer, geo, device) from the same request. |
| `wbam_link_clicked` | `int $id`, `Link $link` | Fires after a partnership link click is recorded, on every path that records one (the redirect, the click-tracking AJAX call and the REST track endpoint). |
| `wbam_link_created` | `int $link_id`, `array $data` | Fires after a new partnership link is inserted. |
| `wbam_link_deleted` | `int $id` | Fires after a partnership link and its click records are deleted. |
| `wbam_link_form_after` | `Link\|null $link`, `bool $is_edit` | Fires after the link form. |
| `wbam_link_form_after_fields` | `Link\|null $link`, `bool $is_edit` | Fires after the link form table, before submit button. |
| `wbam_link_form_before` | `Link\|null $link`, `bool $is_edit` | Fires before the link edit form. |
| `wbam_link_form_fields_after` | `Link\|null $link`, `bool $is_edit` | Fires after all link form fields. Use this to add custom fields to the link form. |
| `wbam_link_form_fields_before` | `Link\|null $link`, `bool $is_edit` | Fires at the beginning of the link form fields. |
| `wbam_link_not_found` | - | Fires when a partnership link slug doesn't resolve to any link, after the default 404 response has already been set. |
| `wbam_link_save_after` | `int $link_id`, `array $data`, `bool $is_edit`, `string $message` | Fires after saving a link. |
| `wbam_link_save_before` | `array $data`, `int $link_id`, `bool $is_edit` | Fires before saving a link. |
| `wbam_link_updated` | `int $id`, `array $data` | Fires after a partnership link is updated. |
| `wbam_links_module_init` | `Links_Module $module` | Fires after the Links module has wired its own hooks, so an extension (Pro's Links_Pro_Module) can add its own AJAX handlers and filters on top. |
| `wbam_partnership_accepted` | `Partnership $partnership` | Fires after a partnership inquiry is accepted. Notifies the requester by default (see Partnership_Emails::notify_requester_accepted()). |
| `wbam_partnership_created` | `Partnership $partnership` | Fires after a new partnership inquiry is inserted. |
| `wbam_partnership_deleted` | `int $id` | Fires after a partnership inquiry is deleted. |
| `wbam_partnership_email_sent` | `string $to`, `string $subject`, `string $message`, `bool\|null $sent` | Fires after a partnership email has been sent (or skipped/failed). |
| `wbam_partnership_form_after` | `array $atts` | Fires after the partnership form. |
| `wbam_partnership_form_after_anchor` | `array $atts` | Fires after the anchor text field. |
| `wbam_partnership_form_after_budget` | `array $atts` | Fires after the budget fields. |
| `wbam_partnership_form_after_fields` | `array $atts` | Fires after all standard fields, before the submit button. Use this hook to add custom fields to the form. |
| `wbam_partnership_form_after_message` | `array $atts` | Fires after the message field. |
| `wbam_partnership_form_after_name_email` | `array $atts` | Fires after the name/email fields row. |
| `wbam_partnership_form_after_type` | `array $atts` | Fires after the partnership type field. |
| `wbam_partnership_form_after_website` | `array $atts` | Fires after the website field. |
| `wbam_partnership_form_before` | `array $atts` | Fires before the partnership form renders. |
| `wbam_partnership_form_before_fields` | `array $atts` | Fires at the beginning of the form, before any fields. |
| `wbam_partnership_form_submission_after` | `Partnership $partnership`, `array $data` | Fires after successful form submission. |
| `wbam_partnership_form_submission_before` | `array $_POST` | Fires before processing the form submission. |
| `wbam_partnership_rejected` | `Partnership $partnership` | Fires after a partnership inquiry is rejected. Notifies the requester by default (see Partnership_Emails::notify_requester_rejected()). |
| `wbam_partnership_updated` | `Partnership $updated_partnership`, `Partnership $existing` | Fires after a partnership inquiry is updated. |
| `wbam_placement_candidates` | `int[] $ad_ids`, `string $placement_id` | Fires with a placement's candidate ads before each one is checked, so an extension can batch-load what its `wbam_should_display_ad` callback needs in one query instead of one per ad. |
| `wbam_placement_matrix_cell` | `string $id`, `\WBAM\Modules\Placements\Placement_Interface $placement` | Fires once per placement row in the matrix, after the built-in "Live ads" cell, when an active add-on has registered a callback here (see wbam_placement_matrix_head for the matching header cell). Echo one <td> matching the extra header column. |
| `wbam_placement_matrix_head` | - | Fires inside the placement matrix's <thead> row, after the built-in columns, when an active add-on has registered a wbam_placement_matrix_cell callback. Echo one <th> per extra column added in the row below. |
| `wbam_placement_matrix_intro` | - | Fires after the Placements intro copy, before the matrix table. PRO's rotation module hooks this to explain the "Ads shown" column it adds to the matrix (see Placement_Settings::render_table()'s `wbam_placement_matrix_head`/`wbam_placement_matrix_cell` hooks). |
| `wbam_placements_init` | `Placement_Engine $engine` | Fires once the placement engine has registered its built-in ad types and placements and is ready to serve ads. |
| `wbam_register_ad_types` | `Placement_Engine $engine` | Fires after the built-in ad types are registered. Call `$engine->register_ad_type( new My_Ad_Type() )` here to add a custom ad type; `My_Ad_Type` must implement `Ad_Type_Interface`. |
| `wbam_register_placements` | `Placement_Engine $engine` | Fires after the built-in placements are registered. Call `$engine->register_placement( new My_Placement() )` here to add a custom placement; `My_Placement` must implement `Placement_Interface`. Placements registered after `init` (id est after `wbam_placements_init` has fired) still register immediately - see `register_placement()`. |
| `wbam_rest_event_tracked` | `int $ad_id`, `string $event_type`, `string $placement` | Fires after a REST-tracked impression/click is handled. |
| `wbam_save_ad_meta` | `int $post_id` | Action fired after ad meta is saved. |
| `wbam_settings_ads_display_content` | - | Fires inside the Ads & Display section's one `<form>`, after FREE's own cards and before the single Save button (one form, one Save per section) - PRO hooks its Ad Rotation card here (when the rotation module is active). PRO's fields post through this same `options.php` submission because `wbam_pro_settings` is also registered under this page's `wbam_settings_group` (see Pro_Admin::register_settings()) - its own sanitizer runs unchanged, only the physical form is shared. |
| `wbam_settings_links_content` | - | Fires inside the Links section's one `<form>`, after the short-link settings and before the single Save button (one form, one Save per section). |
| `wbam_settings_location_content` | `bool $saving` | Fires inside the Location section's one `<form>`, after visitor geolocation and before the single Save button (one form, one Save per section). PRO's classified-maps card writes its own option (`wbam_pro_geolocation_settings`) directly - it cannot share this page's native `wbam_settings_group` Settings API processing the way `wbam_pro_settings` does elsewhere, so it is instead gated on the `$saving` flag this same submission already verified. |
| `wbam_settings_privacy_content` | - | Fires inside the Privacy & Data section's one `<form>`, after FREE's own cards and before the single Save button (one form, one Save per section). PRO's analytics/GDPR card posts through this same `options.php` submission because `wbam_pro_settings` is also registered under this page's `wbam_settings_group`. |
| `wbam_settings_tools_content` | - | Fires inside the Tools section. Print a heading (`<h2 class="wbam-settings-heading">`) and one `.wbam-card`. |
| `wbam_setup_wizard_complete` | - | Fires when setup wizard is completed. |
| `wbam_setup_wizard_ready_after` | - | Fires after the ready step content. |
| `wbam_setup_wizard_ready_after_steps` | - | Fires after the next steps links, before the dashboard button. |
| `wbam_setup_wizard_ready_before` | - | Fires before the ready step content. |
| `wbam_setup_wizard_sample_ad_created` | `int $post_id`, `string $ad_key`, `array $ad` | Fires after a sample ad is created. |
| `wbam_setup_wizard_sample_after` | - | Fires after the sample ads step content. |
| `wbam_setup_wizard_sample_before` | - | Fires before the sample ads step content. |
| `wbam_setup_wizard_sample_form_after` | - | Fires after the sample ads form fields. |
| `wbam_setup_wizard_sample_form_before` | - | Fires before the sample ads form fields. |
| `wbam_setup_wizard_sample_save_after` | `array $sample_ads` | Fires after creating sample ads. |
| `wbam_setup_wizard_sample_save_before` | `array $sample_ads` | Fires before creating sample ads. |

### Filters (documented)

| Hook | Arguments | Filters |
|---|---|---|
| `wbam_ad_can_enable` | `bool $can`, `int $ad_id` | Filter whether an ad may be switched on and served. |
| `wbam_ad_container_class` | `string $container_class` | Filter the extra CSS class added to every rendered ad's container wrapper. Plug and play (owner decision): no Settings UI field any more. A site's already-stored `container_class` is this filter's default, so nothing changes silently; a developer who wants a class without a field to click uses this filter instead. |
| `wbam_ad_data_before_save` | `array $data`, `int $post_id`, `array $raw_data` | Filter ad data before saving. |
| `wbam_ad_delivery_tier` | `int $tier`, `int $ad_id`, `string $placement_id` | Filter an ad's delivery tier. Higher tiers win the slot first. |
| `wbam_ad_display_rules` | `array $rules`, `int $ad_id` | Filter display rules for an ad. |
| `wbam_ad_event_total` | `int $count`, `int $post_id`, `string $event_type` | Filters the lifetime event total shown in the ads list table. |
| `wbam_ad_event_totals` | `array<int, array<string, int>> $totals` | Filters the lifetime event totals for a page of ads. |
| `wbam_ad_formats` | `array $formats` | Filter the canonical ad format taxonomy. Downstream consumers may append site-specific formats here, but should not remove or rename the built-in entries - ads and packages reference them by slug. |
| `wbam_ad_link_rel` | `string $rel`, `int $ad_id`, `string $url` | Filter the rel attribute of an ad's click-through link. Return 'noopener' to stop marking a link as sponsored. |
| `wbam_ad_not_delivering_reason` | `string $reason`, `int $ad_id` | Filter the editor notice for a WB Ad block whose ad renders nothing right now. |
| `wbam_ad_output` | `string $output`, `int $ad_id`, `string $placement` | Filter the ad output HTML. |
| `wbam_ad_status` | `array{state: string, label: string, reason: string} $status`, `int $ad_id` | Filter an ad's state and reason. Pro adds campaign reasons. |
| `wbam_ad_tag_taxonomy_args` | `array $args` | Filter the ad tag taxonomy arguments. Lets a site relabel the taxonomy, widen its capabilities, or turn on hierarchy without forking the plugin. |
| `wbam_ad_types_without_placements` | `string[] $types` | Filter which ad type IDs are never served through a placement (e.g. a video ad played in-stream by the host plugin instead of painted into a header/sidebar slot). |
| `wbam_ad_types_without_sizing` | `string[] $types` | Filter which ad type IDs skip the fixed width/height sizing metabox. |
| `wbam_admin_menu_hubs` | `array<string,string> $hubs` | Filter the hubs the WB Ad Manager menu collapses into. A section left out stays a list of plain items. |
| `wbam_admin_menu_section_map` | `array<string,string> $groups`, `string $parent_slug` | Filter the slug -> section-key map for a menu. $parent_slug says which menu. |
| `wbam_admin_menu_sections` | `array<string,string> $group_order`, `string $parent_slug` | Filter the ordered section-key -> label list for a menu. Controls both section order and labels (an empty label renders no header row). |
| `wbam_admin_status_variant` | `string $variant`, `string $status` | Filter the badge variant chosen for a status. |
| `wbam_ads_eligible_for_placement` | `int[] $filtered`, `string $placement_id` | Filter the ads eligible for a placement, before a winner is picked. Eligibility rules that depend on the placement belong here, not on `wbam_ads_for_placement`: dropping the winner after the draw blanks the slot instead of letting the next eligible ad fill it. |
| `wbam_ads_for_placement` | `array $filtered`, `string $placement_id`, `array $ad_ids` | Filter the ads returned for a placement. |
| `wbam_advertiser_placements` | `string[] $ids` | Filter the placements sellable to advertisers. |
| `wbam_allow_keyless_track` | `bool $allow`, `\WP_REST_Request $request` | Whether the REST track routes accept a call without the ad's view key, for a headless client built before 3.2.0. Keyless calls can be sent for any ad by anyone, so leave this off unless such a client exists. Removed in a later release. |
| `wbam_amp_state` | `string $state` | Filter the AMP state of the request, for an AMP plugin this one does not detect. 'amp' adds amp-analytics counting to each ad; 'unknown' serves house ads only. |
| `wbam_analytics_allowed` | `bool $allowed`, `int $ad_id`, `string $type` | Whether this event gets an analytics row. Pro holds the analytics toggle, the logged-in setting and tracking consent here. Billing does not depend on it. |
| `wbam_analytics_raw_retention_days` | `int $days` | Filters how many days raw analytics events are kept. Older events are summed into wbam_analytics_daily and deleted, so lifetime totals are unchanged. |
| `wbam_analytics_row` | `array $row`, `int $ad_id`, `string $type`, `string $placement` | Filter the analytics row before it is written. Pro adds its columns (campaign, hashed IP, browser, page URL) here. Remove `country` to keep the row without one (it is then not looked up). |
| `wbam_asset_suffix` | `string $suffix`, `string $relative_path` | Filter the minification suffix an asset URL resolves to. Exists so the test suite can drive the SCRIPT_DEBUG-on (source file) path without defining the SCRIPT_DEBUG constant globally, which would leak into every other test in the run. |
| `wbam_billable_event_cap` | `int $cap`, `string $type`, `int $ad_id` | Filter how many impressions or clicks of one ad one visitor (IP address) may be billed in an hour. |
| `wbam_bot_patterns` | `string[] $bot_patterns` | Filter the user-agent fragments treated as bots. |
| `wbam_classifieds_label` | `string $label`, `string $form` | Filters the site's name for a classified item on Free screens. |
| `wbam_cloudflare_ip_ranges` | `string[] $ranges` | Filter the Cloudflare edge ranges trusted for CF-Connecting-IP. |
| `wbam_code_ad_content` | `string $code`, `int $ad_id`, `array $options` | Filter code ad content before rendering. Allows developers to apply custom sanitization or processing to code ads for additional security measures. |
| `wbam_code_ad_sandbox_attrs` | `string $sandbox_attrs`, `int $ad_id` | Filter the sandbox attributes for code ad iframes. allow-same-origin is dropped whenever allow-scripts is present. |
| `wbam_code_ad_use_sandbox` | `bool $use_sandbox`, `int $ad_id`, `string $code` | Filter whether to use iframe sandbox for this code ad. When enabled, the ad code will be rendered in a sandboxed iframe for additional security isolation. |
| `wbam_core_screen_header_callbacks` | `callable[] $callbacks` | Filter the callbacks that print the shared header on plain WordPress screens from all_admin_notices (priority 0). Each one is hooked back if a notice-hiding plugin removed it. |
| `wbam_count_ad_event` | `bool $counts`, `int $ad_id`, `string $type`, `string $placement` | Whether this visitor's view or click counts at all. An event that is not counted is written nowhere (analytics, billing, Share of Voice, A/B), so the records cannot disagree. |
| `wbam_count_visitor_views` | `bool $counts`, `int $ad_id` | Filters whether visitor views of an ad are counted. Return true when a cap outside the ad's own daily limit reads get_ad_views() for this ad. |
| `wbam_currency_code` | `string $currency` | Filter the site's currency code. |
| `wbam_currency_symbol` | `string $symbol`, `string $currency` | Filter the currency symbol. |
| `wbam_describe` | `array<string, mixed> $about` | Filter what describe answers. Pro adds its version, licence and what it does. |
| `wbam_detected_device` | `string $device`, `string $user_agent` | Filter the detected device type. |
| `wbam_email_capture_cookie_days` | `int $days`, `int $ad_id` | Filter how many days a dismissed email sign-up ad stays hidden. Plug and play (owner decision): no Settings UI field any more. This ad's already-stored `cookie_days` is this filter's default, so nothing changes silently. |
| `wbam_email_capture_success_message` | `string $success_message`, `string $email`, `int $ad_id` | Filter the success message for email capture. |
| `wbam_email_form_button_text` | `string $button_text`, `int $ad_id`, `array $data` | Filter the button text. |
| `wbam_email_form_classes` | `array $classes`, `int $ad_id`, `array $options` | Filter the wrapper CSS classes. |
| `wbam_email_form_data` | `array $data`, `int $ad_id` | Filter the form configuration data. |
| `wbam_email_form_placeholders` | `array $placeholders`, `int $ad_id` | Filter the field placeholders. |
| `wbam_email_form_privacy_text` | `string $privacy_text`, `int $ad_id`, `array $data` | Filter the privacy text. |
| `wbam_email_form_show_cookie_check` | `bool $check_cookie`, `int $ad_id` | Filter whether to check the dismiss cookie. Return false to always show the form regardless of cookie. |
| `wbam_email_form_success_message` | `string $success_msg`, `int $ad_id`, `array $data` | Filter the success message. |
| `wbam_email_form_validation` | `true\|WP_Error $valid`, `string $email`, `string $name`, `int $ad_id`, `array $form_data` | Custom validation filter for email capture. Return a WP_Error to fail validation with a custom message. |
| `wbam_enable_setup_wizard` | `bool $enabled` | Filter whether the first-run setup wizard is available at all. |
| `wbam_enabled_placements` | `string[] $ids` | Filter the placements usable on this site. |
| `wbam_enforce_format_matching` | `bool $enforce`, `int\|string $context` | Filter whether ad format matching is enforced. Owner decision 13: matching is all-or-nothing per placement, but only once a site has opted in (or is a fresh 3.2.0+ install). |
| `wbam_enforce_page_cap` | `bool $enforce_cap`, `int $ad_id`, `array $options` | Filter whether the once-per-request page cap is enforced for an ad. Lets a site owner opt out per placement (e.g. a sticky bar that must always show, even if the same ad already rendered elsewhere). |
| `wbam_format_fit_tolerance` | `int $tolerance` | Filter the pixel tolerance when matching dimensions to the taxonomy. 0 = exact match required (default). |
| `wbam_geo_db_dir` | `string $dir` | Folder for the uploaded MaxMind database. Return a path outside the web root to choose it yourself. |
| `wbam_get_placements` | `array<string,array{name?:string,description?:string,group?:string,accepted_formats?:string[]}> $registry` | Filter the placement registry: slug => { name, description, group, accepted_formats }. This is the single source of truth for "which placements exist and what do they accept" across admin, REST, WP-CLI and the frontend. Free seeds it from its own Placement_Engine at priority 5; Placement_Format_Map attaches accepted_formats at priority 20; Pro and third-party placements add their own entries at the default priority 10. |
| `wbam_has_consent` | `bool\|null $has_consent`, `string $consent_type` | Filter the consent check result before the plugin's own logic runs, e.g. to bridge a third-party consent-management plugin. |
| `wbam_is_admin_screen` | `bool $is_ours`, `string $hook` | Filter whether the shared admin token palette should load here. Lets an extension opt a custom screen into the WB Ad Manager admin styling foundation. |
| `wbam_is_known_placement` | `bool $known`, `string $placement`, `string $type`, `int $ad_id` | Whether the counting endpoint and the REST track routes accept an event for a placement the Placement Engine does not register. The slot key, the billable cap and the rate limits still apply. Pro answers true for clicks on video ads in MediaShield's in-video breaks (`mediashield_video`), whose impressions are claimed through wbam_claim_video_impression instead. |
| `wbam_is_module_enabled` | `bool $enabled`, `string $slug` | Filter whether a single module is enabled. PRO reads this so a module switched off in FREE also removes the submenus PRO contributes to it. |
| `wbam_legacy_settings_tab_map` | `array<string,string> $map` | Filter the old Pro Settings tab slug -> new section slug map. Most tabs keep their slug as the section slug; PRO adds the few that were renamed or merged (analytics -> privacy; modules/pages/rotation -> advertising). |
| `wbam_link_category_save_data` | `array $data`, `int $category_id`, `array $raw_post` | Filter category data before saving. |
| `wbam_link_click_trends` | `array $trends`, `int $days`, `string $start_date` | Filter the click-trends payload before it is returned. |
| `wbam_link_redirect_type` | `int $redirect_type`, `Link $link` | Filter the HTTP redirect status used for a partnership link. |
| `wbam_link_redirect_url` | `string $url`, `Link $link` | Filter the destination URL a partnership link redirects visitors to. |
| `wbam_link_save_data` | `array $data`, `int $link_id`, `array $raw_post` | Filter link data before saving. |
| `wbam_link_shortcode_attributes` | `array $link_attrs`, `Link $link`, `array $atts` | Filter link HTML attributes before rendering. |
| `wbam_link_shortcode_defaults` | `array $defaults` | Filter default attributes for the wbam_link shortcode. |
| `wbam_link_shortcode_output` | `string $output`, `Link $link`, `array $atts`, `string $text` | Filter the final link shortcode output. |
| `wbam_link_url_shortcode_output` | `string $url`, `Link $link`, `array $atts` | Filter the link URL shortcode output. |
| `wbam_links_shortcode_defaults` | `array $defaults` | Filter default attributes for the wbam_links shortcode. |
| `wbam_links_shortcode_output` | `string $output`, `array $links`, `array $atts` | Filter the links list shortcode output. |
| `wbam_links_shortcode_query_args` | `array $args`, `array $atts` | Filter query arguments for the wbam_links shortcode. |
| `wbam_load_link_tracking_js` | `bool $load` | Filter whether the frontend click-tracking script is enqueued. |
| `wbam_module_defaults` | `array<string,bool> $defaults` | Filter the optional module list and their default states. |
| `wbam_notice_suppressor_namespaces` | `string[] $namespaces` | Filter the namespaces whose admin notices are kept on WB Ads screens. Companion plugins add their own so their notices are not stripped as third-party. |
| `wbam_partnership_accepted_notification_message` | `string $message`, `Partnership $partnership` | Filter the plain-text body of the requester's "accepted" notification email. |
| `wbam_partnership_admin_notification_message` | `string $message`, `Partnership $partnership` | Filter the plain-text body of the admin new-inquiry notification email. |
| `wbam_partnership_email_headers` | `string[] $headers` | Filter the wp_mail() headers used for a partnership email. This class's own get_email_headers() adds the plain-text Content-Type and From header at default priority. |
| `wbam_partnership_email_parts` | `array $parts`, `string $kind`, `Partnership $partnership` | Filter the parts of a partnership email before it is written out. |
| `wbam_partnership_form_attributes` | `array $atts` | Filter the shortcode attributes. |
| `wbam_partnership_form_button_class` | `array $button_classes`, `array $atts` | Filter the submit button CSS classes. |
| `wbam_partnership_form_data` | `array $data`, `array $_POST` | Filter the submission data before validation. Use this to add custom fields to the data array. |
| `wbam_partnership_form_duplicate_hours` | `int $hours` | Filter how many hours a duplicate partnership submission (same email + website URL) is blocked for. Return 0 to disable the check. |
| `wbam_partnership_form_error_messages` | `array $strings` | Filter the error messages for the form. |
| `wbam_partnership_form_scripts` | `array $script_data` | Filter the localized script data. |
| `wbam_partnership_form_styles` | `string $styles` | Filter the partnership form CSS. Return an empty string to drop the form's styles completely. |
| `wbam_partnership_form_success_message` | `string $success_message`, `Partnership $partnership`, `array $data` | Filter the success message. |
| `wbam_partnership_form_types` | `array $partnership_types` | Filter the available partnership types. |
| `wbam_partnership_form_validation` | `true\|WP_Error $valid`, `array $data`, `array $_POST` | Custom validation filter. Return a WP_Error object to fail validation with custom message. |
| `wbam_partnership_form_wrapper_class` | `array $wrapper_classes`, `array $atts` | Filter the wrapper CSS classes. |
| `wbam_partnership_pre_send_email` | `bool\|null $sent`, `string $to`, `string $subject`, `string $message`, `array $parts` | Short-circuit sending a partnership email, e.g. to route it through another mailer or email layout. |
| `wbam_partnership_rejected_notification_message` | `string $message`, `Partnership $partnership` | Filter the plain-text body of the requester's "rejected" notification email. |
| `wbam_pending_ad_row_actions` | `array<string,string> $actions`, `\WP_Post $post` | Row actions for an ad waiting for review on All Ads. Pro adds "Review in Submissions" for advertiser-submitted ads. |
| `wbam_placement_ad_count` | `int $count`, `string $placement_id` | Filter how many ads a rotating placement shows per page load. Pro's "Max ads at once" column on the Placements matrix sets it. |
| `wbam_placement_format_map` | `array<string, string[]> $map` | Filter the placement -> accepted-formats map. Third-party placement authors should hook this filter to register their slug. Unregistered placements are treated as permissive (empty accepted_formats = accept anything). |
| `wbam_placement_is_placed` | `bool $placed`, `string $placement_id` | Filter whether a placement is placed on the site. Lets a theme or builder that renders the slot its own way (e.g. a page builder module calling render_widget_ad()) say so. |
| `wbam_placement_render_mode` | `string $render_mode`, `string $placement_id` | Filter the render mode for a placement. Slot policy: a rotating placement shows `wbam_placement_ad_count` ads per load (one by default), never every creative that targets it. Placements that legitimately render every eligible ad can opt out per-placement by returning 'stack' for their slug. |
| `wbam_placement_shapes` | `array<string, string[]> $shapes` | Filter the shape -> format-slugs map. |
| `wbam_placement_uses` | `array<string, string[]> $uses`, `string[] $placement_ids` | Filter what keeps each placement sold. Add one line per use (e.g. Pro adds each active package that sells the placement). A placement with any use cannot be removed. |
| `wbam_popup_repeat_days` | `int $days`, `int $ad_id` | Days before a visitor sees this popup again; 0 shows it on every page until they close it. Ads saved while this was a field start from their stored value. |
| `wbam_popup_skip_mobile_first_view` | `bool $skip`, `int $ad_id` | Whether to hold this popup back on a phone visitor's first page view. Ads saved while this was a field start from their stored value. |
| `wbam_preload_frontend_assets` | `bool $preload` | Whether this request should preload the frontend ad CSS/JS in the head even though none of the built-in signals matched - e.g. a theme template that calls `do_shortcode('[wbam_ad id="1"]')` outside post_content, where has_shortcode() cannot see it. |
| `wbam_priority_hint` | `array{others:int,template?:string,fixed?:string} $hint`, `int $post_id` | Filter the editor's priority hint. Pro explains that a paid ad's share comes from its campaign's rotation, not Priority. |
| `wbam_purge_page_cache` | `bool $purge` | Filter whether a serving change purges the site's page cache. Return false on a busy site that prefers its cache's own expiry. |
| `wbam_rotation_pick` | `int\|null $pick`, `int[] $pool`, `string $placement_id`, `int $tier` | Choose the winner from a pool of same-tier ads. Return an ID from the pool, or null for the default priority-weighted draw. |
| `wbam_run_setup` | `array{changes: string[], kept: string[]}\|\WP_Error $done`, `array<string, mixed> $input`, `bool $dry_run` | Do an add-on's part of setup. |
| `wbam_sample_ad_link` | `string $url` | Where a sample ad links. Empty (the default) means no link; Pro returns its Advertise page when one is published. |
| `wbam_sample_content_card_owned` | `bool $owned` | Whether an add-on renders the Sample content card instead. |
| `wbam_send_partnership_accepted_notification` | `bool $send`, `Partnership $partnership` | Filter whether the requester's "accepted" notification email sends. |
| `wbam_send_partnership_admin_notification` | `bool $send`, `Partnership $partnership` | Filter whether the admin new-inquiry notification email sends. |
| `wbam_send_partnership_rejected_notification` | `bool $send`, `Partnership $partnership` | Filter whether the requester's "rejected" notification email sends. |
| `wbam_settings_rows` | `array<string, array<string, mixed>> $rows` | Filter the settings the abilities can read and change. A row holds label, description, section (slug on the Settings screen), type (boolean, integer, number, string or array), value, default and group; and when needed choices (value => label), min, max, format and secret. |
| `wbam_settings_section_aliases` | `array<string,string> $aliases` | Filter the old section slug -> current section slug map. Old section slugs (pre-3.2.0 layout, or PRO's retired horizontal tabs) that now render somewhere else - merged into another section's body (License) or simply renamed (Ad Display, Geolocation, Advertising). Map those here so both the nav highlight and the body agree on which section is "current". |
| `wbam_settings_section_labels` | `array<string, string> $labels` | Filter the section names. Pro names its own here, because its admin screens, which add them to the menu, do not load for a REST request. |
| `wbam_settings_sections` | `array<string,array{label:string,render:callable}> $sections` | Filter the sidebar sections on the one Settings screen. |
| `wbam_setup_choices` | `array<string, array<string, mixed>> $choices` | Filter the choices run-setup takes. Pro adds the ones its wizard asks. |
| `wbam_setup_steps` | `array<int, array<string, mixed>> $steps` | Filter the setup steps. Pro adds site mode, payments and accounts. |
| `wbam_setup_wizard_next_steps` | `array $next_steps` | Filter the next steps shown on the ready screen. |
| `wbam_setup_wizard_sample_ads` | `array $sample_ads`, `array $ads_to_create` | Filter the sample ads definitions. Allows developers to modify, add, or remove sample ad configurations. |
| `wbam_setup_wizard_sample_options` | `array $options` | Filter available sample ad options in setup wizard. |
| `wbam_setup_wizard_steps` | `array $steps` | Filter the setup wizard steps. Allows developers to add, remove, or modify wizard steps. |
| `wbam_should_display_ad` | `bool $should_display`, `int $ad_id` | Filter the final should-display decision for an ad, after the built-in schedule, targeting and frequency checks have all passed. |
| `wbam_show_ad_label` | `bool $show`, `int $ad_id`, `string $ad_type` | Whether this ad carries the disclosure label. The site's own signup form is not an advertisement, so Email Capture ads go without it unless this filter says otherwise. |
| `wbam_site_overview` | `array<string, int> $counts` | Filter the totals in get-site-overview. Pro adds its own. |
| `wbam_skip_content_injection` | `bool $skip`, `string $content` | Filter whether to skip in-content ad injection (before/after content and after-paragraph) on the current page. Application pages - an account dashboard, a posting form, a message thread - render their UI through the_content, and ads injected there land inside forms. |
| `wbam_uninstall_data_items` | `string[] $items` | Filter the list of data 'Delete Data on Uninstall' removes. |
| `wbam_visitor_ip` | `string $ip`, `string $remote_addr` | Filter the visitor IP, for a proxy this plugin does not trust on its own (a load balancer with a public address, a CDN other than Cloudflare). Return a valid IP; anything else falls back to the address worked out above. |

### Not yet documented

These hooks exist in the code but have no docblock summary yet. Run `bash bin/check-hooks-documented.sh` to see the full gate report; add a docblock at the call site and re-run the generator to move an entry into the tables above.

**Actions:**

_None._

**Filters:**

_None._

### Deprecated

A hook below still fires (existing listeners keep working, with a core `_doing_it_wrong()`-style notice) but should be moved to its replacement - the old name is removed after a full minor-version cycle.

_None currently deprecated._

<!-- END GENERATED HOOKS REFERENCE -->

## Next steps

- [REST API](000-rest-api.md)
- [Helper Functions](020-helper-functions.md)
- [Add-on UI Kit](040-addon-ui-kit.md)
