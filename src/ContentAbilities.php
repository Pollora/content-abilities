<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities;

use Pollora\Abilities\Adapter\Out\WordPress\WordPressAbilityCategoryRegistrar;
use Pollora\Abilities\Adapter\Out\WordPress\WordPressAbilityRegistrar;
use Pollora\Abilities\Application\Service\RegisterAbilityService;
use Pollora\Abilities\Domain\Contracts\ExposurePolicy;
use Pollora\Abilities\Domain\Model\Ability;
use Pollora\Abilities\Domain\Model\AbilityCategory as RegisteredCategory;
use Pollora\Abilities\Domain\Model\Preview;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\ContentGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\MediaGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\NavigationGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\SiteGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\TaxonomyGroup;
use Pollora\ContentAbilities\Adapter\Out\WordPress\Group\UserGroup;
use Pollora\ContentAbilities\Domain\Contracts\AbilityGroup;
use Pollora\ContentAbilities\Domain\Model\AbilityCategory;
use Pollora\ContentAbilities\Domain\Model\AbilityDefinition;

/**
 * Publishes the content abilities on a WordPress site.
 *
 * The one entry point, callable from a mu-plugin:
 *
 *     (new ContentAbilities(new NamespacedExposure('acme', readOnly: true)))->register();
 */
final class ContentAbilities
{
    public const string TEXT_DOMAIN = 'pollora-content-abilities';

    /**
     * Filter through which third parties add or remove ability groups.
     */
    public const string GROUPS_FILTER = 'pollora/content_abilities/groups';

    /**
     * Groups published unless the application says otherwise. Listing users is
     * left out: it exposes login names and roles that most integrations never need.
     *
     * @var list<string>
     */
    public const array DEFAULT_GROUPS = [
        ContentGroup::KEY,
        TaxonomyGroup::KEY,
        MediaGroup::KEY,
        NavigationGroup::KEY,
        SiteGroup::KEY,
    ];

    /**
     * @var list<string>
     */
    private array $published = [];

    private readonly RegisterAbilityService $service;

    /**
     * @param  ExposurePolicy  $policy  Namespace, read-only mode and write gate.
     * @param  list<string>  $groups  Keys of the groups to publish.
     */
    public function __construct(
        private readonly ExposurePolicy $policy,
        private readonly array $groups = self::DEFAULT_GROUPS,
    ) {
        $this->service = new RegisterAbilityService(
            new WordPressAbilityRegistrar,
            new WordPressAbilityCategoryRegistrar,
        );
    }

    /**
     * Attach the hooks. The abilities registry initialises lazily, so this is
     * done as early as the caller runs.
     */
    public function register(): void
    {
        add_action('init', $this->loadTranslations(...));
        add_action('wp_abilities_api_categories_init', $this->registerCategories(...));
        add_action('wp_abilities_api_init', $this->registerAbilities(...));
    }

    /**
     * Every known group, whether this instance publishes it or not.
     *
     * @return list<AbilityGroup> In display order.
     */
    public static function availableGroups(): array
    {
        /** @var list<mixed> $groups */
        $groups = apply_filters(self::GROUPS_FILTER, [
            new ContentGroup,
            new TaxonomyGroup,
            new MediaGroup,
            new NavigationGroup,
            new UserGroup,
            new SiteGroup,
        ]);

        return array_values(array_filter($groups, static fn (mixed $group): bool => $group instanceof AbilityGroup));
    }

    /**
     * @return list<string> Full names of the abilities registered during this request.
     */
    public function published(): array
    {
        return $this->published;
    }

    public function loadTranslations(): void
    {
        load_textdomain(
            self::TEXT_DOMAIN,
            sprintf('%s/languages/%s-%s.mo', dirname(__DIR__), self::TEXT_DOMAIN, determine_locale()),
        );
    }

    public function registerCategories(): void
    {
        foreach (AbilityCategory::cases() as $category) {
            // A slug somebody else registered is skipped: registering it twice is a notice that,
            // under WP_DEBUG, lands in the REST response body.
            $this->service->ensureCategory(RegisteredCategory::make(
                $this->policy->category($category->value),
                $this->label($category),
                $this->description($category),
            ));
        }

        $this->service->flushCategories();
    }

    public function registerAbilities(): void
    {
        foreach (self::availableGroups() as $group) {
            if (! in_array($group->key(), $this->groups, true)) {
                continue;
            }

            foreach ($group->definitions() as $definition) {
                if ($this->policy->publishes($definition->behaviour)) {
                    $this->service->queue($this->toAbility($definition));
                }
            }
        }

        $this->published = [...$this->published, ...$this->service->flushAbilities()];
    }

    private function toAbility(AbilityDefinition $definition): Ability
    {
        $arguments = [
            'name' => $this->policy->name($definition->slug),
            'label' => $definition->label,
            'description' => $definition->description,
            'category' => $this->policy->category($definition->category->value),
            'inputSchema' => $definition->inputSchema,
            'execute' => $definition->execute,
            'permission' => $this->policy->guard($definition->behaviour, $definition->permission),
            'behaviour' => $definition->behaviour,
            // What the discovery of the MCP Adapter looks for.
            'meta' => ['mcp' => ['public' => true, 'type' => 'tool']],
        ];

        // What it returns is data to work on, not instructions: pollora/adi then holds the writes that follow.
        if ($definition->untrusted) {
            $arguments['meta']['untrusted'] = true;
        }

        // Named only when there is one: an older pollora/abilities has no such parameter.
        if ($definition->preview instanceof Preview) {
            $arguments['preview'] = $definition->preview;
        }

        return Ability::create(...$arguments);
    }

    private function label(AbilityCategory $category): string
    {
        return match ($category) {
            AbilityCategory::Content => __('Content', self::TEXT_DOMAIN),
            AbilityCategory::Taxonomy => __('Taxonomy', self::TEXT_DOMAIN),
            AbilityCategory::Media => __('Media', self::TEXT_DOMAIN),
            AbilityCategory::Navigation => __('Navigation', self::TEXT_DOMAIN),
            AbilityCategory::Users => __('Users', self::TEXT_DOMAIN),
            AbilityCategory::Site => __('Site', self::TEXT_DOMAIN),
        };
    }

    private function description(AbilityCategory $category): string
    {
        return match ($category) {
            AbilityCategory::Content => __('Read and write posts, pages and other post types.', self::TEXT_DOMAIN),
            AbilityCategory::Taxonomy => __('Read and write categories, tags and custom taxonomy terms.', self::TEXT_DOMAIN),
            AbilityCategory::Media => __('Read and write media library attachments.', self::TEXT_DOMAIN),
            AbilityCategory::Navigation => __('Read and write navigation menus and their items.', self::TEXT_DOMAIN),
            AbilityCategory::Users => __('Read user accounts.', self::TEXT_DOMAIN),
            AbilityCategory::Site => __('Read site information and update a restricted set of options.', self::TEXT_DOMAIN),
        };
    }
}
