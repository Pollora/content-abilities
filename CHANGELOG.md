# Changelog

## [Unreleased]

## [0.2.3] - 2026-12-31

### Security

- The abilities that can return text written by others than the site's trusted editors declare `meta.untrusted` (see the README). pollora/adi then holds for a person the writes a run asks for after calling one of them, `update-post` and `update-media` included: an agent that reads before it writes now waits for an approval.

### Added

- `untrusted` argument of `AbilityDefinition::reading()` and `writing()`, for the groups of your own.

## [0.2.2] - 2026-12-30

### Fixed

- The date of a draft that has none of its own is read as empty: WordPress redates such a draft at every save, which made an unchanged post look changed since it was written.
- Undoing a move to the bin gives an undated draft no date again.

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
