# General Settings

Go to **Roadmap > Settings** to configure the plugin. The General tab covers your product identity, display defaults, and who can vote, comment, and suggest.

![Settings Page](../images/product-roadmap-settings-admin.webp)

## Product configuration

| Field | Description |
|---|---|
| Product Name | The name of your product or project. Appears in menu titles and page headings. |
| Item Label (Singular) | What to call one roadmap item (for example, "Feature", "Task", "Story"). |
| Item Label (Plural) | What to call multiple roadmap items (for example, "Features", "Tasks", "Stories"). |

## Display settings

| Field | Description |
|---|---|
| Default Status | The status assigned to new roadmap items when none is set explicitly. |
| Items Per Page | How many items load per page on the frontend board. |

## Permissions and access

| Field | Options | Notes |
|---|---|---|
| Who Can Vote | Anyone (including guests) / Logged in users only | Guest votes are tracked by IP address. |
| Who Can Suggest Ideas | Logged in users only | Guest suggestions require the Pro addon; on Free, only logged-in members can submit suggestions. With Pro, choose **Anyone (including guests)** here or turn on **Allow guest suggestions** under **Advanced**: it is one choice shown in both places. |

## Features

| Toggle | Description |
|---|---|
| Enable Voting | Turns voting on or off site-wide. |
| Enable Comments | Turns comments on or off site-wide. |
| User Suggestions | Lets logged-in users submit their own feature ideas. |

When **User Suggestions** is on, two more options appear:

- **Auto-approve user suggestions** - publishes suggestions immediately without manual review. Leave this off unless you're confident about spam; every published suggestion is public right away.
- **Default Status for Suggestions** - the status applied to a user-submitted suggestion. This only takes effect when auto-approve is enabled; suggestions awaiting review keep their draft state until you publish them.

## Voting, comments, and suggestions in practice

For the full workflow (how a vote is cast, how a suggestion gets reviewed, guest behavior, and spam defenses), see [Voting, Comments, and Suggestions](../admin-guide/03-voting-comments-and-suggestions.md).

## Demo Content

The last card adds sample roadmap items and changelog entries, so you can see a full board. When demo content is on the site, the button removes it: every demo item and changelog entry is deleted for good with its votes and comments, also the ones you edited. Your own content stays. Demo items added by version 1.8.2 or older are not marked, so you delete those yourself under **Roadmap > All Items**.

## Next steps

- [Notifications](02-notifications.md)
- [Statuses and Categories](03-statuses-and-categories.md)
