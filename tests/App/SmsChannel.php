<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App;

use Stijnhau\NotificationBundle\Channel\NotificationChannelInterface;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\NotificationContent;

/**
 * Takes the place of the bundle's email channel in the "custom" environment.
 */
final class SmsChannel implements NotificationChannelInterface
{
    /** @var list<string> */
    public array $sent = [];

    public function getName(): string
    {
        return self::EMAIL;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function send(NotificationUserInterface $user, string $type, NotificationContent $content, string $locale): void
    {
        $this->sent[] = $type.' '.$locale;
    }
}
