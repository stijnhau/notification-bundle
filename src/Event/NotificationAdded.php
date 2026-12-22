<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Event;

use Stijnhau\NotificationBundle\Model\AbstractNotification;

/**
 * An entry was added to a user's list, or renewed, and saved. For live updates in open tabs, say.
 */
final readonly class NotificationAdded
{
    public function __construct(
        public AbstractNotification $notification,
        /** The recipient's language. */
        public string $locale,
    ) {
    }
}
