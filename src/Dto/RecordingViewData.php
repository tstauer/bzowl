<?php

declare(strict_types=1);

namespace App\Dto;

/** The recording of a match, as its page names it. */
final readonly class RecordingViewData
{
    public function __construct(
        public string $file,
        /** Whose operator has the file; null once the server was deleted. */
        public ?string $server,
    ) {
    }
}
