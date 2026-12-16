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
