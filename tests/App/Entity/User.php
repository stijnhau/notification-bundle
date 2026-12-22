<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\NotificationBundle\Model\NotificationUserTrait;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements NotificationUserInterface
{
    use NotificationUserTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public bool $deleted = false;

    public function __construct(
        #[ORM\Column(nullable: true)]
        public ?string $email = null,
        #[ORM\Column(nullable: true)]
        public ?string $locale = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function acceptsNotifications(): bool
    {
        return !$this->deleted;
    }

    public function getNotificationEmail(): ?string
    {
        return $this->email;
    }
}
