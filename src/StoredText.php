<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns a text into something a JSON column can hold and back, so it is
 * translated when it's read instead of when it was written.
 *
 * A TranslatableMessage becomes {"@trans", "@domain", "@parameters"}, also as
 * a parameter of another one, and a date {"@date"}. Any other
 * TranslatableInterface (an enum, say) can't be rebuilt from JSON: that one is
 * translated right away, into the recipient's language.
 */
final readonly class StoredText
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return string|array<string, mixed>
     */
    public function encode(string|TranslatableInterface $text, string $locale): string|array
    {
        if (\is_string($text)) {
            return $text;
        }
        if (!$text instanceof TranslatableMessage) {
            return $text->trans($this->translator, $locale);
        }

        $parameters = [];
        foreach ($text->getParameters() as $name => $value) {
            $parameters[$name] = match (true) {
                $value instanceof TranslatableInterface => $this->encode($value, $locale),
                $value instanceof \DateTimeInterface => ['@date' => $value->format(\DATE_RFC3339_EXTENDED)],
                $value instanceof \Stringable => (string) $value,
                null === $value, \is_scalar($value) => $value,
                default => throw new \InvalidArgumentException(\sprintf('Parameter "%s" of "%s" can\'t be stored: %s.', $name, $text->getMessage(), get_debug_type($value))),
            };
        }

        return ['@trans' => $text->getMessage(), '@domain' => $text->getDomain(), '@parameters' => $parameters];
    }

    /**
     * @param string|array<string, mixed> $stored
     */
    public static function decode(string|array $stored): string|TranslatableMessage
    {
        if (\is_string($stored)) {
            return $stored;
        }

        return new TranslatableMessage(
            $stored['@trans'],
            array_map(static fn (mixed $value): mixed => match (true) {
                !\is_array($value) => $value,
                isset($value['@date']) => new \DateTimeImmutable($value['@date']),
                default => self::decode($value),
            }, $stored['@parameters'] ?? []),
            $stored['@domain'] ?? null,
        );
    }
}
