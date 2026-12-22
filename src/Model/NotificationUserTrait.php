<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The preferences part of NotificationUserInterface.
 */
trait NotificationUserTrait
{
    /** @var array<string, array<string, bool>> channel => type => wanted, where it differs from the default */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $notificationPreferences = [];

    public function acceptsNotifications(): bool
    {
        return true;
    }

    public function getNotificationPreferences(): array
    {
        return $this->notificationPreferences;
    }

    public function setNotificationPreferences(array $preferences): void
    {
        $this->notificationPreferences = $preferences;
    }
}
