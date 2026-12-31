<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Domain\Model;

use Pollora\Abilities\Domain\Model\Ability;
use Pollora\Abilities\Domain\Model\Behaviour;
use Pollora\Abilities\Domain\Model\Input;
use Pollora\Abilities\Domain\Model\Preview;
use Pollora\Abilities\Domain\Schema\SchemaBuilder;
use Pollora\ContentAbilities\ContentAbilities;

/**
 * A single ability, described independently of how it will be registered.
 *
 * Groups return these; {@see ContentAbilities} turns each one into a
 * {@see Ability} from the `pollora/abilities`
 * package, deciding what namespace to give it, which category slug it lands in,
 * and what MCP metadata to attach. That separation is what lets the same group be
 * reused on a site that wants a different ability namespace, or exposed over
 * something other than MCP.
 *
 * The slug here is unnamespaced on purpose: a group cannot know the prefix the
 * site is configured with, and hard-coding one would break the moment it changes.
 *
 * @psalm-immutable
 */
final class AbilityDefinition
{
    /**
     * @param  string  $slug  Unnamespaced ability slug, lowercase with dashes,
     *                        e.g. `get-posts`. The registry prefixes it.
     * @param  string  $label  Short human-readable title, surfaced to MCP clients.
     * @param  string  $description  What the ability does, written for a model deciding
     *                               whether to call it. This is the tool description.
     * @param  AbilityCategory  $category  Category the ability is filed under.
     * @param  array<string, mixed>  $inputSchema  JSON Schema of the accepted input; must be an object
     *                                             schema, see {@see SchemaBuilder}.
     * @param  \Closure(Input): mixed  $execute  Ability body. Receives wrapped input, returns any
     *                                           JSON-serialisable value, or a `WP_Error` to fail.
     * @param  \Closure(Input): (bool|\WP_Error)  $permission  Capability check run before `$execute`, on the
     *                                                         same wrapped input. Returning a `WP_Error` lets the
     *                                                         ability explain the refusal instead of just denying it.
     * @param  Behaviour  $behaviour  What the ability does to the site. The package turns
     *                                this into the behaviour hints an MCP client reads.
     * @param  Preview|null  $preview  For a write, how to tell what it would change.
     * @param  bool  $untrusted  Whether what it returns can hold text written by others than the
     *                           site's trusted editors. Published as `meta.untrusted`.
     */
    private function __construct(
        public readonly string $slug,
        public readonly string $label,
        public readonly string $description,
        public readonly AbilityCategory $category,
        public readonly array $inputSchema,
        public readonly \Closure $execute,
        public readonly \Closure $permission,
        public readonly Behaviour $behaviour,
        public readonly ?Preview $preview = null,
        public readonly bool $untrusted = false,
    ) {}

    /**
     * Define an ability that only reads from the site.
     *
     * @param  string  $slug  Unnamespaced ability slug.
     * @param  string  $label  Short human-readable title.
     * @param  string  $description  What the ability returns, and when to reach for it.
     * @param  AbilityCategory  $category  Category the ability is filed under.
     * @param  array<string, mixed>  $inputSchema  JSON Schema of the accepted input.
     * @param  \Closure(Input): mixed  $execute  Ability body.
     * @param  \Closure(Input): (bool|\WP_Error)  $permission  Capability check.
     * @param  bool  $untrusted  Whether the result can hold text written by others than the site's trusted editors.
     * @return self The definition.
     */
    public static function reading(
        string $slug,
        string $label,
        string $description,
        AbilityCategory $category,
        array $inputSchema,
        \Closure $execute,
        \Closure $permission,
        bool $untrusted = false,
    ): self {
        return new self(
            $slug,
            $label,
            $description,
            $category,
            $inputSchema,
            $execute,
            $permission,
            Behaviour::Reads,
            untrusted: $untrusted,
        );
    }

    /**
     * Define an ability that writes to the site.
     *
     * @param  string  $slug  Unnamespaced ability slug.
     * @param  string  $label  Short human-readable title.
     * @param  string  $description  What the ability changes, and what it returns.
     * @param  AbilityCategory  $category  Category the ability is filed under.
     * @param  array<string, mixed>  $inputSchema  JSON Schema of the accepted input.
     * @param  \Closure(Input): mixed  $execute  Ability body.
     * @param  \Closure(Input): (bool|\WP_Error)  $permission  Capability check.
     * @param  Behaviour  $behaviour  How the write behaves. Defaults to a non-idempotent
     *                                create; use {@see Behaviour::Updates} for an overwrite
     *                                and {@see Behaviour::Deletes} for a removal.
     * @param  Preview|null  $preview  How to tell what the write would change. Without it,
     *                                 pollora/adi takes it for one that cannot be undone.
     * @param  bool  $untrusted  Whether the result can hold text written by others than the site's trusted editors.
     * @return self The definition.
     */
    public static function writing(
        string $slug,
        string $label,
        string $description,
        AbilityCategory $category,
        array $inputSchema,
        \Closure $execute,
        \Closure $permission,
        Behaviour $behaviour = Behaviour::Creates,
        ?Preview $preview = null,
        bool $untrusted = false,
    ): self {
        return new self(
            $slug,
            $label,
            $description,
            $category,
            $inputSchema,
            $execute,
            $permission,
            $behaviour,
            $preview,
            $untrusted,
        );
    }

    /**
     * Whether the ability leaves the site unchanged.
     *
     * Read-only mode registers nothing else, and a token granted only the `read`
     * scope may not reach anything else.
     *
     * @return bool True when the ability only reads.
     */
    public function isReadOnly(): bool
    {
        return $this->behaviour->isReadOnly();
    }
}
