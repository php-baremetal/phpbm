<?php

declare(strict_types=1);

namespace App\Update;

/**
 * `<PHPBM home>/cache/update-check.json`: when phpbm last asked GitHub (`checked-at`), the latest release it found
 * (`latest`) and the release the user chose to skip (`skipped`).
 */
final readonly class UpdateCache
{
    public function __construct(public string $path)
    {
    }

    /** @return array{checked-at: ?int, latest: ?string, skipped: ?string} */
    public function read(): array
    {
        $raw = is_file($this->path) ? @file_get_contents($this->path) : false;
        $data = $raw === false ? null : json_decode($raw, true);
        $data = is_array($data) ? $data : [];
        $string = static fn (string $key): ?string => is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;
        $checkedAt = $string('checked-at');
        $time = $checkedAt === null ? false : strtotime($checkedAt);

        return [
            'checked-at' => $time === false ? null : $time,
            'latest' => $string('latest'),
            'skipped' => $string('skipped'),
        ];
    }

    /** Best effort: a cache that cannot be written only means the next launch asks GitHub again. */
    public function write(?int $checkedAt, ?string $latest, ?string $skipped): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return;
        }
        $data = [
            'checked-at' => $checkedAt === null ? null : gmdate('Y-m-d\TH:i:s\Z', $checkedAt),
            'latest' => $latest,
            'skipped' => $skipped,
        ];
        @file_put_contents($this->path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }
}
