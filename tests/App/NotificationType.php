<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App;

enum NotificationType: string
{
    case Message = 'message';
    case Race = 'race';
}
