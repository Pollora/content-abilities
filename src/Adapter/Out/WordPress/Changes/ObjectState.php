<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress\Changes;

use Pollora\ContentAbilities\Adapter\Out\WordPress\Failure;
use WP_Error;

/**
 * Reads the objects the write abilities touch, and writes their earlier values back.
 *
 * The same reading serves what a call would change (`before`) and what it did
 * (`after`), so the two compare. Values are the stored ones, not formatted ones.
 *
 * Fields of a post are its columns, plus `featured_image`, `page_template`,
 * `terms:<taxonomy>` (sorted term ids) and `meta:<key>` (every stored row, an
 * empty list when there is none). Nothing here checks a right: the caller does.
 */
final class ObjectState
{
    public const string POST = 'post';

    public const string TERM = 'term';

    public const string OPTION = 'option';

    public const string MENU = 'menu';

    public const string MENU_ITEM = 'menu_item';

    /** Its id is `<stylesheet>:<location>`: locations belong to a theme. */
    public const string MENU_LOCATION = 'menu_location';

    /** @var list<string> */
    public const array POST_COLUMNS = [
        'post_type', 'post_status', 'post_title', 'post_content', 'post_excerpt',
        'post_name', 'post_date', 'post_date_gmt', 'post_parent', 'menu_order',
    ];

    /** @var list<string> */
    public const array MENU_ITEM_FIELDS = [
        'title', 'url', 'parent', 'position', 'target', 'description',
        'type', 'object', 'object_id', 'attr_title', 'classes', 'xfn', 'status',
    ];

    private function __construct() {}

    /**
     * The given fields of an object as they are now.
     *
     * @param  list<array-key>  $fields
     * @return array<string, mixed>|null Null when the object does not exist.
     */
    public static function read(string $type, string $id, array $fields): ?array
    {
        $fields = array_map(strval(...), $fields);

        return match ($type) {
            self::POST => self::post((int) $id, $fields),
            self::TERM => self::term($id, $fields),
            self::OPTION => self::option($id),
            self::MENU => self::menu((int) $id, $fields),
            self::MENU_ITEM => self::menuItem((int) $id, $fields),
            self::MENU_LOCATION => self::menuLocation($id),
            default => null,
        };
    }

    /**
     * Put back the values a call changed, or remove the object it created.
     *
     * @param  array<array-key, mixed>|null  $before  Null for an object the call created.
     */
    public static function restore(string $type, string $id, ?array $before): true|WP_Error
    {
        /** @var array<string, mixed>|null $before */
        return match ($type) {
            self::POST => self::restorePost((int) $id, $before),
            self::TERM => self::restoreTerm($id, $before),
            self::OPTION => self::restoreOption($id, $before),
            self::MENU => self::restoreMenu((int) $id, $before),
            self::MENU_ITEM => self::restoreMenuItem((int) $id, $before),
            self::MENU_LOCATION => self::restoreMenuLocation($id, $before),
            default => Failure::invalid(sprintf('No object of type "%s" can be restored.', $type)),
        };
    }

    /**
     * Whether the post has no date of its own yet, as a draft that was never dated.
     */
    public static function isFloating(\WP_Post $post): bool
    {
        return $post->post_date_gmt === '0000-00-00 00:00:00';
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    private static function post(int $id, array $fields): ?array
    {
        $post = get_post($id);

        if (! $post instanceof \WP_Post) {
            return null;
        }

        $state = [];

        foreach ($fields as $field) {
            if (in_array($field, self::POST_COLUMNS, true)) {
                $state[$field] = match (true) {
                    in_array($field, ['post_parent', 'menu_order'], true) => (int) $post->{$field},
                    // WordPress redates a draft that has no GMT date at every save: its date says nothing.
                    $field === 'post_date' && self::isFloating($post) => '',
                    default => (string) ($post->{$field} ?? ''),
                };
            } elseif ($field === 'featured_image') {
                $state[$field] = (int) get_post_thumbnail_id($id);
            } elseif ($field === 'page_template') {
                $state[$field] = (string) get_post_meta($id, '_wp_page_template', true);
            } elseif (str_starts_with($field, 'terms:')) {
                $terms = wp_get_object_terms($id, substr($field, 6), ['fields' => 'ids']);
                $ids = is_array($terms) ? array_map(intval(...), $terms) : [];
                sort($ids);
                $state[$field] = $ids;
            } elseif (str_starts_with($field, 'meta:')) {
                // The raw rows: a registered default is not a stored value.
                $rows = get_metadata_raw('post', $id, substr($field, 5), false);
                $state[$field] = is_array($rows) ? array_values($rows) : [];
            }
        }

        return $state;
    }

    /**
     * A term is addressed by its id, or by `<taxonomy>:<slug>` when the call that
     * creates it cannot know the id beforehand.
     */
    private static function findTerm(string $id): ?\WP_Term
    {
        if (str_contains($id, ':')) {
            [$taxonomy, $slug] = explode(':', $id, 2);
            $term = get_term_by('slug', $slug, $taxonomy);
        } else {
            $term = get_term((int) $id);
        }

        return $term instanceof \WP_Term ? $term : null;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    private static function term(string $id, array $fields): ?array
    {
        $term = self::findTerm($id);

        if (! $term instanceof \WP_Term) {
            return null;
        }

        $values = [
            'name' => $term->name,
            'slug' => $term->slug,
            'taxonomy' => $term->taxonomy,
            'description' => $term->description,
            'parent' => (int) $term->parent,
        ];

        return array_intersect_key($values, array_flip($fields));
    }

    /**
     * @return array{value: mixed}|null
     */
    private static function option(string $name): ?array
    {
        $missing = new \stdClass;
        $value = get_option($name, $missing);

        return $value === $missing ? null : ['value' => $value];
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    private static function menu(int $id, array $fields): ?array
    {
        $menu = wp_get_nav_menu_object($id);

        return $menu instanceof \WP_Term ? array_intersect_key(['name' => $menu->name], array_flip($fields)) : null;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    private static function menuItem(int $id, array $fields): ?array
    {
        $post = get_post($id);

        if (! $post instanceof \WP_Post || $post->post_type !== 'nav_menu_item') {
            return null;
        }

        $item = (object) get_object_vars(wp_setup_nav_menu_item($post));
        $values = [
            'title' => (string) $item->title,
            'url' => (string) $item->url,
            'parent' => (int) $item->menu_item_parent,
            'position' => (int) $item->menu_order,
            'target' => (string) $item->target,
            'description' => (string) $item->description,
            'type' => (string) $item->type,
            'object' => (string) $item->object,
            'object_id' => (int) $item->object_id,
            'attr_title' => (string) $item->attr_title,
            'classes' => implode(' ', array_filter((array) $item->classes)),
            'xfn' => (string) $item->xfn,
            'status' => $post->post_status,
        ];

        return array_intersect_key($values, array_flip($fields));
    }

    /**
     * @return array{menu_id: int}|null Null when the active theme is not the one of the id.
     */
    private static function menuLocation(string $id): ?array
    {
        [$stylesheet, $location] = explode(':', $id, 2) + [1 => ''];

        if ($stylesheet !== get_stylesheet()) {
            return null;
        }

        return ['menu_id' => (int) (get_nav_menu_locations()[$location] ?? 0)];
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private static function restorePost(int $id, ?array $before): true|WP_Error
    {
        $post = get_post($id);

        if ($id < 1 || ! $post instanceof \WP_Post) {
            return $before === null ? true : Failure::notFound('post', $id);
        }

        if ($before === null) {
            // The bin where there is one: somebody may have worked on it since.
            $removed = match (true) {
                $post->post_type === 'attachment' => wp_delete_attachment($id, true),
                $post->post_status === 'trash' => $post,
                defined('EMPTY_TRASH_DAYS') && (bool) EMPTY_TRASH_DAYS => wp_trash_post($id),
                default => wp_delete_post($id, true),
            };

            return $removed instanceof \WP_Post ? true : Failure::invalid(sprintf('WordPress refused to remove post %d.', $id));
        }

        // Out of the bin first, which also brings its comments and its slug back.
        if ($post->post_status === 'trash' && ($before['post_status'] ?? 'trash') !== 'trash' && ! wp_untrash_post($id)) {
            return Failure::invalid(sprintf('WordPress refused to take post %d out of the bin.', $id));
        }

        // Before the columns: WordPress refuses to save a post whose template the theme lacks.
        if (array_key_exists('page_template', $before)) {
            $template = (string) $before['page_template'];
            $template === '' ? delete_post_meta($id, '_wp_page_template') : update_post_meta($id, '_wp_page_template', wp_slash($template));
        }

        $columns = array_intersect_key($before, array_flip(self::POST_COLUMNS));
        unset($columns['post_type']);

        if ($columns !== []) {
            if (isset($columns['post_date'])) {
                // As stored: a draft keeps an empty GMT date, so that publishing it later dates it then.
                $columns['edit_date'] = true;
            }

            $updated = wp_update_post(wp_slash(['ID' => $id] + $columns), true);

            // The earlier template is one the theme lacks, as before a repair: WordPress
            // saves the columns only without it, so it goes back after them.
            if (is_wp_error($updated) && $updated->get_error_code() === 'invalid_page_template') {
                $template = (string) get_post_meta($id, '_wp_page_template', true);
                delete_post_meta($id, '_wp_page_template');
                $updated = wp_update_post(wp_slash(['ID' => $id] + $columns), true);
                update_post_meta($id, '_wp_page_template', wp_slash(is_wp_error($updated) ? $template : (string) ($before['page_template'] ?? $template)));
            }

            if (is_wp_error($updated)) {
                return Failure::fromWordPress($updated, 'restore the post');
            }
        }

        foreach ($before as $field => $value) {
            if ($field === 'featured_image') {
                (int) $value > 0 ? set_post_thumbnail($id, (int) $value) : delete_post_thumbnail($id);
            } elseif (str_starts_with($field, 'terms:')) {
                $set = wp_set_object_terms($id, array_map(intval(...), (array) $value), substr($field, 6));

                if (is_wp_error($set)) {
                    return Failure::fromWordPress($set, 'restore the terms');
                }
            } elseif (str_starts_with($field, 'meta:')) {
                $key = substr($field, 5);
                delete_post_meta($id, $key);

                foreach ((array) $value as $row) {
                    add_post_meta($id, $key, wp_slash($row));
                }
            }
        }

        return true;
    }

    /**
     * Whether anything would lose something if the term went: a child term, or an
     * object outside the bin.
     */
    private static function termInUse(\WP_Term $term): bool
    {
        $objects = get_objects_in_term($term->term_id, $term->taxonomy);
        $children = get_term_children($term->term_id, $term->taxonomy);

        if (is_array($children) && $children !== []) {
            return true;
        }

        return is_array($objects) && array_filter($objects, static fn (mixed $id): bool => get_post_status((int) $id) !== 'trash') !== [];
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private static function restoreTerm(string $id, ?array $before): true|WP_Error
    {
        $term = self::findTerm($id);

        if (! $term instanceof \WP_Term || $term->taxonomy === '') {
            return $before === null ? true : Failure::notFound('term', $id);
        }

        if ($before === null && self::termInUse($term)) {
            return Failure::invalid(sprintf('Term %d has been used since it was created: it is left in place.', $term->term_id));
        }

        $result = $before === null
            ? wp_delete_term($term->term_id, $term->taxonomy)
            : wp_update_term($term->term_id, $term->taxonomy, wp_slash(array_intersect_key($before, array_flip(['name', 'slug', 'description', 'parent']))));

        if (is_wp_error($result)) {
            return Failure::fromWordPress($result, 'restore the term');
        }

        return $result ? true : Failure::invalid(sprintf('WordPress refused to restore term %d.', $term->term_id));
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private static function restoreOption(string $name, ?array $before): true
    {
        if ($before === null) {
            delete_option($name);
        } else {
            update_option($name, $before['value'] ?? '');
        }

        return true;
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private static function restoreMenu(int $id, ?array $before): true|WP_Error
    {
        if ($before !== null) {
            return Failure::invalid('No ability changes a menu itself.');
        }

        if (! wp_get_nav_menu_object($id) instanceof \WP_Term) {
            return true;
        }

        // Its own items are undone first: what is left was added by somebody else.
        if (! empty(wp_get_nav_menu_items($id, ['post_status' => 'any']))) {
            return Failure::invalid(sprintf('Menu %d has items added since it was created: it is left in place.', $id));
        }

        return wp_delete_nav_menu($id) === true ? true : Failure::invalid(sprintf('WordPress refused to remove menu %d.', $id));
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private static function restoreMenuItem(int $id, ?array $before): true|WP_Error
    {
        $post = get_post($id);
        $exists = $post instanceof \WP_Post && $post->post_type === 'nav_menu_item';

        if ($before === null) {
            return ! $exists || wp_delete_post($id, true) instanceof \WP_Post
                ? true
                : Failure::invalid(sprintf('WordPress refused to remove menu item %d.', $id));
        }

        $menus = $exists ? wp_get_object_terms($id, 'nav_menu', ['fields' => 'ids']) : [];

        if (! is_array($menus) || $menus === []) {
            return Failure::notFound('menu item', $id);
        }

        $current = self::menuItem($id, self::MENU_ITEM_FIELDS) ?? [];
        $values = array_merge($current, array_intersect_key($before, $current));

        $result = wp_update_nav_menu_item((int) $menus[0], $id, wp_slash([
            'menu-item-title' => $values['title'],
            'menu-item-url' => $values['url'],
            'menu-item-parent-id' => $values['parent'],
            'menu-item-position' => $values['position'],
            'menu-item-target' => $values['target'],
            'menu-item-description' => $values['description'],
            'menu-item-type' => $values['type'],
            'menu-item-object' => $values['object'],
            'menu-item-object-id' => $values['object_id'],
            'menu-item-attr-title' => $values['attr_title'],
            'menu-item-classes' => $values['classes'],
            'menu-item-xfn' => $values['xfn'],
            'menu-item-status' => $values['status'],
        ]));

        if (is_wp_error($result)) {
            return Failure::fromWordPress($result, 'restore the menu item');
        }

        // Saved again as it was: WordPress takes a position of 0 to mean the end of the menu.
        wp_update_post(['ID' => $id, 'menu_order' => (int) $values['position']]);

        return true;
    }

    /**
     * @param  array<string, mixed>|null  $before
     */
    private static function restoreMenuLocation(string $id, ?array $before): true|WP_Error
    {
        if (self::menuLocation($id) === null) {
            return Failure::invalid('This menu location belongs to a theme that is not active.');
        }

        $location = explode(':', $id, 2)[1] ?? '';
        $locations = get_nav_menu_locations();
        $menu = (int) ($before['menu_id'] ?? 0);

        if ($menu === 0) {
            unset($locations[$location]);
        } else {
            $locations[$location] = $menu;
        }

        set_theme_mod('nav_menu_locations', $locations);

        return true;
    }
}
