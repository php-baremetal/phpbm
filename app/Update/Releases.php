<?php

declare(strict_types=1);

namespace App\Update;

use App\PhpbmException;

/** Where phpbm releases are published. */
interface Releases
{
    /**
     * The version of the latest stable release, without the leading "v".
     * @throws PhpbmException when it cannot be read
     */
    public function latest(): string;

    /** The URL of a file attached to a release. */
    public function asset(string $version, string $file): string;
}
