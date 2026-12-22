<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle;

use Stijnhau\NotificationBundle\Channel\EmailChannel;
use Stijnhau\NotificationBundle\Channel\FeedChannel;
use Stijnhau\NotificationBundle\Channel\NotificationChannelInterface;
use Stijnhau\NotificationBundle\Channel\PushChannel;
use Stijnhau\NotificationBundle\Messenger\SendNotification;
use Stijnhau\NotificationBundle\Messenger\SendNotificationHandler;
use Stijnhau\NotificationBundle\Model\AbstractNotification;
use Stijnhau\NotificationBundle\Model\NotificationUserInterface;
use Stijnhau\PushBundle\Service\PushSender;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\MessageBusInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * stijnhau_notification:
 *     user_class: App\Entity\User                  # implements NotificationUserInterface
 *     notification_class: App\Entity\Notification  # extends AbstractNotification
 *     type_class: App\Enum\NotificationType        # a string enum
 *     default_title: My App                        # of a push or email without a title of its own
 *     feed_size: 50                                # entries a user keeps; null: all
 *     opt_in_channels: [email]                     # off until the user turns a type on
 *     email:
 *         template: ~                              # null: no emails from the bundle
 *         from: ~                                  # default: the mailer's
 *     messenger_transport: ~                       # e.g. async: Notifier::queue() sends from a worker
 */
final class StijnhauNotificationBundle extends AbstractBundle
{
    private const string CHANNEL_TAG = 'stijnhau_notification.channel';

    protected string $extensionAlias = 'stijnhau_notification';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->defaultValue('App\Entity\User')->cannotBeEmpty()->end()
                ->scalarNode('notification_class')->defaultValue('App\Entity\Notification')->cannotBeEmpty()->end()
                ->scalarNode('type_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('default_title')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('feed_size')
                    ->defaultValue(50)
                    ->validate()
                        ->ifTrue(static fn (mixed $size): bool => null !== $size && (!\is_int($size) || $size < 1))
                        ->thenInvalid('%s is not a number of entries, or null for all.')
                    ->end()
                ->end()
                ->arrayNode('opt_in_channels')->scalarPrototype()->end()->defaultValue([NotificationChannelInterface::EMAIL])->end()
                ->arrayNode('email')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('template')->defaultNull()->end()
                        ->scalarNode('from')->defaultNull()->end()
                    ->end()
                ->end()
                ->scalarNode('messenger_transport')->defaultNull()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $userClass = 'App\Entity\User';
        $messengerTransport = null;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $userClass = $config['user_class'] ?? $userClass;
            $messengerTransport = $config['messenger_transport'] ?? $messengerTransport;
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => [NotificationUserInterface::class => $userClass],
            'mappings' => ['StijnhauNotificationBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Model',
                'prefix' => 'Stijnhau\NotificationBundle\Model',
            ]],
        ]]);
        if (null !== $messengerTransport) {
            $builder->prependExtensionConfig('framework', ['messenger' => ['routing' => [SendNotification::class => $messengerTransport]]]);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        foreach (['user_class' => NotificationUserInterface::class, 'notification_class' => AbstractNotification::class, 'type_class' => \BackedEnum::class] as $option => $parent) {
            if (!is_subclass_of($config[$option], $parent)) {
                throw new \InvalidArgumentException(\sprintf('stijnhau_notification.%s (%s) must be a %s.', $option, $config[$option], $parent));
            }
        }
        $async = null !== $config['messenger_transport'];
        if ($async && !interface_exists(MessageBusInterface::class)) {
            throw new \LogicException('stijnhau_notification.messenger_transport needs symfony/messenger.');
        }

        $builder->registerForAutoconfiguration(NotificationChannelInterface::class)->addTag(self::CHANNEL_TAG);

        $services = $container->services()->defaults()->private();
        $entityManager = service('doctrine.orm.entity_manager');

        $services->set(StoredText::class)->args([service('translator')]);

        $services->set(NotificationFeed::class)
            ->args([$entityManager, service('clock'), service(StoredText::class), $config['notification_class'], $config['feed_size']]);

        // Below the app's own channels, which have priority 0.
        $services->set(FeedChannel::class)
            ->args([service(NotificationFeed::class), service('event_dispatcher')])
            ->tag(self::CHANNEL_TAG, ['priority' => -10]);
        $services->set(PushChannel::class)
            ->args([service(PushSender::class), service('translator'), $config['default_title']])
            ->tag(self::CHANNEL_TAG, ['priority' => -20]);
        $services->set(EmailChannel::class)
            ->args([
                service('mailer.mailer'),
                service('translator'),
                service('url_helper'),
                service('logger'),
                $config['default_title'],
                $config['email']['template'],
                $config['email']['from'],
            ])
            ->tag(self::CHANNEL_TAG, ['priority' => -30]);

        $services->set(NotificationPreferences::class)
            ->args([tagged_iterator(self::CHANNEL_TAG), $entityManager, $config['type_class'], $config['opt_in_channels']]);

        $services->set(Notifier::class)
            ->args([
                service(NotificationPreferences::class),
                service(StoredText::class),
                '%kernel.default_locale%',
                $async ? service('messenger.default_bus') : null,
            ]);

        if ($async) {
            $services->set(SendNotificationHandler::class)
                ->args([$entityManager, service(Notifier::class), $config['user_class']])
                ->tag('messenger.message_handler', ['handles' => SendNotification::class]);
        }
    }
}
