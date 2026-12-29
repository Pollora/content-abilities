<?php

declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\PostWrite;

beforeEach(function (): void {
    Monkey\setUp();

    Functions\when('sanitize_text_field')->returnArg(1);
    Functions\when('wp_get_theme')->justReturn(new class
    {
        /** @return array<string, string> */
        public function get_page_templates(mixed $post, string $postType): array
        {
            return $postType === 'page' ? ['wide.php' => 'Wide'] : [];
        }
    });
});

afterEach(function (): void {
    Monkey\tearDown();
});

it('refuses a page template the theme lacks for the post type', function (string $template, string $postType): void {
    Functions\when('get_post_type_object')->justReturn(null);
    Functions\when('get_registered_meta_keys')->justReturn([]);

    $refusal = PostWrite::preflight(Input::wrap(['page_template' => $template]), $postType, null, null, null);

    expect($refusal)->toBeInstanceOf(WP_Error::class)
        ->and($refusal->get_error_message())->toContain($template);
})->with([
    'unknown' => ['gone.php', 'page'],
    'of another type' => ['wide.php', 'post'],
]);

it('hands the template to WordPress with the write, so that a stale one can be replaced', function (): void {
    expect(PostWrite::update(Input::wrap(['page_template' => 'default']), 7))->toBe(['ID' => 7, 'page_template' => 'default']);
});
