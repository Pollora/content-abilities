<?php

declare(strict_types=1);

use Pollora\Abilities\Domain\Model\Behaviour;
use Pollora\ContentAbilities\Domain\Model\AbilityCategory;
use Pollora\ContentAbilities\Domain\Model\AbilityDefinition;

$schema = ['type' => 'object', 'properties' => []];
$noop = static fn (): bool => true;

describe('AbilityDefinition', function () use ($schema, $noop): void {
    it('is read-only when built with reading()', function () use ($schema, $noop): void {
        $definition = AbilityDefinition::reading('get-x', 'Get X', 'Reads X.', AbilityCategory::Site, $schema, $noop, $noop);

        expect($definition->isReadOnly())->toBeTrue()
            ->and($definition->behaviour)->toBe(Behaviour::Reads)
            ->and($definition->slug)->toBe('get-x')
            ->and($definition->category)->toBe(AbilityCategory::Site)
            ->and($definition->inputSchema)->toBe($schema);
    });

    it('creates by default when built with writing(), and is not read-only', function () use ($schema, $noop): void {
        $definition = AbilityDefinition::writing('make-x', 'Make X', 'Makes X.', AbilityCategory::Content, $schema, $noop, $noop);

        expect($definition->behaviour)->toBe(Behaviour::Creates)
            ->and($definition->isReadOnly())->toBeFalse();
    });

    it('is never read-only whatever write behaviour it declares', function (Behaviour $behaviour) use ($schema, $noop): void {
        $definition = AbilityDefinition::writing('w', 'W', 'Writes.', AbilityCategory::Media, $schema, $noop, $noop, $behaviour);

        expect($definition->behaviour)->toBe($behaviour)
            ->and($definition->isReadOnly())->toBeFalse();
    })->with([
        'updates' => [Behaviour::Updates],
        'deletes' => [Behaviour::Deletes],
        'creates' => [Behaviour::Creates],
    ]);
});
