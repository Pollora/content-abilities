<?php

declare(strict_types=1);

use Brain\Monkey\Filters;
use Pollora\Abilities\Domain\Model\NamespacedExposure;
use Pollora\ContentAbilities\ContentAbilities;
use Pollora\ContentAbilities\Domain\Contracts\AbilityGroup;
use Pollora\ContentAbilities\Domain\Model\AbilityCategory;
use Pollora\ContentAbilities\Domain\Model\AbilityDefinition;

require_once __DIR__.'/../Fixtures/abcore-helpers.php';

/** A group of a site's own, with an ability of each kind. */
function untrustedOwnGroup(): AbilityGroup
{
    return new class implements AbilityGroup
    {
        public function key(): string
        {
            return 'own';
        }

        public function label(): string
        {
            return 'Own';
        }

        public function description(): string
        {
            return 'Own group';
        }

        public function definitions(): array
        {
            $schema = ['type' => 'object', 'properties' => []];
            $noop = static fn (): bool => true;

            return [
                AbilityDefinition::reading('get-reviews', 'Reviews', 'Reads reviews.', AbilityCategory::Content, $schema, $noop, $noop, untrusted: true),
                AbilityDefinition::writing('answer-review', 'Answer', 'Answers a review.', AbilityCategory::Content, $schema, $noop, $noop, untrusted: true),
                AbilityDefinition::reading('get-settings', 'Settings', 'Reads settings.', AbilityCategory::Site, $schema, $noop, $noop),
            ];
        }
    };
}

afterEach(function (): void {
    unset($GLOBALS['abcore_categories']);
});

it('says of every ability whether what it returns may be written by others', function (): void {
    $api = abcoreAbilitiesApi();

    (new ContentAbilities(new NamespacedExposure('acme'), ['content', 'taxonomy', 'media', 'navigation', 'users', 'site']))
        ->registerAbilities();

    $declared = [];

    foreach ($api->getArrayCopy() as $name => $arguments) {
        $declared[substr($name, strlen('acme/'))] = $arguments['meta']['untrusted'] ?? false;
    }

    // A new ability has to be listed here, one way or the other.
    expect($declared)->toEqual([
        'get-posts' => true,
        'get-post' => true,
        'get-pages' => true,
        'create-post' => false,
        'update-post' => true,
        'delete-post' => false,
        'set-post-terms' => true,
        'get-taxonomies' => false,
        'get-terms' => true,
        'create-term' => false,
        'delete-term' => false,
        'get-media' => true,
        'upload-media-from-url' => true,
        'update-media' => true,
        'set-featured-image' => false,
        'delete-media' => false,
        'get-menus' => false,
        'get-menu-items' => true,
        'get-menu-locations' => false,
        'create-menu' => false,
        'add-menu-item' => false,
        'update-menu-item' => false,
        'delete-menu-item' => false,
        'assign-menu-location' => false,
        'get-users' => true,
        'get-user' => true,
        'get-site-info' => false,
        'get-post-types' => false,
        'update-option' => false,
    ]);
});

it('publishes the flag of a group of your own, and no key at all without it', function (): void {
    $api = abcoreAbilitiesApi();
    Filters\expectApplied(ContentAbilities::GROUPS_FILTER)->andReturn([untrustedOwnGroup()]);

    (new ContentAbilities(new NamespacedExposure('acme'), ['own']))->registerAbilities();

    expect($api['acme/get-reviews']['meta'])->toMatchArray(['untrusted' => true, 'mcp' => ['public' => true, 'type' => 'tool']])
        ->and($api['acme/answer-review']['meta']['untrusted'])->toBeTrue()
        ->and($api['acme/get-settings']['meta'])->not->toHaveKey('untrusted');
});
