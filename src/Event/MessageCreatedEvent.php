<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\MessageEntity;

/** A private message was stored, with a copy for everyone who gets it. */
final readonly class MessageCreatedEvent
{
    public function __construct(
        public MessageEntity $message,
    ) {
    }
}
