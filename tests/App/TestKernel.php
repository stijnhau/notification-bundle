<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\NotificationBundle\NotificationFeed;
use Stijnhau\NotificationBundle\NotificationPreferences;
use Stijnhau\NotificationBundle\Notifier;
use Stijnhau\NotificationBundle\StijnhauNotificationBundle;
use Stijnhau\NotificationBundle\StoredText;
use Stijnhau\NotificationBundle\Tests\App\Entity\Notification;
use Stijnhau\NotificationBundle\Tests\App\Entity\PushSubscription;
use Stijnhau\NotificationBundle\Tests\App\Entity\User;
use Stijnhau\PushBundle\StijnhauPushBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Environment "test": the bundle's channels, a list of 3 entries, no worker. "custom": a worker,
 * an unlimited list, and an email channel of the app's own that is on by default.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new StijnhauPushBundle();
        yield new StijnhauNotificationBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_notification_bundle_tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_notification_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $custom = 'custom' === $this->environment;

        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'router' => ['utf8' => true, 'default_uri' => 'https://game.example'],
            'default_locale' => 'en',
            'translator' => ['default_path' => __DIR__.'/translations', 'fallbacks' => ['en']],
            'mailer' => ['dsn' => 'null://null', 'envelope' => ['sender' => 'game@example.com'], 'headers' => ['From' => 'game@example.com']],
            'messenger' => $custom ? ['transports' => ['async' => 'in-memory://']] : [],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates', 'strict_variables' => true]);
        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
            'orm' => ['mappings' => ['Test' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__.'/Entity', 'prefix' => __NAMESPACE__.'\Entity']]],
        ]);
        $container->extension('stijnhau_push', [
            'user_class' => User::class,
            'subscription_class' => PushSubscription::class,
            'vapid' => ['public_key' => '', 'private_key' => '', 'subject' => ''],
        ]);
        $container->extension('stijnhau_notification', [
            'user_class' => User::class,
            'notification_class' => Notification::class,
            'type_class' => NotificationType::class,
            'default_title' => 'The Game',
            'feed_size' => $custom ? null : 3,
        ] + ($custom
            ? ['opt_in_channels' => [], 'messenger_transport' => 'async']
            : ['email' => ['template' => 'email.html.twig']]));

        $services = $container->services();
        $services->set('clock', MockClock::class)->args(['2026-12-22 12:00:00'])->public();
        if ($custom) {
            $services->set(SmsChannel::class)->autoconfigure()->public();
        }
        foreach ([Notifier::class, NotificationFeed::class, NotificationPreferences::class, StoredText::class] as $service) {
            $services->alias('test.'.$service, $service)->public();
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}
