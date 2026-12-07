# Abilities API

On WordPress 6.9 and later (where the Abilities API is available), WB Ad Manager registers ability categories and abilities so AI agents and other tools can work with ads programmatically. This is optional - if the Abilities API is not present, nothing is registered and the plugin runs normally.

## Categories

| Category | Label |
|----------|-------|
| `wbam-ads` | Ad Management |
| `wbam-analytics` | Ad Analytics |
| `wbam-links` | Link Management |

## Abilities

Sixteen abilities cover the same operations as the REST API, each with an input/output schema and a permission check.

| Group | Abilities | Who can run them |
|-------|-----------|------------------|
| Ads | `wbam/list-ads`, `wbam/get-ad`, `wbam/create-ad`, `wbam/update-ad`, `wbam/delete-ad` | `manage_options` |
| Serving | `wbam/serve-ad`, `wbam/list-placements`, `wbam/list-ad-types` | Anyone (public, read-only) |
| Analytics | `wbam/get-analytics-overview`, `wbam/get-ad-stats` | `manage_options` |
| Links | `wbam/list-links`, `wbam/create-link`, `wbam/update-link`, `wbam/delete-link`, `wbam/get-link-stats` | `manage_options` |

## When it loads

Registration happens on the Abilities API's own `wp_abilities_api_categories_init` and `wp_abilities_api_init` hooks, and only when `wp_register_ability_category()` exists. There is nothing to configure.

## Next steps

- [REST API](000-rest-api.md)
- [Hooks and Filters](010-hooks-and-filters.md)
