<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\ContentGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\MediaGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\NavigationGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\SiteGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\TaxonomyGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\UserGroup;
use Pollora\ContentAbilities\Domain\Contracts\AbilityGroup;
use Pollora\ContentAbilities\Tests\Unit\Abilities\AbilityHarness as H;

beforeEach(function (): void {
    WP_Query::reset();
    H::actAs([]);
    H::addressable(['post', 'page', 'book', 'attachment']);
    H::taxonomies(['category', 'post_tag', 'genre']);
    H::stubPostFormatting();
    H::posts();
    Functions\when('get_taxonomy')->alias(static fn (string $name): WP_Taxonomy|false => in_array($name, ['category', 'post_tag', 'genre'], true)
        ? new WP_Taxonomy($name, $name)
        : false);
});

/**
 * What a group tells a client about its abilities, closures aside.
 */
function catalogDescribe(AbilityGroup $group): string
{
    $catalog = [
        'key' => $group->key(),
        'label' => $group->label(),
        'description' => $group->description(),
        'abilities' => array_map(static fn ($definition): array => [
            'slug' => $definition->slug,
            'label' => $definition->label,
            'description' => $definition->description,
            'category' => $definition->category->name,
            'behaviour' => $definition->behaviour->name,
            'readOnly' => $definition->isReadOnly(),
            'inputSchema' => $definition->inputSchema,
        ], $group->definitions()),
    ];

    return (string) json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
}

describe('what each group tells a client', function (): void {
    it('pins the name, the wording, the schema and the behaviour of every ability', function (): void {
        $groups = [
            'content' => new ContentGroup,
            'media' => new MediaGroup,
            'navigation' => new NavigationGroup,
            'site' => new SiteGroup,
            'taxonomy' => new TaxonomyGroup,
            'user' => new UserGroup,
        ];

        foreach ($groups as $name => $group) {
            assertGolden('catalog-'.$name, catalogDescribe($group));
        }
    });
});
