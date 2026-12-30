<?php

declare(strict_types=1);

use Pollora\ContentAbilities\Adapter\Out\WordPress\Changes\ObjectState;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Changes\Plan;
use Pollora\ContentAbilities\Tests\Unit\Changes\FakeSite;

beforeEach(function (): void {
    if (! defined('EMPTY_TRASH_DAYS')) {
        define('EMPTY_TRASH_DAYS', 30);
    }

    $this->site = FakeSite::start();
});

it('reads the stored values of a post, and nothing it was not asked for', function (): void {
    $this->site->post(5, ['post_title' => 'T', 'post_parent' => 2]);
    $this->site->thumbnails[5] = 8;
    $this->site->relations[5]['category'] = [9, 3];
    $this->site->meta[5] = ['_wp_page_template' => ['wide.php'], 'mood' => ['a', 'b']];

    expect(ObjectState::read('post', '5', ['post_title', 'post_parent', 'featured_image', 'page_template', 'terms:category', 'meta:mood', 'meta:none', 'nonsense']))
        ->toBe(['post_title' => 'T', 'post_parent' => 2, 'featured_image' => 8, 'page_template' => 'wide.php', 'terms:category' => [3, 9], 'meta:mood' => ['a', 'b'], 'meta:none' => []]);
});

it('answers null for what does not exist', function (string $type, string $id): void {
    expect(ObjectState::read($type, $id, ['name']))->toBeNull();
})->with([
    ['post', '404'], ['term', '404'], ['term', 'category:gone'], ['menu', '404'], ['menu_item', '404'],
    ['menu_location', 'other-theme:primary'], ['unknown', '1'], ['option', 'never_set'],
]);

it('reads a term by id or by slug, a menu, a menu item and an option', function (): void {
    $this->site->term(1, 'category', 'News', 'news');
    $this->site->term(3, 'nav_menu', 'Main', 'main');
    $this->site->item(20, 3, ['classes' => ['a', '', 'b']]);
    $this->setOption('blogname', 'Site');

    expect(ObjectState::read('term', '1', ['name']))->toBe(['name' => 'News'])
        ->and(ObjectState::read('term', 'category:news', ['slug']))->toBe(['slug' => 'news'])
        ->and(ObjectState::read('menu', '3', ['name']))->toBe(['name' => 'Main'])
        ->and(ObjectState::read('menu_item', '20', ['classes', 'status']))->toBe(['classes' => 'a b', 'status' => 'publish'])
        ->and(ObjectState::read('option', 'blogname', ['value']))->toBe(['value' => 'Site']);
});

it('writes the earlier values of a post back', function (): void {
    $this->site->post(5, ['post_status' => 'trash']);

    $restored = ObjectState::restore('post', '5', [
        'post_type' => 'post', 'post_status' => 'draft', 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '0000-00-00 00:00:00',
        'page_template' => 'wide.php', 'featured_image' => 8, 'terms:category' => [1], 'meta:mood' => ['a', 'b'],
    ]);

    expect($restored)->toBeTrue()
        ->and($this->site->written())->toBe(['wp_untrash_post', 'update_post_meta', 'wp_update_post', 'set_post_thumbnail', 'wp_set_object_terms', 'delete_post_meta', 'add_post_meta', 'add_post_meta'])
        ->and($this->site->arguments('wp_update_post')[0])->toBe(['ID' => 5, 'post_status' => 'draft', 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '0000-00-00 00:00:00', 'edit_date' => true]);
});

it('removes a template and a featured image that were not there', function (): void {
    $this->site->post(5);

    ObjectState::restore('post', '5', ['page_template' => '', 'featured_image' => 0]);

    expect($this->site->written())->toBe(['delete_post_meta', 'delete_post_thumbnail']);
});

it('removes what a call created: to the bin when there is one', function (array $post, array $written): void {
    $this->site->post(5, $post);

    expect(ObjectState::restore('post', '5', null))->toBeTrue()
        ->and($this->site->written())->toBe($written);
})->with([
    'a post' => [[], ['wp_trash_post']],
    'a file' => [['post_type' => 'attachment'], ['wp_delete_attachment']],
    'a post already in the bin' => [['post_status' => 'trash'], []],
]);

it('says when WordPress refuses to put a post back', function (string $function, mixed $answer, ?array $before): void {
    $this->site->post(5, ['post_status' => 'trash']);
    $this->site->posts[5]->post_status = $before === null ? 'publish' : 'trash';
    $this->site->refuses[$function] = $answer;

    expect(ObjectState::restore('post', '5', $before))->toBeInstanceOf(WP_Error::class);
})->with([
    'removal' => ['wp_trash_post', false, null],
    'untrash' => ['wp_untrash_post', false, ['post_status' => 'draft']],
    'update' => ['wp_update_post', new WP_Error('no', 'no'), ['post_title' => 'x']],
    'terms' => ['wp_set_object_terms', new WP_Error('no', 'no'), ['terms:category' => [1]]],
]);

it('has nothing to remove when the object is already gone, and cannot put it back', function (string $type, string $id): void {
    expect(ObjectState::restore($type, $id, null))->toBeTrue()
        ->and($this->site->written())->toBe([]);

    if ($type !== 'menu') {
        expect(ObjectState::restore($type, $id, ['name' => 'x']))->toBeInstanceOf(WP_Error::class);
    }
})->with([['post', '404'], ['term', '404'], ['menu', '404'], ['menu_item', '404']]);

it('puts back or removes a term', function (): void {
    $this->site->term(1, 'category', 'News', 'news');

    expect(ObjectState::restore('term', '1', ['name' => 'Old', 'taxonomy' => 'category']))->toBeTrue()
        ->and(ObjectState::restore('term', 'category:news', null))->toBeTrue()
        ->and($this->site->written())->toBe(['wp_update_term', 'wp_delete_term'])
        ->and($this->site->arguments('wp_update_term'))->toBe([1, 'category', ['name' => 'Old']]);

    $this->site->refuses['wp_delete_term'] = 0;
    expect(ObjectState::restore('term', '1', null))->toBeInstanceOf(WP_Error::class);

    $this->site->refuses['wp_update_term'] = new WP_Error('no', 'no');
    expect(ObjectState::restore('term', '1', ['name' => 'x']))->toBeInstanceOf(WP_Error::class);
});

it('puts back an option, or removes one that was not there', function (): void {
    $this->setOption('blogname', 'Now');

    ObjectState::restore('option', 'blogname', ['value' => 'Then']);
    expect($this->optionValues['blogname'])->toBe('Then');

    ObjectState::restore('option', 'blogname', null);
    expect($this->optionValues)->not->toHaveKey('blogname');
});

it('removes a menu a call created, and changes none', function (): void {
    $this->site->term(3, 'nav_menu', 'Main', 'main');

    expect(ObjectState::restore('menu', '3', null))->toBeTrue()
        ->and(ObjectState::restore('menu', '3', ['name' => 'x']))->toBeInstanceOf(WP_Error::class);

    $this->site->refuses['wp_delete_nav_menu'] = false;
    expect(ObjectState::restore('menu', '3', null))->toBeInstanceOf(WP_Error::class);
});

it('saves a menu item as it was, position included', function (): void {
    $this->site->item(20, 3);

    expect(ObjectState::restore('menu_item', '20', ['title' => 'Old', 'position' => 0]))->toBeTrue()
        ->and($this->site->arguments('wp_update_nav_menu_item')[2])->toMatchArray(['menu-item-title' => 'Old', 'menu-item-url' => 'https://example.org/20'])
        ->and($this->site->arguments('wp_update_post')[0])->toBe(['ID' => 20, 'menu_order' => 0]);

    $this->site->refuses['wp_update_nav_menu_item'] = new WP_Error('no', 'no');
    expect(ObjectState::restore('menu_item', '20', ['title' => 'Old']))->toBeInstanceOf(WP_Error::class);
});

it('removes a menu item a call created, and says when it cannot', function (): void {
    $this->site->item(20, 3);

    expect(ObjectState::restore('menu_item', '20', null))->toBeTrue();

    $this->site->refuses['wp_delete_post'] = false;
    expect(ObjectState::restore('menu_item', '20', null))->toBeInstanceOf(WP_Error::class);

    $this->site->relations[20] = [];
    expect(ObjectState::restore('menu_item', '20', ['title' => 'x']))->toBeInstanceOf(WP_Error::class);
});

it('puts a menu location back, or empties it, for the active theme only', function (): void {
    $this->site->locations = ['primary' => 9];

    expect(ObjectState::restore('menu_location', 'acme:primary', ['menu_id' => 3]))->toBeTrue()
        ->and(ObjectState::restore('menu_location', 'acme:primary', ['menu_id' => 0]))->toBeTrue()
        ->and(array_column($this->site->calls, 1))->toBe([['nav_menu_locations', ['primary' => 3]], ['nav_menu_locations', []]])
        ->and(ObjectState::restore('menu_location', 'other:primary', ['menu_id' => 3]))->toBeInstanceOf(WP_Error::class)
        ->and(ObjectState::restore('unknown', '1', null))->toBeInstanceOf(WP_Error::class);
});

it('leaves a created term or menu in place once somebody else relies on it', function (): void {
    $this->site->term(1, 'category', 'News', 'news');
    $this->site->term(2, 'category', 'Child', 'child')->parent = 1;
    $this->site->term(3, 'nav_menu', 'Main', 'main');
    $this->site->term(4, 'post_tag', 'Tag', 'tag');
    $this->site->post(5);
    $this->site->relations[5]['post_tag'] = [4];
    $this->site->item(20, 3);

    expect(ObjectState::restore('term', '1', null))->toBeInstanceOf(WP_Error::class)
        ->and(ObjectState::restore('term', '4', null))->toBeInstanceOf(WP_Error::class)
        ->and(ObjectState::restore('menu', '3', null))->toBeInstanceOf(WP_Error::class)
        ->and($this->site->written())->toBe([]);

    $this->site->posts[5]->post_status = 'trash';

    expect(ObjectState::restore('term', '4', null))->toBeTrue();
});

it('builds a preview that can restore', function (): void {
    expect(Plan::preview(static fn (): array => []))->not->toBeNull();
});

it('reports no date for a draft that has none of its own', function (string $gmt, string $expected): void {
    $this->site->post(6, ['post_date' => '2026-12-30 08:00:00', 'post_date_gmt' => $gmt]);

    expect(ObjectState::read('post', '6', ['post_date', 'post_date_gmt']))->toBe(['post_date' => $expected, 'post_date_gmt' => $gmt]);
})->with([
    'never dated: WordPress redates it at every save' => ['0000-00-00 00:00:00', ''],
    'dated' => ['2026-12-30 07:00:00', '2026-12-30 08:00:00'],
]);
