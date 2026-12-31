# Pollora Content Abilities

WordPress content management for AI agents: posts and any post type, taxonomies, media, navigation menus, users and site options, declared for the [Abilities API](https://developer.wordpress.org/apis/abilities-api/) and served over MCP by the MCP Adapter. It works on a classic WordPress, on Bedrock and on Pollora.

These are the abilities of [MCP Connector](https://github.com/Pollora/McpConnector), without the plugin around them.

## Installation

```bash
composer require pollora/content-abilities
```

## Publishing the abilities

Nothing is published until you ask. From a mu-plugin:

```php
use Pollora\Abilities\Domain\Model\NamespacedExposure;
use Pollora\ContentAbilities\ContentAbilities;

(new ContentAbilities(new NamespacedExposure('acme', readOnly: true)))->register();
```

This publishes `acme/get-posts`, `acme/get-terms` and the other reading abilities. Drop `readOnly` to publish the writing ones too. Each ability checks the capabilities of the current user; `writeGate` adds a check of your own before every write, such as the scope of an access token.

The second argument picks the groups: `content`, `taxonomy`, `media`, `navigation`, `site` and `users`. Users are left out by default, since listing them exposes login names and roles.

## Previewing and undoing a write

Every writing ability carries a [`Preview`](https://github.com/Pollora/abilities#saying-what-a-write-would-change): what a call would change, without writing anything, and a way to put it back. [pollora/adi](https://github.com/Pollora/adi) uses it to record each write of an agent.

Removing for good cannot be undone: deleting a term, a media file or a menu item, and deleting a post with `force` (or on a site without a bin). Putting a value back is a write like any other: it runs as the current user, whose rights the caller checks, and WordPress filters the content as it would for them.

A group of your own gives its writing abilities a `Preview` through the `preview` argument of `AbilityDefinition::writing()`. Without one, pollora/adi takes the ability for one that cannot be undone.

## Content written by others

A post, a caption, a tag name or a display name may have been written by someone the site does not trust to give instructions: a contributor, a visitor who registered, the metadata of an imported image. The abilities that can return such text declare `'untrusted' => true` in their `meta`:

| Group | Declared untrusted |
| --- | --- |
| Content | `get-posts`, `get-post`, `get-pages`, `update-post`, `set-post-terms` |
| Taxonomies | `get-terms` |
| Media | `get-media`, `upload-media-from-url`, `update-media` |
| Navigation | `get-menu-items` (an item with no title of its own takes the title of what it links to) |
| Users | `get-users`, `get-user` |

[pollora/adi](https://github.com/Pollora/adi) names their results as data to the model, and once a run has called one, every write it asks for afterwards waits for a person. That includes a second `update-post`: it answers with the whole post. Other consumers ignore the flag.

The other abilities answer with identifiers, with what the call itself sent (`create-post`, `create-term`, `create-menu`, `update-option`; the address of a featured image the caller chose included), or with what only the code and the administrators of the site write (taxonomies, post types and their fields, menus and locations, site information). Widening a filter can change that: a writable option or a field source that holds what visitors wrote is yours to judge.

No ability reads comments. A group of your own declares the flag with the `untrusted` argument of `AbilityDefinition::reading()` or `writing()`.

## Filters

| Filter | Decides |
| --- | --- |
| `pollora/content_abilities/groups` | The groups that exist; add your own `AbilityGroup` here |
| `pollora/content_abilities/addressable_post_types` | The post types an agent may address (public and REST-visible by default) |
| `pollora/content_abilities/writable_options` | The site options an agent may write (title and tagline by default) |
| `pollora/content_abilities/field_sources` | The custom field sources described to the agent |

## Bundling it in a plugin

Require the two bootstrap files from your main file, in this order, so that the newest copy on the site serves every plugin:

```php
require_once __DIR__ . '/vendor/pollora/abilities/bootstrap.php';
require_once __DIR__ . '/vendor/pollora/content-abilities/bootstrap.php';
```

Publish on `plugins_loaded` or later.

## License

MIT
