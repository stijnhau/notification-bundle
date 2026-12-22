<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * What a notification says. Pass TranslatableMessages (t()): each channel
 * translates them for the recipient, and the list for whoever reads it.
 */
final readonly class NotificationContent
{
    public function __construct(
        public string|TranslatableInterface $body,
        /** Null: stijnhau_notification.default_title, where a channel needs one. */
        public string|TranslatableInterface|null $title = null,
        /** Path on this site. */
        public ?string $url = null,
        /** A newer notification with the same tag replaces the older one instead of piling up. */
        public ?string $tag = null,
        /** False: only push replaces by tag, the list keeps them all. */
        public bool $replacesInFeed = true,
    ) {
        // Apps redirect to it, so anything off-site would be an open redirect. Browsers read a backslash as a slash.
        if (null !== $url && 1 !== preg_match('~^/(?![/\\\\])~', $url)) {
            throw new \InvalidArgumentException(\sprintf('A notification links to a path on this site, not to "%s".', $url));
        }
    }
}
