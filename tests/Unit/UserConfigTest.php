<?php

declare(strict_types=1);

use App\PhpbmException;
use App\Support\UserConfig;
use Tests\Support\Fixtures;

it('checks for updates unless config.json turns it off', function () {
    $config = new UserConfig(Fixtures::tempDir() . '/home/config.json');
    expect($config->updateCheck())->toBeTrue();

    $config->setUpdateCheck(false);
    expect($config->updateCheck())->toBeFalse()
        ->and(json_decode((string) file_get_contents($config->path), true))->toBe(['update-check' => false]);

    $config->setUpdateCheck(true);
    expect($config->updateCheck())->toBeTrue();
});

it('keeps the other settings', function () {
    $config = new UserConfig(Fixtures::tempDir() . '/config.json');
    file_put_contents($config->path, '{"other": 1}');
    $config->setUpdateCheck(false);
    expect(json_decode((string) file_get_contents($config->path), true))->toBe(['other' => 1, 'update-check' => false]);
});

it('reads a broken file as the default, but does not overwrite it', function () {
    $config = new UserConfig(Fixtures::tempDir() . '/config.json');
    file_put_contents($config->path, '[1, 2');
    expect($config->updateCheck())->toBeTrue()
        ->and(fn () => $config->setUpdateCheck(false))->toThrow(PhpbmException::class, 'is not a JSON object');
});
