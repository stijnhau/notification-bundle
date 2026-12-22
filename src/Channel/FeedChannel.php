<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Channel;

use Psr\EventDispatcher\EventDispatcherInterface;
use Stijnhau\NotificationBundle\Event\NotificationAdded;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\NotificationContent;
use Stijnhau\NotificationBundle\NotificationFeed;

final readonly class FeedChannel implements NotificationChannelInterface
{
    public function __construct(
        private NotificationFeed $feed,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function getName(): string
    {
        return self::FEED;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function send(NotificationUserInterface $user, string $type, NotificationContent $content, string $locale): void
    {
        $this->dispatcher->dispatch(new NotificationAdded($this->feed->add($user, $type, $content, $locale), $locale));
    }
}
