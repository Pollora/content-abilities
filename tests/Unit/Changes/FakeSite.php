<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Tests\Unit\Changes;

use Brain\Monkey\Functions;
use Pollora\ContentAbilities\Tests\Unit\Abilities\AbilityHarness;

/**
 * What reading and restoring an object needs of a site, held in memory. Every
 * write is noted in `$calls`, so that a test can tell that nothing was written.
 */
final class FakeSite
{
    /** @var array<int, \WP_Post> */
    public array $posts = [];

    /** @var array<int, array<string, list<mixed>>> */
    public array $meta = [];

    /** @var array<int, array<string, list<int>>> */
    public array $relations = [];

    /** @var array<int, \WP_Term> */
    public array $terms = [];

    /** @var array<int, int> */
    public array $thumbnails = [];

    /** @var array<string, int> */
    public array $locations = [];

    /** @var array<int, array<string, mixed>> Menu item fields, by item id. */
    public array $items = [];

    /** @var list<array{string, list<mixed>}> */
    public array $calls = [];

    /** @var array<string, mixed> What the named write functions answer instead of succeeding. */
    public array $refuses = [];

    /**
     * Fake the functions, for a user who holds the given capabilities.
     *
     * @param  list<string>  $capabilities
     */
    public static function start(array $capabilities = []): self
    {
        $site = new self;
        AbilityHarness::actAs($capabilities);
        AbilityHarness::addressable(['post', 'page', 'attachment', 'book']);
        AbilityHarness::taxonomies(['category', 'post_tag']);
        $site->reads();
        $site->writes();

        return $site;
    }

    public function post(int $id, array $properties = []): \WP_Post
    {
        return $this->posts[$id] = new \WP_Post($properties + ['ID' => $id, 'post_title' => 'Post '.$id, 'post_name' => 'post-'.$id]);
    }

    public function term(int $id, string $taxonomy, string $name, string $slug): \WP_Term
    {
        return $this->terms[$id] = new \WP_Term(['term_id' => $id, 'taxonomy' => $taxonomy, 'name' => $name, 'slug' => $slug]);
    }

    /**
     * A menu item of the menu `$menu`.
     *
     * @param  array<string, mixed>  $fields
     */
    public function item(int $id, int $menu, array $fields = []): void
    {
        $this->post($id, ['post_type' => 'nav_menu_item', 'post_status' => 'publish', 'menu_order' => 1]);
        $this->relations[$id]['nav_menu'] = [$menu];
        $this->items[$id] = $fields + [
            'title' => 'Item '.$id,
            'url' => 'https://example.org/'.$id,
            'menu_item_parent' => '0',
            'menu_order' => 1,
            'target' => '',
            'description' => '',
            'type' => 'custom',
            'object' => 'custom',
            'object_id' => (string) $id,
            'attr_title' => '',
            'classes' => [''],
            'xfn' => '',
        ];
    }

    /**
     * @return list<string> The names of the write functions called, in order.
     */
    public function written(): array
    {
        return array_column($this->calls, 0);
    }

    /**
     * @return list<mixed> The arguments of the first call of a write function.
     */
    public function arguments(string $function): array
    {
        foreach ($this->calls as [$name, $arguments]) {
            if ($name === $function) {
                return $arguments;
            }
        }

        return [];
    }

    private function reads(): void
    {
        Functions\when('get_post')->alias(fn (mixed $id): ?\WP_Post => $this->posts[(int) $id] ?? null);
        Functions\when('get_post_type')->alias(fn (mixed $id): string|false => isset($this->posts[(int) $id]) ? $this->posts[(int) $id]->post_type : false);
        Functions\when('get_post_meta')->alias(fn (int $id, string $key): mixed => $this->meta[$id][$key][0] ?? '');
        Functions\when('get_metadata_raw')->alias(fn (string $type, int $id, string $key): ?array => $this->meta[$id][$key] ?? null);
        Functions\when('get_post_thumbnail_id')->alias(fn (int $id): int => $this->thumbnails[$id] ?? 0);
        Functions\when('wp_get_object_terms')->alias(fn (int $id, string $taxonomy): array => $this->relations[$id][$taxonomy] ?? []);
        Functions\when('get_term')->alias(fn (int $id, string $taxonomy = ''): ?\WP_Term => $taxonomy === '' || ($this->terms[$id]->taxonomy ?? '') === $taxonomy ? $this->terms[$id] ?? null : null);
        Functions\when('get_term_by')->alias(function (string $field, string $value, string $taxonomy): \WP_Term|false {
            foreach ($this->terms as $term) {
                if ($term->slug === $value && $term->taxonomy === $taxonomy) {
                    return $term;
                }
            }

            return false;
        });
        Functions\when('term_exists')->alias(function (string $name, string $taxonomy): ?int {
            foreach ($this->terms as $term) {
                if ($term->name === $name && $term->taxonomy === $taxonomy) {
                    return $term->term_id;
                }
            }

            return null;
        });
        Functions\when('get_taxonomy')->alias(static fn (string $name): \WP_Taxonomy|false => in_array($name, ['category', 'post_tag'], true) ? new \WP_Taxonomy($name, $name) : false);
        Functions\when('get_registered_meta_keys')->alias(static fn (): array => ['mood' => ['show_in_rest' => true]]);
        Functions\when('wp_get_nav_menu_object')->alias(function (int|string $menu): \WP_Term|false {
            foreach ($this->terms as $term) {
                if ($term->taxonomy === 'nav_menu' && ((string) $term->term_id === (string) $menu || $term->name === $menu)) {
                    return $term;
                }
            }

            return false;
        });
        Functions\when('wp_setup_nav_menu_item')->alias(fn (\WP_Post $post): object => (object) ($this->items[$post->ID] + ['ID' => $post->ID]));
        Functions\when('is_nav_menu_item')->alias(fn (int $id): bool => isset($this->items[$id]));
        Functions\when('is_object_in_term')->alias(fn (int $id, string $taxonomy, int $term): bool => in_array($term, $this->relations[$id][$taxonomy] ?? [], true));
        Functions\when('get_stylesheet')->justReturn('acme');
        Functions\when('get_nav_menu_locations')->alias(fn (): array => $this->locations);
        Functions\when('get_registered_nav_menus')->justReturn(['primary' => 'Primary']);
        Functions\when('wp_attachment_is_image')->alias(fn (int $id): bool => str_starts_with($this->posts[$id]->post_mime_type ?? '', 'image/'));
        Functions\when('wp_http_validate_url')->alias(static fn (string $url): string|false => str_starts_with($url, 'https://') ? $url : false);
        Functions\when('wp_check_filetype')->alias(static fn (string $file): array => ['type' => str_ends_with($file, '.png') ? 'image/png' : false]);
        Functions\when('get_gmt_from_date')->returnArg(1);
        Functions\when('wp_slash')->returnArg(1);
        Functions\when('wp_get_nav_menu_items')->alias(fn (int $menu): array => array_keys(array_filter($this->relations, static fn (array $of): bool => in_array($menu, $of['nav_menu'] ?? [], true))));
        Functions\when('get_objects_in_term')->alias(fn (int $term, string $taxonomy): array => array_keys(array_filter($this->relations, static fn (array $of): bool => in_array($term, $of[$taxonomy] ?? [], true))));
        Functions\when('get_term_children')->alias(fn (int $id): array => array_keys(array_filter($this->terms, static fn (\WP_Term $term): bool => $term->parent === $id)));
        Functions\when('get_post_status')->alias(fn (int $id): string|false => $this->posts[$id]->post_status ?? false);
    }

    private function writes(): void
    {
        $succeeds = [
            'wp_update_post' => 1,
            'wp_trash_post' => new \WP_Post,
            'wp_delete_post' => new \WP_Post,
            'wp_delete_attachment' => new \WP_Post,
            'wp_untrash_post' => new \WP_Post,
            'set_post_thumbnail' => true,
            'delete_post_thumbnail' => true,
            'update_post_meta' => true,
            'delete_post_meta' => true,
            'add_post_meta' => 1,
            'wp_set_object_terms' => [],
            'wp_delete_term' => true,
            'wp_update_term' => ['term_id' => 1],
            'wp_delete_nav_menu' => true,
            'wp_update_nav_menu_item' => 1,
            'set_theme_mod' => true,
        ];

        foreach ($succeeds as $function => $answer) {
            Functions\when($function)->alias(function (mixed ...$arguments) use ($function, $answer): mixed {
                $this->calls[] = [$function, $arguments];

                return array_key_exists($function, $this->refuses) ? $this->refuses[$function] : $answer;
            });
        }
    }
}
