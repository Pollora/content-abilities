# Changelog

## [Unreleased]

## [0.2.1] - 2026-12-29

### Fixed

- Backslashes are no longer lost when a post, a term, a menu, a menu item, a media or a meta value is written, block JSON included.
- `create-post` and `update-post` refuse a page template the active theme lacks. It used to be stored, after which every later update of the post failed.

## [0.2.0] - 2026-12-29

### Added

- Every writing ability can say what it would change, without writing, and put it back (see the README). Needs `pollora/abilities` 1.3.

## [0.1.0] - 2026-12-16

### Added

- The content abilities of MCP Connector as a library: posts, taxonomies, media, menus, users and site, published through `ContentAbilities` under the namespace an `ExposurePolicy` gives them.
- Version arbitration between bundled copies, as in `pollora/abilities`.
- German, Spanish, French, Italian, Dutch and Brazilian Portuguese translations.
