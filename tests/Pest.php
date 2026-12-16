<?php

declare(strict_types=1);

use Pollora\ContentAbilities\Tests\TestCase;

uses(TestCase::class)->in('Unit');

/**
 * Compare output with the reference stored under tests/Fixtures/golden.
 *
 * Regenerate a reference on purpose with `UPDATE_GOLDEN=1` and read the diff
 * before committing it.
 */
function assertGolden(string $name, string $actual): void
{
    $path = __DIR__.'/Fixtures/golden/'.$name.'.html';

    if (getenv('UPDATE_GOLDEN') === '1') {
        file_put_contents($path, $actual);
    }

    expect(is_file($path))->toBeTrue('Missing reference '.$name);
    expect($actual)->toBe((string) file_get_contents($path));
}
