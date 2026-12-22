<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\PushBundle\Model\AbstractPushSubscription;

#[ORM\Entity]
class PushSubscription extends AbstractPushSubscription
{
}
