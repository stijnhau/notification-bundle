<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Clock\ClockInterface;
use Stijnhau\NotificationBundle\Model\AbstractNotification;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;

/**
 * The list of notifications in the app.
 */
final readonly class NotificationFeed
{
    /**
     * @param class-string<AbstractNotification> $notificationClass
     * @param ?int                               $size              how many entries a user keeps; null: all
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private StoredText $storedText,
        private string $notificationClass,
        private ?int $size,
    ) {
    }

    /**
     * Notifier calls this for users who want it; call it yourself to skip their preferences.
     */
    public function add(NotificationUserInterface $user, string $type, NotificationContent $content, string $locale): AbstractNotification
    {
        $title = null === $content->title ? null : $this->storedText->encode($content->title, $locale);
        $body = $this->storedText->encode($content->body, $locale);
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());

        $entry = null !== $content->tag && $content->replacesInFeed
            ? $this->entityManager->getRepository($this->notificationClass)->findOneBy(['user' => $user, 'tag' => $content->tag])
            : null;
        if (null !== $entry) {
            $entry->renew($type, $title, $body, $content->url, $now);
        } else {
            $entry = new ($this->notificationClass)($user, $type, $title, $body, $content->url, $content->tag, $now);
            $this->entityManager->persist($entry);
        }
        $this->entityManager->flush();
        $this->prune($user);

        return $entry;
    }

    /**
     * Newest first, to paginate; the entry's alias is n.
     */
    public function query(NotificationUserInterface $user): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('n')
            ->from($this->notificationClass, 'n')
            ->where('n.user = :user')
            ->setParameter('user', $user)
            ->orderBy('n.updatedAt', 'DESC')
            ->addOrderBy('n.id', 'DESC');
    }

    /**
     * @return list<AbstractNotification> newest first
     */
    public function latest(NotificationUserInterface $user, int $limit = 50): array
    {
        /** @var list<AbstractNotification> */
        return $this->query($user)->setMaxResults($limit)->getQuery()->getResult();
    }

    /** One of this user's entries; null when it doesn't exist or is someone else's. */
    public function find(NotificationUserInterface $user, int $id): ?AbstractNotification
    {
        return $this->entityManager->getRepository($this->notificationClass)->findOneBy(['id' => $id, 'user' => $user]);
    }

    public function countUnread(NotificationUserInterface $user): int
    {
        return $this->entityManager->getRepository($this->notificationClass)->count(['user' => $user, 'readAt' => null]);
    }

    public function markRead(AbstractNotification $notification): void
    {
        $notification->markRead(\DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->entityManager->flush();
    }

    public function markAllRead(NotificationUserInterface $user): void
    {
        $this->entityManager->createQuery(\sprintf('UPDATE %s n SET n.readAt = :now WHERE n.user = :user AND n.readAt IS NULL', $this->notificationClass))
            ->setParameter('now', \DateTimeImmutable::createFromInterface($this->clock->now()), Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('user', $user)
            ->execute();
    }

    /** Empties a user's list, e.g. when their account is deleted. */
    public function clear(NotificationUserInterface $user): void
    {
        $this->entityManager->createQuery(\sprintf('DELETE FROM %s n WHERE n.user = :user', $this->notificationClass))
            ->setParameter('user', $user)
            ->execute();
    }

    private function prune(NotificationUserInterface $user): void
    {
        if (null === $this->size) {
            return;
        }

        $old = $this->query($user)->select('n.id')->setFirstResult($this->size)->setMaxResults(1000)->getQuery()->getSingleColumnResult();
        if ([] !== $old) {
            $this->entityManager->createQuery(\sprintf('DELETE FROM %s n WHERE n.id IN (:old)', $this->notificationClass))
                ->setParameter('old', $old)
                ->execute();
        }
    }
}
