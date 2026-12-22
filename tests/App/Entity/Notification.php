<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\NotificationBundle\Model\AbstractNotification;

#[ORM\Entity]
#[ORM\Index(name: 'notification_user_updated', fields: ['user', 'updatedAt'])]
#[ORM\Index(name: 'notification_user_tag', fields: ['user', 'tag'])]
class Notification extends AbstractNotification
{
}
