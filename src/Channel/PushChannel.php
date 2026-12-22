<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Channel;

use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\NotificationContent;
use Stijnhau\PushBundle\PushMessage;
use Stijnhau\PushBundle\Service\PushSender;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every browser the user subscribed, through stijnhau/push-bundle.
 */
final readonly class PushChannel implements NotificationChannelInterface
{
    public function __construct(
        private PushSender $push,
        private TranslatorInterface $translator,
        private string $defaultTitle,
    ) {
    }

    public function getName(): string
    {
        return self::PUSH;
    }

    public function isAvailable(): bool
    {
        return $this->push->isEnabled();
    }

    public function send(NotificationUserInterface $user, string $type, NotificationContent $content, string $locale): void
    {
        $trans = fn (string|TranslatableInterface $text): string => \is_string($text) ? $text : $text->trans($this->translator, $locale);

        $this->push->queue($user, new PushMessage($trans($content->title ?? $this->defaultTitle), $trans($content->body), $content->url ?? '/', $content->tag));
    }
}
