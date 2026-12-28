# Abilities API

On WordPress 6.9 and later (where the Abilities API is available), WB Ad Manager registers ability categories and abilities so AI agents and other tools can work with ads programmatically. This is optional - if the Abilities API is not present, nothing is registered and the plugin runs normally.

## Categories

| Category | Label |
|----------|-------|
| `wbam-ads` | Ad Management |
| `wbam-analytics` | Ad Analytics |
| `wbam-links` | Link Management |
| `wbam-site` | Settings and setup |

## Abilities

The abilities cover the same operations as the REST API, each with an input and output schema.

| Group | Abilities |
|-------|-----------|
| Ads | `wbam/list-ads`, `wbam/get-ad`, `wbam/create-ad`, `wbam/update-ad`, `wbam/delete-ad` |
| Serving | `wbam/serve-ad`, `wbam/list-placements`, `wbam/list-ad-types` |
| Analytics | `wbam/get-analytics-overview`, `wbam/get-ad-stats` |
| Links | `wbam/list-links`, `wbam/create-link`, `wbam/update-link`, `wbam/delete-link`, `wbam/get-link-stats` |
| Settings and setup | `wbam/describe`, `wbam/get-settings`, `wbam/update-settings`, `wbam/get-setup-state`, `wbam/run-setup`, `wbam/get-site-overview` |

### Settings and setup

- `wbam/get-settings` lists every setting on the Settings screen with its value, its choices and a link to the screen. Keys are shown as set or not set, never in full. `search` and `section` narrow the list.
- `wbam/update-settings` takes `settings` as `{ "id": value }`. If one value is wrong, nothing is saved. `dry_run: true` shows what would change. The answer lists each change with its old value, so it can be put back. A saved key is only shown as `********`; sending that back leaves the key as it is. Settings of a module are there only while the module is on, so switch it on first, then change them.
- `wbam/run-setup` finishes the setup steps and never replaces a choice you already made. It takes `dry_run` too.
- WB Ad Manager Pro adds its own settings, modules and setup steps to these same abilities.

## Who can run them, and how

Abilities are the site owner's surface. Every one needs the `manage_options` capability, the same as the plugin's admin screens. Members and visitors use the site and the [REST API](000-rest-api.md).

| Kind | Annotations | Method on `/wp-json/wp-abilities/v1/abilities/{name}/run` |
|------|-------------|----------|
| Read | `readonly`, `idempotent` | `GET`, input in the query string as `input[key]=value` |
| Create | none | `POST`, input in a JSON body as `{"input": {...}}` |
| Update | `destructive` (it replaces the saved values) | `POST` |
| Switch, and `wbam/run-setup` | `idempotent` | `POST` |
| Delete | `destructive`, `idempotent` | `DELETE`, input in the query string |

- An ability that moves money, deletes something or sends an email needs `confirm: true`. Without it nothing happens and the call returns a 400 error. In this plugin that is `wbam/delete-ad` and `wbam/delete-link`.
- `per_page` and `limit` accept 1 to 50.

## When it loads

Registration happens on the Abilities API's own `wp_abilities_api_categories_init` and `wp_abilities_api_init` hooks, and only when `wp_register_ability_category()` exists. There is nothing to configure.

## Next steps

- [REST API](000-rest-api.md)
- [Hooks and Filters](010-hooks-and-filters.md)
