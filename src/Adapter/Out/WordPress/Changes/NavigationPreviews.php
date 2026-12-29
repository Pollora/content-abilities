<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress\Changes;

use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Failure;
use WP_Error;

/**
 * What the menu abilities would change. Nothing here writes.
 */
final class NavigationPreviews
{
    private function __construct() {}

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function createMenu(Input $input): array|WP_Error
    {
        $name = $input->string('name');

        if (wp_get_nav_menu_object($name) instanceof \WP_Term) {
            return Failure::invalid(sprintf('A menu named "%s" already exists.', $name));
        }

        return [Plan::creation(ObjectState::MENU, ['name' => $name])];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function addMenuItem(Input $input): array|WP_Error
    {
        $menu = wp_get_nav_menu_object($input->string('menu'));

        if (! $menu instanceof \WP_Term) {
            return Failure::notFound('menu', $input->string('menu'));
        }

        $type = $input->string('type', 'custom');

        if ($type === 'custom' && ! $input->filled('url')) {
            return Failure::invalid('A custom menu item needs a url.');
        }

        if ($type !== 'custom' && ($input->id('object_id') === 0 || ! $input->filled('object'))) {
            return Failure::invalid(sprintf('A menu item of type "%s" needs both object and object_id.', $type));
        }

        if ($input->id('parent') > 0 && ! self::belongs($input->id('parent'), $menu)) {
            return Failure::invalid(sprintf('The parent %d is not an item of this menu.', $input->id('parent')));
        }

        $after = [
            'title' => $input->string('title'),
            'type' => $type,
            'parent' => $input->id('parent'),
            'target' => $input->string('target'),
            'description' => $input->string('description'),
            'position' => $input->has('position') ? $input->integer('position', min: 0) : 0,
            'status' => 'publish',
        ];

        $after += $type === 'custom'
            ? ['url' => esc_url_raw($input->string('url'))]
            : ['object' => $input->string('object'), 'object_id' => $input->id('object_id')];

        return [Plan::creation(ObjectState::MENU_ITEM, $after)];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function updateMenuItem(Input $input): array|WP_Error
    {
        $menu = wp_get_nav_menu_object($input->string('menu'));

        if (! $menu instanceof \WP_Term) {
            return Failure::notFound('menu', $input->string('menu'));
        }

        $itemId = $input->id('id');

        if (! self::belongs($itemId, $menu)) {
            return Failure::notFound('menu item', $itemId);
        }

        $parentId = $input->id('parent');

        if ($parentId > 0 && ($parentId === $itemId || ! self::belongs($parentId, $menu))) {
            return Failure::invalid(sprintf('The parent %d is not another item of this menu.', $parentId));
        }

        // Every field is saved again, so every field is recorded.
        $after = ObjectState::read(ObjectState::MENU_ITEM, (string) $itemId, ObjectState::MENU_ITEM_FIELDS) ?? [];

        foreach (['title', 'target', 'description'] as $field) {
            if ($input->has($field)) {
                $after[$field] = $input->string($field);
            }
        }

        if ($input->has('url')) {
            $after['url'] = esc_url_raw($input->string('url'));
        }

        if ($input->has('parent')) {
            $after['parent'] = $parentId;
        }

        if ($input->has('position')) {
            $after['position'] = $input->integer('position', min: 0);
        }

        $after['status'] = 'publish';

        return [Plan::update(ObjectState::MENU_ITEM, $itemId, $after)];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function deleteMenuItem(Input $input): array|WP_Error
    {
        $itemId = $input->id('id');

        if (! is_nav_menu_item($itemId)) {
            return Failure::notFound('menu item', $itemId);
        }

        if ($input->filled('menu')) {
            $menu = wp_get_nav_menu_object($input->string('menu'));

            if (! $menu instanceof \WP_Term) {
                return Failure::notFound('menu', $input->string('menu'));
            }

            if (! is_object_in_term($itemId, 'nav_menu', $menu->term_id)) {
                return Failure::notFound('menu item', $itemId);
            }
        }

        // The item gets a new id if made again, so its removal is final.
        return [Plan::removal(ObjectState::MENU_ITEM, $itemId, ObjectState::MENU_ITEM_FIELDS)];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function assignMenuLocation(Input $input): array|WP_Error
    {
        $location = $input->string('location');

        if (! array_key_exists($location, get_registered_nav_menus())) {
            return Failure::invalid(sprintf(
                'The active theme does not declare a menu location named "%s". Call get-menu-locations to list them.',
                $location,
            ));
        }

        $menuId = 0;

        if ($input->filled('menu')) {
            $menu = wp_get_nav_menu_object($input->string('menu'));

            if (! $menu instanceof \WP_Term) {
                return Failure::notFound('menu', $input->string('menu'));
            }

            $menuId = $menu->term_id;
        }

        return [Plan::update(ObjectState::MENU_LOCATION, get_stylesheet().':'.$location, ['menu_id' => $menuId])];
    }

    private static function belongs(int $itemId, \WP_Term $menu): bool
    {
        $post = get_post($itemId);

        return $post instanceof \WP_Post
            && $post->post_type === 'nav_menu_item'
            && is_object_in_term($itemId, 'nav_menu', $menu->term_id);
    }
}
