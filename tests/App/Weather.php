<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum Weather implements TranslatableInterface
{
    case Rain;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('rain', locale: $locale);
    }
}
