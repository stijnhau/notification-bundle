<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Stijnhau\NotificationBundle\StoredText;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * One entry in a user's list. The app maps a concrete subclass, with an index
 * on (user, updatedAt) and one on (user, tag).
 */
#[ORM\MappedSuperclass]
abstract class AbstractNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: NotificationUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected NotificationUserInterface $user;

    /** A value of the app's stijnhau_notification.type_class. */
    #[ORM\Column(length: 40)]
    protected string $type;

    /** @var string|array<string, mixed>|null see StoredText */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    protected string|array|null $title;

    /** @var string|array<string, mixed> see StoredText */
    #[ORM\Column(type: Types::JSON)]
    protected string|array $body;

    #[ORM\Column(length: 255, nullable: true)]
    protected ?string $url;

    #[ORM\Column(length: 100, nullable: true)]
    protected ?string $tag;

    /** When it was added or last renewed; the list is sorted on it. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    protected \DateTimeImmutable $updatedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $readAt = null;

    /**
     * @param string|array<string, mixed>|null $title
     * @param string|array<string, mixed>      $body
     */
    public function __construct(NotificationUserInterface $user, string $type, string|array|null $title, string|array $body, ?string $url, ?string $tag, \DateTimeImmutable $at)
    {
        $this->user = $user;
        $this->tag = $tag;
        $this->renew($type, $title, $body, $url, $at);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): NotificationUserInterface
    {
        return $this->user;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /** Ready to translate for whoever reads it: {{ notification.title|trans }}. */
    public function getTitle(): string|TranslatableMessage|null
    {
        return null === $this->title ? null : StoredText::decode($this->title);
    }

    /** Ready to translate for whoever reads it: {{ notification.body|trans }}. */
    public function getBody(): string|TranslatableMessage
    {
        return StoredText::decode($this->body);
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getTag(): ?string
    {
        return $this->tag;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isRead(): bool
    {
        return null !== $this->readAt;
    }

    public function markRead(\DateTimeImmutable $at): void
    {
        $this->readAt ??= $at;
    }

    /**
     * The same thing happened again or changed (same tag): the new text, on top and unread.
     *
     * @param string|array<string, mixed>|null $title
     * @param string|array<string, mixed>      $body
     */
    public function renew(string $type, string|array|null $title, string|array $body, ?string $url, \DateTimeImmutable $at): void
    {
        $this->type = $type;
        $this->title = $title;
        $this->body = $body;
        $this->url = $url;
        $this->updatedAt = $at;
        $this->readAt = null;
    }
}
