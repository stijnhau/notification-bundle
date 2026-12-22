<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Model;

use Stijnhau\PushBundle\Model\PushRecipientInterface;

/**
 * What the bundle needs from the app's user entity. NotificationUserTrait has the preferences.
 */
interface NotificationUserInterface extends PushRecipientInterface
{
    /** The language they picked; null for the app's default. */
    public function getLocale(): ?string;

    /** False for a deleted account, say: nothing is sent, on any channel. */
    public function acceptsNotifications(): bool;

    /** Where the email channel writes to; null for no emails (an unconfirmed address, say). */
    public function getNotificationEmail(): ?string;

    /**
     * Only what differs from the defaults. Read and change it through NotificationPreferences.
     *
     * @return array<string, array<string, bool>> channel => type => wanted
     */
    public function getNotificationPreferences(): array;

    /**
     * @param array<string, array<string, bool>> $preferences
     */
    public function setNotificationPreferences(array $preferences): void;
}
