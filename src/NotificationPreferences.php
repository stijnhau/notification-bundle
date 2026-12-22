<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\NotificationBundle\Channel\NotificationChannelInterface;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;

/**
 * Which types a user wants on which channel. For everything they never
 * touched the default counts, also for a type or channel added later.
 */
final readonly class NotificationPreferences
{
    /** @var array<string, NotificationChannelInterface> */
    private array $channels;

    /**
     * @param iterable<NotificationChannelInterface> $channels
     * @param class-string<\BackedEnum>              $typeClass
     * @param list<string>                           $optInChannels off until the user turns a type on
     */
    public function __construct(
        iterable $channels,
        private EntityManagerInterface $entityManager,
        private string $typeClass,
        private array $optInChannels,
    ) {
        $byName = [];
        foreach ($channels as $channel) {
            // The bundle's own come last, so one of the app's with the same name wins.
            $byName[$channel->getName()] ??= $channel;
        }
        $this->channels = $byName;
    }

    /**
     * The channels to offer: those set up on this server.
     *
     * @return array<string, NotificationChannelInterface> by name
     */
    public function channels(): array
    {
        return array_filter($this->channels, static fn (NotificationChannelInterface $channel): bool => $channel->isAvailable());
    }

    public function wants(NotificationUserInterface $user, \BackedEnum|string $type, string $channel): bool
    {
        return $user->getNotificationPreferences()[$channel][$this->type($type)] ?? !\in_array($channel, $this->optInChannels, true);
    }

    /**
     * For a settings form.
     *
     * @return array<string, list<string>> channel => the types wanted on it, for channels()
     */
    public function wanted(NotificationUserInterface $user): array
    {
        return array_map(
            fn (NotificationChannelInterface $channel): array => array_values(array_filter($this->types(), fn (string $type): bool => $this->wants($user, $type, $channel->getName()))),
            $this->channels(),
        );
    }

    /**
     * Saves a settings form: on each channel given, the types listed are on and all others off.
     *
     * @param array<string, list<\BackedEnum|string>> $wanted channels left out stay as they are
     */
    public function update(NotificationUserInterface $user, array $wanted): void
    {
        $preferences = $user->getNotificationPreferences();
        foreach ($wanted as $channel => $types) {
            if (!isset($this->channels[$channel])) {
                throw new \InvalidArgumentException(\sprintf('There is no notification channel "%s".', $channel));
            }
            $types = array_map($this->type(...), $types);
            $default = !\in_array($channel, $this->optInChannels, true);

            unset($preferences[$channel]);
            foreach ($this->types() as $type) {
                if (\in_array($type, $types, true) !== $default) {
                    $preferences[$channel][$type] = !$default;
                }
            }
        }

        $user->setNotificationPreferences($preferences);
        $this->entityManager->flush();
    }

    /**
     * The value of a type, checked.
     *
     * @internal
     */
    public function type(\BackedEnum|string $type): string
    {
        if ($type instanceof \BackedEnum) {
            $type = $type instanceof $this->typeClass ? (string) $type->value : throw new \InvalidArgumentException(\sprintf('A notification type must be a %s, not a %s.', $this->typeClass, $type::class));
        } elseif (null === $this->typeClass::tryFrom($type)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not one of %s.', $type, $this->typeClass));
        }

        return $type;
    }

    /**
     * @return list<string>
     */
    private function types(): array
    {
        return array_map(static fn (\BackedEnum $type): string => (string) $type->value, $this->typeClass::cases());
    }
}
