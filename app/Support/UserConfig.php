<?php

declare(strict_types=1);

namespace App\Support;

use App\PhpbmException;

/** The user settings in `<PHPBM home>/config.json`. */
final readonly class UserConfig
{
    public function __construct(public string $path)
    {
    }

    /** False only when config.json says `"update-check": false`; a missing or broken file means true. */
    public function updateCheck(): bool
    {
        try {
            return ($this->read()['update-check'] ?? true) !== false;
        } catch (PhpbmException) {
            return true;
        }
    }

    public function setUpdateCheck(bool $enabled): void
    {
        $settings = $this->read();
        $settings['update-check'] = $enabled;
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new PhpbmException("cannot create {$dir}");
        }
        $json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (@file_put_contents($this->path, $json) === false) {
            throw new PhpbmException("cannot write {$this->path}");
        }
    }

    /**
     * @return array<string,mixed>
     * @throws PhpbmException when the file is not a JSON object
     */
    private function read(): array
    {
        if (!is_file($this->path)) {
            return [];
        }
        $raw = @file_get_contents($this->path);
        $settings = $raw === false ? null : json_decode($raw, true);
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
            throw new PhpbmException("{$this->path} is not a JSON object");
        }
        return $settings;
    }
}
