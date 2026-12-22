<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Messenger;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\NotificationContent;
use Stijnhau\NotificationBundle\Notifier;
use Stijnhau\NotificationBundle\StoredText;

final readonly class SendNotificationHandler
{
    /**
     * @param class-string<NotificationUserInterface> $userClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Notifier $notifier,
        private string $userClass,
    ) {
    }

    public function __invoke(SendNotification $message): void
    {
        $user = $this->entityManager->find($this->userClass, $message->userId);
        // Deleted since.
        if (null === $user) {
            return;
        }

        $this->notifier->notify($user, $message->type, new NotificationContent(
            StoredText::decode($message->body),
            null === $message->title ? null : StoredText::decode($message->title),
            $message->url,
            $message->tag,
            $message->replacesInFeed,
        ));
    }
}
