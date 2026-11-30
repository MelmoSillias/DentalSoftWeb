<?php

namespace App\Tests\Communication;

use App\Communication\Infrastructure\Mercure\MercureTopicOrigin;
use App\Communication\Infrastructure\Mercure\NotificationTopicGenerator;
use App\IdentityAccess\Domain\Entity\User;
use PHPUnit\Framework\TestCase;

final class MercureTopicOriginTest extends TestCase
{
    public function testPublicHubUrlIsNotUsedAsTopicPrefix(): void
    {
        $origin = MercureTopicOrigin::fromPublicUrl('https://dentalsoft-demo.meldev.cloud/.well-known/mercure');

        self::assertSame('https://dentalsoft-demo.meldev.cloud', $origin);

        $user = (new User())->setUsername('u');
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 1);
        $generator = new NotificationTopicGenerator('https://dentalsoft-demo.meldev.cloud/.well-known/mercure/', 'dentalsoft');

        self::assertSame(
            'https://dentalsoft-demo.meldev.cloud/instances/dentalsoft/users/1/notifications',
            $generator->forUserNotifications($user)
        );
        self::assertSame(
            'https://dentalsoft-demo.meldev.cloud/instances/dentalsoft/focus',
            $generator->forFocusChannel()
        );
    }

    public function testOriginWithoutReservedPathIsUnchanged(): void
    {
        self::assertSame(
            'https://hub.example.test',
            MercureTopicOrigin::fromPublicUrl('https://hub.example.test/')
        );
    }
}
