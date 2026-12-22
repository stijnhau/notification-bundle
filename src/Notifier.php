<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle;

use Stijnhau\NotificationBundle\Messenger\SendNotification;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Tells users something, on every channel they want it on.
 */
final readonly class Notifier
{
    public function __construct(
        private NotificationPreferences $preferences,
        private StoredText $storedText,
        private string $defaultLocale,
        /** Set when stijnhau_notification.messenger_transport is. */
        private ?MessageBusInterface $bus = null,
    ) {
    }

    /**
     * Now. The list channel flushes the entity manager.
     */
    public function notify(NotificationUserInterface $user, \BackedEnum|string $type, NotificationContent $content): void
    {
        $type = $this->preferences->type($type);
        if (!$user->acceptsNotifications()) {
            return;
        }

        foreach ($this->preferences->channels() as $name => $channel) {
            if ($this->preferences->wants($user, $type, $name)) {
                $channel->send($user, $type, $content, $this->locale($user));
            }
        }
    }

    /**
     * @param iterable<NotificationUserInterface> $users
     */
    public function notifyAll(iterable $users, \BackedEnum|string $type, NotificationContent $content): void
    {
        foreach ($users as $user) {
            $this->notify($user, $type, $content);
        }
    }

    /**
     * From a worker, or now without a messenger_transport. With one it's safe inside a Doctrine
     * event, where notify() isn't.
     */
    public function queue(NotificationUserInterface $user, \BackedEnum|string $type, NotificationContent $content): void
    {
        if (null === $this->bus || null === $user->getId()) {
            $this->notify($user, $type, $content);

            return;
        }

        $locale = $this->locale($user);
        $this->bus->dispatch(new SendNotification(
            $user->getId(),
            $this->preferences->type($type),
            $this->storedText->encode($content->body, $locale),
            null === $content->title ? null : $this->storedText->encode($content->title, $locale),
            $content->url,
            $content->tag,
            $content->replacesInFeed,
        ));
    }

    private function locale(NotificationUserInterface $user): string
    {
        return $user->getLocale() ?? $this->defaultLocale;
    }
}
