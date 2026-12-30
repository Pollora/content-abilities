<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\ContentGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\MediaGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\NavigationGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\SiteGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\TaxonomyGroup;
use Pollora\ContentAbilities\Tests\Unit\Changes\FakeSite;

/**
 * What an ability says it would change.
 *
 * @param  array<string, mixed>  $input
 */
function preview(string $slug, array $input): mixed
{
    foreach ([new ContentGroup, new TaxonomyGroup, new MediaGroup, new NavigationGroup, new SiteGroup] as $group) {
        foreach ($group->definitions() as $definition) {
            if ($definition->slug === $slug) {
                return ($definition->preview?->changes)(Input::wrap($input));
            }
        }
    }

    throw new RuntimeException('No ability '.$slug);
}

/** A site with one post, one image, one category, one tag and one menu holding two items. */
function aSite(array $capabilities = ['publish_posts', 'edit_posts', 'manage_categories', 'edit_post_meta']): FakeSite
{
    $site = FakeSite::start($capabilities);
    $site->post(5, ['post_title' => 'Old', 'post_status' => 'draft', 'post_name' => '']);
    $site->post(8, ['post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_status' => 'inherit']);
    $site->post(9, ['post_type' => 'attachment', 'post_mime_type' => 'application/pdf']);
    $site->term(1, 'category', 'News', 'news');
    $site->term(2, 'post_tag', 'Known', 'known');
    $site->term(3, 'nav_menu', 'Main', 'main');
    $site->term(4, 'category', 'Default', 'default');
    $site->item(20, 3);
    $site->item(21, 3);
    $site->relations[5]['category'] = [4];

    return $site;
}

it('gives a preview to every ability that writes, and to no other', function (): void {
    aSite();

    foreach ([new ContentGroup, new TaxonomyGroup, new MediaGroup, new NavigationGroup, new SiteGroup] as $group) {
        foreach ($group->definitions() as $definition) {
            expect($definition->preview === null)->toBe($definition->isReadOnly(), $definition->slug)
                ->and($definition->preview !== null && $definition->preview->restore === null)->toBeFalse();
        }
    }
});

it('takes the id of what a call created from what it answered', function (): void {
    $createdId = (new ContentGroup)->definitions()[3]->preview?->createdId;

    expect($createdId(['id' => 12]))->toBe('12')
        ->and($createdId(['deleted' => true]))->toBeNull()
        ->and($createdId('nothing'))->toBeNull();
});

it('announces a new post with everything it will hold, and the tags it creates', function (): void {
    $site = aSite();
    Functions\when('wp_get_theme')->justReturn(new class
    {
        /** @return array<string, string> */
        public function get_page_templates(mixed $post, string $postType): array
        {
            return ['wide.php' => 'Wide'];
        }
    });

    $changes = preview('create-post', ['title' => 'New', 'categories' => ['news'], 'tags' => ['Known', 'Fresh'], 'page_template' => 'wide.php', 'featured_image' => 8, 'meta' => ['mood' => 'calm']]);

    expect($changes)->toHaveCount(2)
        ->and($changes[0])->toMatchArray(['type' => 'term', 'id' => 'post_tag:fresh', 'before' => null])
        ->and($changes[1]['id'])->toBeNull()
        ->and($changes[1]['after'])->toMatchArray(['post_title' => 'New', 'post_status' => 'draft', 'terms:category' => [1], 'terms:post_tag' => ['Known', 'Fresh'], 'page_template' => 'wide.php', 'featured_image' => 8, 'meta:mood' => ['calm']])
        ->and($site->written())->toBe([]);
});

it('announces the fields an update touches, with what they hold now', function (): void {
    $site = aSite();

    [$change] = preview('update-post', ['id' => 5, 'title' => 'New', 'post_status' => 'publish']);

    expect($change['before'])->toBe(['post_title' => 'Old', 'post_status' => 'draft', 'post_name' => '', 'post_date' => '', 'post_date_gmt' => ''])
        ->and($change['after'])->toBe(['post_title' => 'New', 'post_status' => 'publish', 'post_name' => '', 'post_date' => '', 'post_date_gmt' => ''])
        ->and($site->written())->toBe([]);
});

it('still announces one change for an update that mentions no field', function (): void {
    aSite();

    expect(preview('update-post', ['id' => 5]))->toHaveCount(1);
});

it('refuses what the ability would refuse', function (string $slug, array $input, array $capabilities): void {
    $site = aSite($capabilities);

    expect(preview($slug, $input))->toBeInstanceOf(WP_Error::class)
        ->and($site->written())->toBe([]);
})->with([
    'create an unknown type' => ['create-post', ['title' => 'x', 'post_type' => 'secret'], []],
    'create published' => ['create-post', ['title' => 'x', 'post_status' => 'publish'], ['edit_posts']],
    'create in an unknown category' => ['create-post', ['title' => 'x', 'categories' => ['nope']], ['edit_posts']],
    'update a missing post' => ['update-post', ['id' => 99], []],
    'update without the publish right' => ['update-post', ['id' => 5, 'post_status' => 'publish'], ['edit_posts']],
    'delete a missing post' => ['delete-post', ['id' => 99], []],
    'terms of a missing post' => ['set-post-terms', ['post_id' => 99, 'terms' => ['news']], []],
    'terms of an unknown taxonomy' => ['set-post-terms', ['post_id' => 5, 'taxonomy' => 'nope', 'terms' => ['a']], []],
    'terms without the right' => ['set-post-terms', ['post_id' => 5, 'terms' => ['news']], []],
    'unknown term' => ['set-post-terms', ['post_id' => 5, 'terms' => ['nope']], ['edit_posts']],
    'term creation without the right' => ['set-post-terms', ['post_id' => 5, 'terms' => ['nope'], 'create_missing' => true], ['edit_posts']],
    'create a term in an unknown taxonomy' => ['create-term', ['name' => 'x', 'taxonomy' => 'nope'], []],
    'delete a missing term' => ['delete-term', ['id' => 99], []],
    'featured image of a missing post' => ['set-featured-image', ['post_id' => 99, 'attachment_id' => 8], []],
    'featured image that is no image' => ['set-featured-image', ['post_id' => 5, 'attachment_id' => 9], []],
    'import from a refused address' => ['upload-media-from-url', ['url' => 'ftp://example.org/a.png'], []],
    'import of a refused type' => ['upload-media-from-url', ['url' => 'https://example.org/a.exe'], []],
    'update what is no attachment' => ['update-media', ['id' => 5], []],
    'delete what is no attachment' => ['delete-media', ['id' => 5], []],
    'menu that exists' => ['create-menu', ['name' => 'Main'], []],
    'item in a missing menu' => ['add-menu-item', ['menu' => 'nope', 'url' => 'https://example.org'], []],
    'custom item without url' => ['add-menu-item', ['menu' => '3'], []],
    'linked item without object' => ['add-menu-item', ['menu' => '3', 'type' => 'post_type'], []],
    'item under a foreign parent' => ['add-menu-item', ['menu' => '3', 'url' => 'https://example.org', 'parent' => 5], []],
    'update in a missing menu' => ['update-menu-item', ['menu' => 'nope', 'id' => 20], []],
    'update a foreign item' => ['update-menu-item', ['menu' => '3', 'id' => 5], []],
    'item under itself' => ['update-menu-item', ['menu' => '3', 'id' => 20, 'parent' => 20], []],
    'delete what is no item' => ['delete-menu-item', ['id' => 5], []],
    'delete from a missing menu' => ['delete-menu-item', ['id' => 20, 'menu' => 'nope'], []],
    'unknown location' => ['assign-menu-location', ['location' => 'nope', 'menu' => '3'], []],
    'missing menu to a location' => ['assign-menu-location', ['location' => 'primary', 'menu' => 'nope'], []],
    'option not allowed' => ['update-option', ['option_name' => 'siteurl', 'option_value' => 'x'], []],
]);

it('refuses to delete the default term, or to bin a post twice', function (): void {
    if (! defined('EMPTY_TRASH_DAYS')) {
        define('EMPTY_TRASH_DAYS', 30);
    }

    $site = aSite();
    Functions\when('get_option')->justReturn(4);
    $site->post(6, ['post_status' => 'trash']);

    expect(preview('delete-term', ['id' => 4]))->toBeInstanceOf(WP_Error::class)
        ->and(preview('delete-post', ['id' => 6]))->toBeInstanceOf(WP_Error::class);
});

it('can undo a move to the bin, and not a removal for good', function (): void {
    if (! defined('EMPTY_TRASH_DAYS')) {
        define('EMPTY_TRASH_DAYS', 30);
    }

    aSite();

    [$binned] = preview('delete-post', ['id' => 5]);
    [$gone] = preview('delete-post', ['id' => 5, 'force' => true]);

    expect($binned['reversible'])->toBeTrue()
        ->and($binned['after'])->toBe(['post_status' => 'trash', 'post_name' => '__trashed'])
        ->and($gone['reversible'])->toBeFalse()
        ->and($gone['after'])->toBeNull()
        ->and($gone['before']['post_title'])->toBe('Old');
});

it('says a removal cannot be undone', function (string $slug, array $input): void {
    $site = aSite();

    [$change] = preview($slug, $input);

    expect($change['reversible'])->toBeFalse()
        ->and($change['before'])->not->toBeNull()
        ->and($change['after'])->toBeNull()
        ->and($site->written())->toBe([]);
})->with([
    'a term' => ['delete-term', ['id' => 1]],
    'a file' => ['delete-media', ['id' => 8]],
    'a menu item' => ['delete-menu-item', ['id' => 20, 'menu' => '3']],
]);

it('adds to the terms of a post, or replaces them, creating the missing ones', function (bool $append, array $expected): void {
    $site = aSite();

    $changes = preview('set-post-terms', ['post_id' => 5, 'terms' => ['news', 'fresh'], 'append' => $append, 'create_missing' => true]);

    expect($changes[0])->toMatchArray(['type' => 'term', 'id' => 'category:fresh', 'before' => null])
        ->and($changes[1]['before'])->toBe(['terms:category' => [4]])
        ->and($changes[1]['after'])->toBe(['terms:category' => $expected])
        ->and($site->written())->toBe([]);
})->with(['added' => [true, [1, 4]], 'replaced' => [false, [1]]]);

it('announces a new term, menu and menu item', function (): void {
    $site = aSite();

    [$term] = preview('create-term', ['name' => 'Fresh News', 'parent' => 1]);
    [$menu] = preview('create-menu', ['name' => 'Footer']);
    [$link] = preview('add-menu-item', ['menu' => 'Main', 'url' => 'https://example.org/x', 'parent' => 20, 'position' => 2]);
    [$page] = preview('add-menu-item', ['menu' => 'Main', 'type' => 'post_type', 'object' => 'page', 'object_id' => 7]);

    expect($term['after'])->toMatchArray(['name' => 'Fresh News', 'slug' => 'fresh-news', 'parent' => 1])
        ->and($menu['after'])->toBe(['name' => 'Footer'])
        ->and($link['after'])->toMatchArray(['url' => 'https://example.org/x', 'parent' => 20, 'position' => 2])
        ->and($page['after'])->toMatchArray(['object' => 'page', 'object_id' => 7])
        ->and($site->written())->toBe([]);
});

it('records every field of a menu item, since saving rewrites them all', function (): void {
    $site = aSite();

    [$change] = preview('update-menu-item', ['menu' => '3', 'id' => 20, 'title' => 'New', 'url' => 'https://example.org/n', 'parent' => 21, 'position' => 4, 'target' => '_blank']);

    expect($change['before'])->toHaveKeys(['title', 'url', 'parent', 'position', 'classes', 'status'])
        ->and($change['after'])->toMatchArray(['title' => 'New', 'url' => 'https://example.org/n', 'parent' => 21, 'position' => 4, 'target' => '_blank', 'status' => 'publish'])
        ->and($site->written())->toBe([]);
});

it('announces a menu put in a location of the active theme, or taken out of it', function (): void {
    $site = aSite();
    $site->locations = ['primary' => 7];

    [$put] = preview('assign-menu-location', ['location' => 'primary', 'menu' => '3']);
    [$cleared] = preview('assign-menu-location', ['location' => 'primary', 'menu' => '']);

    expect($put)->toMatchArray(['id' => 'acme:primary', 'before' => ['menu_id' => 7], 'after' => ['menu_id' => 3]])
        ->and($cleared['after'])->toBe(['menu_id' => 0]);
});

it('announces what the media abilities would write, without downloading', function (): void {
    $site = aSite();

    [$image] = preview('set-featured-image', ['post_id' => 5, 'attachment_id' => 8]);
    [$upload] = preview('upload-media-from-url', ['url' => 'https://example.org/logo.png', 'alt_text' => 'Logo']);
    [$update] = preview('update-media', ['id' => 8, 'title' => 'T', 'alt_text' => 'A']);

    expect($image)->toMatchArray(['before' => ['featured_image' => 0], 'after' => ['featured_image' => 8]])
        ->and($upload['after'])->toMatchArray(['post_type' => 'attachment', 'post_title' => 'logo', 'meta:_wp_attachment_image_alt' => ['Logo']])
        ->and($update['before'])->toBe(['post_title' => 'Post 8', 'meta:_wp_attachment_image_alt' => []])
        ->and($site->written())->toBe([]);
});

it('announces an option with the value it has now', function (): void {
    aSite();
    $this->setOption('blogname', 'Before');

    [$change] = preview('update-option', ['option_name' => 'blogname', 'option_value' => ' <b>After</b> ']);

    expect($change)->toMatchArray(['type' => 'option', 'id' => 'blogname', 'before' => ['value' => 'Before'], 'after' => ['value' => 'After']]);
});

it('keeps the dates the bin would give a draft that had none, so that they can be undone', function (): void {
    if (! defined('EMPTY_TRASH_DAYS')) {
        define('EMPTY_TRASH_DAYS', 30);
    }

    aSite()->post(6, ['post_status' => 'draft', 'post_name' => '', 'post_date' => '2026-12-30 08:00:00', 'post_date_gmt' => '0000-00-00 00:00:00']);

    [$binned] = preview('delete-post', ['id' => 6]);

    expect($binned['before'])->toMatchArray(['post_date' => '', 'post_date_gmt' => '0000-00-00 00:00:00'])
        ->and($binned['after'])->toMatchArray(['post_date' => '', 'post_date_gmt' => '0000-00-00 00:00:00']);
});
