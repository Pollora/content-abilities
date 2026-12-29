<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Adapter\Out\WordPress\Changes;

use Pollora\Abilities\Domain\Model\Input;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Failure;
use WP_Error;

/**
 * What the term abilities would change. Nothing here writes.
 */
final class TermPreviews
{
    private function __construct() {}

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function createTerm(Input $input): array|WP_Error
    {
        $taxonomy = $input->string('taxonomy', 'category');

        if ($taxonomy === '' || ! taxonomy_exists($taxonomy)) {
            return Failure::invalid(sprintf(
                'Unknown taxonomy "%s". Call get-taxonomies to see what this site registers.',
                $taxonomy,
            ));
        }

        $name = $input->string('name');

        // The slug WordPress settles on may differ: it is read back afterwards.
        return [Plan::creation(ObjectState::TERM, [
            'name' => $name,
            'slug' => sanitize_title($input->filled('slug') ? $input->string('slug') : $name),
            'taxonomy' => $taxonomy,
            'description' => $input->string('description'),
            'parent' => $input->id('parent'),
        ])];
    }

    /**
     * @return list<array<string, mixed>>|WP_Error
     */
    public static function deleteTerm(Input $input): array|WP_Error
    {
        $termId = $input->id('id');
        $taxonomy = $input->string('taxonomy', 'category');

        if ($taxonomy === '' || ! get_term($termId, $taxonomy) instanceof \WP_Term) {
            return Failure::notFound('term', $termId);
        }

        if ($termId === (int) get_option('default_'.$taxonomy, 0)) {
            return Failure::invalid(sprintf('Term %d is the default term of its taxonomy and cannot be deleted.', $termId));
        }

        return [Plan::removal(ObjectState::TERM, $termId, ['name', 'slug', 'taxonomy', 'description', 'parent'])];
    }
}
