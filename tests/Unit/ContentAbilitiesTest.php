<?php

declare(strict_types=1);

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Pollora\Abilities\Domain\Model\Input;
use Pollora\Abilities\Domain\Model\NamespacedExposure;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\SiteGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\UserGroup;
use Pollora\ContentAbilities\ContentAbilities;
use Pollora\ContentAbilities\Domain\Contracts\AbilityGroup;
use Pollora\ContentAbilities\Domain\Model\AbilityCategory;
use Pollora\ContentAbilities\Domain\Model\AbilityDefinition;

require_once __DIR__.'/../Fixtures/abcore-helpers.php';

/**
 * A group publishing one reading and one writing ability, with spy permissions.
 *
 * @param  list<string>  $log  Receives the slug of every permission check that ran.
 */
function abcoreSpyGroup(array &$log, string $key = 'spy'): AbilityGroup
{
    return new class($log, $key) implements AbilityGroup
    {
        /** @param list<string> $log */
        public function __construct(private array &$log, private string $key) {}

        public function key(): string
        {
            return $this->key;
        }

        public function label(): string
        {
            return 'Spy';
        }

        public function description(): string
        {
            return 'Spy group';
        }

        public function definitions(): array
        {
            $log = &$this->log;
            $prefix = $this->key === 'spy' ? '' : $this->key.'-';

            return [
                AbilityDefinition::reading(
                    $prefix.'peek',
                    'Peek',
                    'Reads something.',
                    AbilityCategory::Content,
                    ['type' => 'object', 'properties' => []],
                    static fn (): string => 'peeked',
                    static function (Input $input) use (&$log): bool {
                        $log[] = 'peek';

                        return true;
                    },
                ),
                AbilityDefinition::writing(
                    $prefix.'poke',
                    'Poke',
                    'Changes something.',
                    AbilityCategory::Content,
                    ['type' => 'object', 'properties' => []],
                    static fn (): string => 'poked',
                    static function (Input $input) use (&$log): bool {
                        $log[] = 'poke:'.$input->id('id');

                        return $input->id('id') === 7;
                    },
                ),
            ];
        }
    };
}

/**
 * Publish the abilities of the given groups.
 *
 * @param  list<AbilityGroup>  $available
 * @param  list<string>  $enabled
 * @return array{ArrayObject<string, array<string, mixed>>, list<string>} What WordPress received, and what the publisher reports.
 */
function publishGroups(array $available, array $enabled, ?NamespacedExposure $policy = null): array
{
    $api = abcoreAbilitiesApi();
    Filters\expectApplied(ContentAbilities::GROUPS_FILTER)->andReturn($available);

    $content = new ContentAbilities($policy ?? new NamespacedExposure('wp-mcp'), $enabled);
    $content->registerAbilities();

    return [$api, $content->published()];
}

function content(): ContentAbilities
{
    return new ContentAbilities(new NamespacedExposure('acme'));
}

afterEach(function (): void {
    unset($GLOBALS['abcore_categories']);
});

describe('hooking', function (): void {
    it('loads translations on init and registers on the Abilities API hooks', function (): void {
        $hooks = [];
        Functions\when('add_action')->alias(static function (string $hook, callable $callback) use (&$hooks): bool {
            $hooks[] = $hook;

            return true;
        });

        content()->register();

        expect($hooks)->toBe(['init', 'wp_abilities_api_categories_init', 'wp_abilities_api_init']);
    });

    it('loads the translation file it ships for the current locale', function (): void {
        $loaded = null;
        Functions\when('determine_locale')->justReturn('fr_FR');
        Functions\when('load_textdomain')->alias(static function (string $domain, string $file) use (&$loaded): bool {
            $loaded = [$domain, $file];

            return true;
        });

        content()->loadTranslations();

        expect($loaded[0])->toBe('pollora-content-abilities')
            ->and(is_file($loaded[1]))->toBeTrue();
    });
});

describe('the available groups', function (): void {
    it('lists the six built-in groups in display order', function (): void {
        $keys = array_map(static fn (AbilityGroup $g): string => $g->key(), ContentAbilities::availableGroups());

        expect($keys)->toBe(['content', 'taxonomy', 'media', 'navigation', 'users', 'site']);
    });

    it('lets a filter add a group and drops anything that is not one', function (): void {
        $log = [];
        Filters\expectApplied(ContentAbilities::GROUPS_FILTER)
            ->andReturn([abcoreSpyGroup($log), 'not a group', new stdClass]);

        $keys = array_map(static fn (AbilityGroup $g): string => $g->key(), ContentAbilities::availableGroups());

        expect($keys)->toBe(['spy']);
    });

    it('leaves user listing off unless asked', function (): void {
        expect(ContentAbilities::DEFAULT_GROUPS)
            ->toBe(['content', 'taxonomy', 'media', 'navigation', 'site'])
            ->not->toContain(UserGroup::KEY);
    });
});

describe('publishing abilities', function (): void {
    it('names abilities and categories as the policy says, and reports them', function (): void {
        $log = [];
        [$api, $published] = publishGroups([abcoreSpyGroup($log)], ['spy'], new NamespacedExposure('acme'));

        expect(array_keys($api->getArrayCopy()))->toBe(['acme/peek', 'acme/poke'])
            ->and($api['acme/peek']['category'])->toBe('acme-content')
            ->and($published)->toBe(['acme/peek', 'acme/poke']);
    });

    it('publishes the definition, public for the MCP adapter and exposed through REST', function (): void {
        $log = [];
        [$api] = publishGroups([abcoreSpyGroup($log)], ['spy']);

        expect($api['wp-mcp/poke'])->toMatchArray(['label' => 'Poke', 'description' => 'Changes something.'])
            ->and($api['wp-mcp/poke']['input_schema'])->toMatchArray(['type' => 'object', 'properties' => []])
            ->and($api['wp-mcp/poke']['meta'])->toMatchArray([
                'show_in_rest' => true,
                'mcp' => ['public' => true, 'type' => 'tool'],
            ]);
    });

    it('skips groups that are not enabled', function (): void {
        $log = [];
        [$api] = publishGroups([abcoreSpyGroup($log, 'spy'), abcoreSpyGroup($log, 'other')], ['other']);

        expect(array_keys($api->getArrayCopy()))->toBe(['wp-mcp/other-peek', 'wp-mcp/other-poke']);
    });

    it('publishes no writing ability on a read-only site', function (): void {
        $log = [];
        [$api] = publishGroups(
            [abcoreSpyGroup($log), new SiteGroup],
            ['spy', 'site'],
            new NamespacedExposure('wp-mcp', readOnly: true),
        );

        expect(array_keys($api->getArrayCopy()))->toBe(['wp-mcp/peek', 'wp-mcp/get-site-info', 'wp-mcp/get-post-types']);
    });

    it('publishes the users abilities only when the group is switched on', function (): void {
        [$api] = publishGroups([new SiteGroup, new UserGroup], ['site']);
        expect($api->getArrayCopy())->toHaveKey('wp-mcp/update-option')->not->toHaveKey('wp-mcp/get-users');

        [$api] = publishGroups([new UserGroup], ['users']);
        expect(array_keys($api->getArrayCopy()))->toBe(['wp-mcp/get-users', 'wp-mcp/get-user']);
    });
});

describe('the permission gate', function (): void {
    it('runs the definition permission and body with the wrapped input', function (): void {
        $log = [];
        [$api] = publishGroups([abcoreSpyGroup($log)], ['spy']);

        expect($api['wp-mcp/poke']['permission_callback'](['id' => 7]))->toBeTrue()
            ->and($api['wp-mcp/poke']['permission_callback'](['id' => 8]))->toBeFalse()
            ->and($api['wp-mcp/peek']['execute_callback'](null))->toBe('peeked')
            ->and($log)->toBe(['poke:7', 'poke:8']);
    });

    it('asks the write gate before a write, and not before a read', function (): void {
        $log = [];
        $refusal = new WP_Error('nope', 'Read only token.');
        [$api] = publishGroups([abcoreSpyGroup($log)], ['spy'], new NamespacedExposure('wp-mcp', writeGate: static fn () => $refusal));

        expect($api['wp-mcp/poke']['permission_callback'](['id' => 7]))->toBe($refusal)
            ->and($api['wp-mcp/peek']['permission_callback']([]))->toBeTrue()
            ->and($log)->toBe(['peek']);
    });
});

describe('categories', function (): void {
    it('registers one namespaced, labelled category per case', function (): void {
        abcoreAbilitiesApi();

        content()->registerCategories();

        $registered = $GLOBALS['abcore_categories']->getArrayCopy();

        expect(array_keys($registered))->toBe([
            'acme-content', 'acme-taxonomy', 'acme-media', 'acme-navigation', 'acme-users', 'acme-site',
        ])->and(array_unique(array_column($registered, 'label')))->toHaveCount(count(AbilityCategory::cases()))
            ->and(array_unique(array_column($registered, 'description')))->toHaveCount(count(AbilityCategory::cases()))
            ->and($registered['acme-users']['description'])->toBe('Read user accounts.');
    });

    it('leaves a category another plugin already registered alone', function (): void {
        abcoreAbilitiesApi();
        $GLOBALS['abcore_categories']['acme-site'] = ['label' => 'Theirs'];

        content()->registerCategories();

        expect($GLOBALS['abcore_categories']['acme-site'])->toBe(['label' => 'Theirs'])
            ->and($GLOBALS['abcore_categories'])->toHaveCount(6);
    });
});
