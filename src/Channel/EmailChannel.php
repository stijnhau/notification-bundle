<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Channel;

use Psr\Log\LoggerInterface;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\NotificationContent;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An email per notification, in the app's own template. It gets user, type,
 * title, body (both translated) and url (absolute, or null).
 */
final readonly class EmailChannel implements NotificationChannelInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UrlHelper $urlHelper,
        private LoggerInterface $logger,
        private string $defaultTitle,
        private ?string $template,
        private ?string $from,
    ) {
    }

    public function getName(): string
    {
        return self::EMAIL;
    }

    public function isAvailable(): bool
    {
        return null !== $this->template;
    }

    public function send(NotificationUserInterface $user, string $type, NotificationContent $content, string $locale): void
    {
        $address = $user->getNotificationEmail();
        if (null === $address || '' === $address) {
            return;
        }

        $trans = fn (string|TranslatableInterface $text): string => \is_string($text) ? $text : $text->trans($this->translator, $locale);
        $title = $trans($content->title ?? $this->defaultTitle);

        try {
            $email = (new TemplatedEmail())
                ->to($address)
                ->subject($title)
                ->htmlTemplate((string) $this->template)
                ->locale($locale)
                ->context([
                    'user' => $user,
                    'type' => $type,
                    'title' => $title,
                    'body' => $trans($content->body),
                    // Without a request (a worker) the host comes from framework.router.default_uri.
                    'url' => null === $content->url ? null : $this->urlHelper->getAbsoluteUrl($content->url),
                ]);
            if (null !== $this->from) {
                $email->from(Address::create($this->from));
            }
            $this->mailer->send($email);
        } catch (\Throwable $exception) {
            $this->logger->warning('Emailing a notification to user {id} failed: {error}', ['id' => $user->getId(), 'error' => $exception->getMessage(), 'exception' => $exception]);
        }
    }
}
