<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Messenger;

/**
 * Notifier::queue()'s message. The texts are encoded by StoredText.
 */
final readonly class SendNotification
{
    /**
     * @param string|array<string, mixed>      $body
     * @param string|array<string, mixed>|null $title
     */
    public function __construct(
        public int $userId,
        public string $type,
        public string|array $body,
        public string|array|null $title,
        public ?string $url,
        public ?string $tag,
        public bool $replacesInFeed,
    ) {
    }
}
