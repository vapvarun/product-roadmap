# AI Actions (Abilities)

An AI assistant, or any program, can set up and run your roadmap through the WordPress Abilities API. You need WordPress 6.9 or newer. On older versions the plugin works as before, without these actions.

Only administrators can use them. Visitors, members, authors and editors are refused.

## The actions

Every name starts with `product-roadmap/`, all in the category `product-roadmap`. Start with `describe`.

| Action | Method | What it does |
|---|---|---|
| `describe` | GET | What the product is for, its version, whether Pro is active, and what can be seeded and configured. |
| `get-settings` | GET | The settings with their value, default and choices. Search in plain words, or ask for one section. |
| `update-settings` | POST | Change settings by ID. When one value is wrong, nothing is changed. The answer has the old values, so a change can be put back. |
| `get-setup-state` | GET | Whether the roadmap is ready to use, step by step, with what is missing and where to fix it. |
| `run-setup` | POST | Do what the setup wizard does: name the product, and create the missing statuses, product and page. What the owner already set is kept. |
| `get-demo-state` | GET | Whether demo content is on the site, and how much. |
| `seed-demo` | POST | Add realistic roadmap items with votes and comments, and changelog entries. Sends no email. A second run adds nothing. |
| `remove-demo` | DELETE | Delete the demo items and changelog entries for good, with every vote and comment on them. The owner's own content stays. A demo from before 1.8.3 has no mark and is deleted by hand. |
| `get-site-overview` | GET | How many published items, items waiting for review, votes, comments and changelog entries there are. |
| `list-items` | GET | Published items of one product. Filter by status, category or words, and sort by votes, comments, priority or date. |
| `get-item` | GET | One item with all its details, published or not. |
| `create-item` | POST | Publish a new item. Without a status it gets the one from the Default Status setting. |
| `update-item` | POST | Change the fields you send and keep the rest. A new status emails the people who follow the item, when notifications are on. The answer has the old item too. |
| `delete-item` | POST | Move an item to the Trash. Its votes and comments stay with it until the Trash is emptied. |
| `list-pending-items` | GET | Suggestions from members that are not published yet, newest first. |
| `publish-item` | POST | Approve a suggestion, so visitors see it on the roadmap. |
| `list-statuses` | GET | The statuses, which are the columns of the board, in workflow order. |
| `create-status` | POST | Add a status. The board shows it as a new column after the active ones. |
| `list-categories` | GET | The categories items can have. |
| `create-category` | POST | Add a category for items. |
| `list-changelogs` | GET | Published releases, newest first. |
| `get-changelog` | GET | One release with its list of changes. |
| `create-changelog` | POST | Publish a release. Without a release date it gets today. |
| `update-changelog` | POST | Change the fields you send and keep the rest; items replaces the whole list. The answer has the old entry too. |
| `delete-changelog` | POST | Move a release to the Trash. |

Product Roadmap Pro adds its own actions to the same category: see its AI Actions page.

## Safety

- Every action that changes something takes `dry_run`. With `true` it answers with what would happen and changes nothing.
- Actions that delete need `confirm: true`.
- A wrong value is refused with status 400, and nothing is saved.
- `update-settings` and the update actions answer with the old values, so you can put them back.
- Deleted items and changelog entries go to the Trash. `remove-demo` deletes for good, demo content only.

## Call one over REST

Sign in with an [application password](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/), and use the method from the table.

```
curl -u "admin:APPLICATION PASSWORD" -X POST -H "Content-Type: application/json" \
  -d '{"input":{"title":"Dark mode","content":"For evening work.","dry_run":true}}' \
  https://yoursite.com/wp-json/wp-abilities/v1/abilities/product-roadmap/create-item/run
```

For `GET` and `DELETE`, put the input in the address: `...?input[confirm]=true`.

## Demo content from the command line

```
wp product-roadmap demo state
wp product-roadmap demo seed
wp product-roadmap demo remove
```

## Hooks

| Filter | Use it to | Arguments |
|---|---|---|
| `roadmap_abilities` | Add an action, or take one away | `$rows` by name |
| `roadmap_ability_public` | Hide an action from AI clients and REST | `$public, $name` |
| `roadmap_settings_registry` | Add your setting to `get-settings` and `update-settings` | `$fields` by ID |
| `roadmap_describe` | Add to the answer of `describe` | `$about` |
| `roadmap_site_overview` | Add a count to `get-site-overview` | `$counts` |
| `wbcom_demo_content` | Reword the demo texts before they are saved | `$text, 'product-roadmap', $profile` |

```php
// Do not let AI clients delete items.
add_filter( 'roadmap_ability_public', function ( $public, $name ) {
    return $public && 'product-roadmap/delete-item' !== $name;
}, 10, 2 );
```

## Next steps

- [REST API Reference](03-rest-api-reference.md)
- [Hooks Reference](02-hooks-reference.md)
