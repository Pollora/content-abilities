<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress\Changes;

use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Failure;
use Pollora\ContentAbilities\Adapter\Out\WordPress\PostTypes;
use Pollora\ContentAbilities\Adapter\Out\WordPress\PostWrite;
use WP_Error;

/**
 * What the post abilities would change. Nothing here writes.
 */
final class PostPreviews
{
    private function __construct() {}

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function createPost(Input $input): array|WP_Error
    {
        $postType = $input->string('post_type', 'post');

        if (! PostTypes::isAddressable($postType)) {
            return PostTypes::notAddressable($postType);
        }

        $categories = PostWrite::preflight($input, $postType, $input->string('post_status', 'draft'), null, null);

        if ($categories instanceof WP_Error) {
            return $categories;
        }

        $data = PostWrite::creation($input, $postType) + [
            'post_name' => '',
            'post_date' => '',
            'post_date_gmt' => '',
            'post_parent' => 0,
            'menu_order' => 0,
        ];

        return [
            ...self::newTags($input),
            Plan::creation(ObjectState::POST, $data + self::extras($input, $categories)),
        ];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function updatePost(Input $input): array|WP_Error
    {
        $postId = $input->id('id');
        $existing = get_post($postId);

        if (! $existing instanceof \WP_Post) {
            return Failure::notFound('post', $postId);
        }

        $categories = PostWrite::preflight(
            $input,
            $existing->post_type,
            $input->has('post_status') ? $input->string('post_status') : null,
            $existing->post_status,
            $postId,
        );

        if ($categories instanceof WP_Error) {
            return $categories;
        }

        $after = PostWrite::update($input, $postId);
        unset($after['ID']);

        // A change of status can give the post its slug and its date.
        if (isset($after['post_status'])) {
            $after += ObjectState::read(ObjectState::POST, (string) $postId, ['post_name', 'post_date', 'post_date_gmt']) ?? [];
        }

        return [
            ...self::newTags($input),
            Plan::update(ObjectState::POST, $postId, $after + self::extras($input, $categories)),
        ];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function deletePost(Input $input): array|WP_Error
    {
        $postId = $input->id('id');
        $post = get_post($postId);

        if (! $post instanceof \WP_Post) {
            return Failure::notFound('post', $postId);
        }

        // Without a bin, wp_trash_post() deletes for good.
        if ($input->boolean('force') || ! defined('EMPTY_TRASH_DAYS') || ! EMPTY_TRASH_DAYS) {
            return [Plan::removal(ObjectState::POST, $postId, ObjectState::POST_COLUMNS)];
        }

        if ($post->post_status === 'trash') {
            return Failure::invalid(sprintf('Post %d is already in the bin.', $postId));
        }

        $after = [
            'post_status' => 'trash',
            'post_name' => $post->post_name.'__trashed',
        ];

        // The bin dates a post that had no date: kept here, so that taking it out can undo that too.
        if (ObjectState::isFloating($post)) {
            $after += ['post_date' => '', 'post_date_gmt' => $post->post_date_gmt];
        }

        return [Plan::update(ObjectState::POST, $postId, $after)];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function setPostTerms(Input $input): array|WP_Error
    {
        $postId = $input->id('post_id');
        $taxonomy = $input->string('taxonomy', 'category');

        if (! get_post($postId) instanceof \WP_Post) {
            return Failure::notFound('post', $postId);
        }

        if ($taxonomy === '' || ! taxonomy_exists($taxonomy)) {
            return Failure::invalid(sprintf(
                'Unknown taxonomy "%s". Call get-taxonomies to see what this site registers.',
                $taxonomy,
            ));
        }

        $denied = PostWrite::requireTermCapability($taxonomy, 'assign_terms', sprintf('assign terms of the "%s" taxonomy', $taxonomy));

        if ($denied instanceof WP_Error) {
            return $denied;
        }

        ['ids' => $ids, 'missing' => $missing] = PostWrite::findTermSlugs($input->stringList('terms'), $taxonomy);
        $changes = [];

        if ($missing !== []) {
            if (! $input->boolean('create_missing')) {
                return PostWrite::unknownTerms($taxonomy, $missing);
            }

            $denied = PostWrite::requireTermCapability($taxonomy, 'edit_terms', sprintf('create terms in the "%s" taxonomy', $taxonomy));

            if ($denied instanceof WP_Error) {
                return $denied;
            }

            foreach (array_unique($missing) as $slug) {
                $changes[] = self::newTerm($taxonomy, $slug);
            }
        }

        $field = 'terms:'.$taxonomy;
        $current = ObjectState::read(ObjectState::POST, (string) $postId, [$field])[$field] ?? [];
        $after = $input->boolean('append', true) ? array_values(array_unique([...(array) $current, ...$ids])) : $ids;
        sort($after);
        $changes[] = Plan::update(ObjectState::POST, $postId, [$field => $after]);

        return $changes;
    }

    /**
     * A term the call makes on the way, addressed by the slug it will have.
     *
     * @return array<string, mixed>
     */
    private static function newTerm(string $taxonomy, string $name): array
    {
        $slug = sanitize_title($name);

        return Plan::creation(ObjectState::TERM, ['name' => $name, 'slug' => $slug, 'taxonomy' => $taxonomy], $taxonomy.':'.$slug);
    }

    /**
     * @return list<array<string, mixed>> The tags that do not exist yet, which the write creates.
     */
    private static function newTags(Input $input): array
    {
        $changes = [];

        foreach ($input->filled('tags') ? array_unique($input->stringList('tags')) : [] as $name) {
            if (! term_exists(wp_slash($name), 'post_tag')) {
                $changes[] = self::newTerm('post_tag', $name);
            }
        }

        return $changes;
    }

    /**
     * The fields written besides the columns, under the conditions the ability writes them.
     *
     * @param  list<int>|null  $categories
     * @return array<string, mixed>
     */
    private static function extras(Input $input, ?array $categories): array
    {
        $fields = [];

        if ($input->filled('page_template')) {
            $fields['page_template'] = sanitize_text_field($input->string('page_template'));
        }

        if ($input->has('featured_image')) {
            $fields['featured_image'] = $input->id('featured_image');
        }

        if ($categories !== null) {
            sort($categories);
            $fields['terms:category'] = $categories;
        }

        // Which ids the names end up with is read back afterwards.
        if ($input->filled('tags')) {
            $fields['terms:post_tag'] = $input->stringList('tags');
        }

        foreach ($input->map('meta') as $key => $value) {
            $fields['meta:'.$key] = [$value];
        }

        return $fields;
    }
}
