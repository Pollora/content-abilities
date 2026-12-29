<?php

declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Changes\ObjectState;
use Pollora\ContentAbilities\Tests\Unit\Changes\FakeSite;

beforeEach(function (): void {
    Monkey\setUp();

    $this->site = FakeSite::start();
    $this->site->post(5);
    $this->templates = [];
    Functions\when('get_post_meta')->justReturn('default');
    Functions\when('update_post_meta')->alias(function (int $id, string $key, string $value): bool {
        $this->templates[] = $value;

        return true;
    });
    // As WordPress answers for a post whose stored template the theme lacks.
    $this->answers = function (mixed ...$answers): void {
        Functions\when('wp_update_post')->alias(static function () use (&$answers): mixed {
            return array_shift($answers);
        });
    };
});

afterEach(function (): void {
    Monkey\tearDown();
});

it('puts back a template the theme lacks after the columns', function (): void {
    ($this->answers)(new WP_Error('invalid_page_template', 'Invalid page template.'), 5);

    expect(ObjectState::restore('post', '5', ['post_title' => 'Old', 'page_template' => 'gone.php']))->toBeTrue()
        ->and(end($this->templates))->toBe('gone.php');
});

it('leaves the current template when the columns cannot be saved', function (): void {
    ($this->answers)(new WP_Error('invalid_page_template', 'Invalid page template.'), new WP_Error('db_update_error', 'Refused.'));

    expect(ObjectState::restore('post', '5', ['post_title' => 'Old', 'page_template' => 'gone.php']))->toBeInstanceOf(WP_Error::class)
        ->and(end($this->templates))->toBe('default');
});
