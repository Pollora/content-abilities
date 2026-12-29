<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress;

use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Formatting\PostMeta;

/**
 * What a post write is made of and refused for, shared by the ability and by the
 * preview of what it would change, so that the two cannot disagree.
 */
final class PostWrite
{
    private function __construct() {}

    /**
     * The arguments of `wp_insert_post()`.
     *
     * @return array<string, mixed>
     */
    public static function creation(Input $input, string $postType): array
    {
        $data = [
            'post_title' => $input->string('title'),
            'post_content' => $input->string('content'),
            'post_excerpt' => $input->string('excerpt'),
            'post_type' => $postType,
            'post_status' => $input->string('post_status', 'draft'),
        ];

        if ($input->filled('date')) {
            $data['post_date'] = $input->string('date');
        }

        return $data + self::placement($input);
    }

    /**
     * The arguments of `wp_update_post()`. Each field is copied only when the caller
     * mentioned it: a partial update must not blank the fields it says nothing about.
     *
     * @return array<string, mixed>
     */
    public static function update(Input $input, int $postId): array
    {
        $data = ['ID' => $postId];
        $map = [
            'title' => 'post_title',
            'content' => 'post_content',
            'excerpt' => 'post_excerpt',
            'post_status' => 'post_status',
        ];

        foreach ($map as $key => $column) {
            if ($input->has($key)) {
                $data[$column] = $input->string($key);
            }
        }

        return $data + self::placement($input);
    }

    /**
     * Which of the slugs are terms of the taxonomy, without creating any.
     *
     * @param  list<string>  $slugs
     * @param  non-empty-string  $taxonomy
     * @return array{ids: list<int>, missing: list<string>}
     */
    public static function findTermSlugs(array $slugs, string $taxonomy): array
    {
        $ids = [];
        $missing = [];

        foreach ($slugs as $slug) {
            $term = get_term_by('slug', $slug, $taxonomy);

            if ($term instanceof \WP_Term) {
                $ids[] = $term->term_id;
            } else {
                $missing[] = $slug;
            }
        }

        return ['ids' => $ids, 'missing' => $missing];
    }

    /**
     * Check everything a write could be refused for, before anything is written.
     *
     * Runs ahead of `wp_insert_post()` and `wp_update_post()` so that a refusal
     * never leaves a half-written post behind: WordPress itself checks neither
     * the publish capability nor the term capabilities on those functions.
     *
     * @param  Input  $input  The ability input.
     * @param  string  $postType  Type of the post being written.
     * @param  string|null  $status  Status the caller asked for, null when not changing it.
     * @param  string|null  $currentStatus  Status the post has now, null for a new post.
     * @param  int|null  $postId  The post being updated, null for a new post.
     * @return list<int>|null|\WP_Error The category IDs to assign (null when none were asked for), or the refusal.
     */
    public static function preflight(Input $input, string $postType, ?string $status, ?string $currentStatus, ?int $postId): array|\WP_Error|null
    {
        if (in_array($status, ['publish', 'future', 'private'], true) && $status !== $currentStatus) {
            $object = get_post_type_object($postType);

            if (! $object instanceof \WP_Post_Type || ! current_user_can($object->cap->publish_posts)) {
                return Failure::forbidden(sprintf(
                    'give a "%s" the status "%s": that takes the capability to publish this post type',
                    $postType,
                    $status,
                ));
            }
        }

        if ($input->filled('page_template')) {
            $template = sanitize_text_field($input->string('page_template'));
            $post = $postId === null ? null : get_post($postId);

            // Saved unchecked, a template the theme lacks makes every later update fail.
            if ($template !== 'default' && ! isset(wp_get_theme()->get_page_templates($post, $postType)[$template])) {
                return Failure::invalid(sprintf('The active theme has no page template "%s" for the post type "%s". Pass "default" to use none.', $template, $postType));
            }
        }

        // Meta is validated here, ahead of the write, so that a refused field
        // does not leave a post saved with the rest of the request applied.
        $metaChecked = PostMeta::check($postType, $input->map('meta'), $postId);

        if ($metaChecked instanceof \WP_Error) {
            return $metaChecked;
        }

        $categories = null;

        // `has()` rather than `filled()`: an empty list on an update means
        // "remove every category". On creation it carries no instruction, and
        // the default category WordPress just assigned is left alone.
        if ($input->filled('categories') || ($postId !== null && $input->has('categories'))) {
            $denied = self::requireTermCapability('category', 'assign_terms', 'assign categories');

            if ($denied instanceof \WP_Error) {
                return $denied;
            }

            ['ids' => $categories, 'missing' => $missing] = self::findTermSlugs($input->stringList('categories'), 'category');

            if ($missing !== []) {
                return self::unknownTerms('category', $missing);
            }
        }

        if ($input->filled('tags')) {
            $denied = self::requireTermCapability('post_tag', 'assign_terms', 'assign tags');

            if ($denied instanceof \WP_Error) {
                return $denied;
            }

            foreach ($input->stringList('tags') as $name) {
                if (! term_exists(wp_slash($name), 'post_tag')) {
                    $denied = self::requireTermCapability('post_tag', 'edit_terms', 'create tags');

                    if ($denied instanceof \WP_Error) {
                        return $denied;
                    }

                    break;
                }
            }
        }

        return $categories;
    }

    /**
     * Refuse unless the current user holds one of a taxonomy's capabilities.
     *
     * @param  string  $taxonomy  Taxonomy slug.
     * @param  string  $capability  Key of the taxonomy's `cap` object, such as `assign_terms` or `edit_terms`.
     * @param  string  $action  What is being attempted, phrased as an infinitive without "to".
     * @return \WP_Error|null The refusal, null when allowed.
     */
    public static function requireTermCapability(string $taxonomy, string $capability, string $action): ?\WP_Error
    {
        $object = get_taxonomy($taxonomy);

        if (! $object instanceof \WP_Taxonomy) {
            return Failure::invalid(sprintf(
                'Unknown taxonomy "%s". Call get-taxonomies to see what this site registers.',
                $taxonomy,
            ));
        }

        return current_user_can($object->cap->{$capability}) ? null : Failure::forbidden($action);
    }

    /**
     * @param  list<string>  $slugs
     */
    public static function unknownTerms(string $taxonomy, array $slugs): \WP_Error
    {
        return Failure::invalid(sprintf(
            'No term in "%s" matches these slugs: %s. Call get-terms to list them, or pass create_missing=true.',
            $taxonomy,
            implode(', ', $slugs),
        ));
    }

    /**
     * @return array<string, mixed> The slug, the template, the parent and the position, when asked for.
     */
    private static function placement(Input $input): array
    {
        $data = [];

        if ($input->filled('slug')) {
            $data['post_name'] = sanitize_title($input->string('slug'));
        }

        // Given to WordPress too: it refuses to save a post whose stored template the
        // theme lacks, so a new one has to come with the write that replaces it.
        if ($input->filled('page_template')) {
            $data['page_template'] = sanitize_text_field($input->string('page_template'));
        }

        if ($input->has('parent')) {
            $data['post_parent'] = $input->id('parent');
        }

        if ($input->has('menu_order')) {
            $data['menu_order'] = $input->integer('menu_order');
        }

        return $data;
    }
}
