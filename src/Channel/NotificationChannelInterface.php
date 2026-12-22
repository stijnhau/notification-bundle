<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Channel;

use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\NotificationContent;

/**
 * A way to reach a user. Implement it in the app to add one; with the name of
 * one of the bundle's (feed, push, email) it replaces that one.
 *
 * Sending is best-effort: catch what goes wrong outside the app, so that it
 * doesn't undo whatever the notification is about.
 */
interface NotificationChannelInterface
{
    public const string FEED = 'feed';
    public const string PUSH = 'push';
    public const string EMAIL = 'email';

    /** Its key in the preferences. */
    public function getName(): string;

    /** False when it isn't set up on this server: not offered in the preferences, nothing sent. */
    public function isAvailable(): bool;

    /** Only called when the user wants this type on this channel. */
    public function send(NotificationUserInterface $user, string $type, NotificationContent $content, string $locale): void;
}
