<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress\Changes;

use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Failure;
use WP_Error;

/**
 * What the media abilities would change. Nothing here writes, and nothing is downloaded.
 */
final class MediaPreviews
{
    private const array COLUMNS = ['title' => 'post_title', 'caption' => 'post_excerpt', 'description' => 'post_content'];

    private function __construct() {}

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function setFeaturedImage(Input $input): array|WP_Error
    {
        $postId = $input->id('post_id');
        $attachmentId = $input->id('attachment_id');

        if (! get_post($postId) instanceof \WP_Post) {
            return Failure::notFound('post', $postId);
        }

        if ($attachmentId !== 0 && ! wp_attachment_is_image($attachmentId)) {
            return Failure::invalid(sprintf('Attachment %d is not an image and cannot be used as a featured image.', $attachmentId));
        }

        return [Plan::update(ObjectState::POST, $postId, ['featured_image' => $attachmentId])];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function uploadFromUrl(Input $input): array|WP_Error
    {
        $url = $input->string('url');

        if (! wp_http_validate_url($url)) {
            return Failure::invalid(sprintf('The URL "%s" is not a valid, publicly reachable http or https address.', $url));
        }

        $fileName = basename((string) wp_parse_url($url, PHP_URL_PATH));

        if (wp_check_filetype($fileName)['type'] === false) {
            return Failure::invalid(sprintf(
                'WordPress does not accept uploads of type "%s" on this site.',
                pathinfo($fileName, PATHINFO_EXTENSION) ?: 'unknown',
            ));
        }

        $after = [
            'post_type' => 'attachment',
            'post_title' => $input->filled('title') ? $input->string('title') : pathinfo($fileName, PATHINFO_FILENAME),
            'post_excerpt' => $input->string('caption'),
            'post_content' => $input->string('description'),
            'post_parent' => $input->id('post_id'),
        ];

        if ($input->filled('alt_text')) {
            $after['meta:_wp_attachment_image_alt'] = [sanitize_text_field($input->string('alt_text'))];
        }

        return [Plan::creation(ObjectState::POST, $after)];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function updateMedia(Input $input): array|WP_Error
    {
        $attachmentId = $input->id('id');

        if (get_post_type($attachmentId) !== 'attachment') {
            return Failure::notFound('attachment', $attachmentId);
        }

        $after = [];

        foreach (self::COLUMNS as $key => $column) {
            if ($input->has($key)) {
                $after[$column] = $input->string($key);
            }
        }

        if ($input->has('alt_text')) {
            $after['meta:_wp_attachment_image_alt'] = [sanitize_text_field($input->string('alt_text'))];
        }

        return [Plan::update(ObjectState::POST, $attachmentId, $after)];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function deleteMedia(Input $input): array|WP_Error
    {
        $attachmentId = $input->id('id');

        if (get_post_type($attachmentId) !== 'attachment') {
            return Failure::notFound('attachment', $attachmentId);
        }

        return [Plan::removal(ObjectState::POST, $attachmentId, [...ObjectState::POST_COLUMNS, 'meta:_wp_attached_file', 'meta:_wp_attachment_image_alt'])];
    }
}
