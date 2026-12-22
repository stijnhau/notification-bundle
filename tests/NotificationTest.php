<?php

declare(strict_types=1);

namespace Stijnhau\NotificationBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\TestWith;
use Stijnhau\NotificationBundle\Event\NotificationAdded;
use Stijnhau\NotificationBundle\Messenger\SendNotification;
use Stijnhau\NotificationBundle\Model\AbstractNotification;
use Stijnhau\NotificationBundle\NotificationContent;
use Stijnhau\NotificationBundle\NotificationFeed;
use Stijnhau\NotificationBundle\NotificationPreferences;
use Stijnhau\NotificationBundle\Notifier;
use Stijnhau\NotificationBundle\Tests\App\Entity\User;
use Stijnhau\NotificationBundle\Tests\App\NotificationType;
use Stijnhau\NotificationBundle\Tests\App\SmsChannel;
use Stijnhau\NotificationBundle\Tests\App\Weather;
use Stijnhau\PushBundle\Service\PushSubscriptions;
use Stijnhau\PushBundle\Test\InMemoryPushTransport;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final class NotificationTest extends KernelTestCase
{
    private InMemoryPushTransport $push;

    protected function setUp(): void
    {
        $this->boot('test');
    }

    public function testItReachesTheListAndPushButNoInboxUnlessAskedTo(): void
    {
        $user = $this->user('nl');
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent($this->message('race_won', ['%player%' => 'Max']), 'Result', '/race/1', 'race-1'));

        [$entry] = $this->feed()->latest($user);
        self::assertSame('race', $entry->getType());
        self::assertSame('/race/1', $entry->getUrl());
        self::assertFalse($entry->isRead());
        self::assertSame(1, $this->feed()->countUnread($user));

        [$push] = $this->push->messagesTo('https://fcm.googleapis.com/1');
        self::assertSame(['title' => 'Result', 'body' => 'Max heeft gewonnen', 'url' => '/race/1', 'tag' => 'race-1'], $push->jsonSerialize());
        self::assertEmailCount(0);
    }

    public function testAnEmailIsInTheRecipientsLanguageWithAnAbsoluteLink(): void
    {
        $user = $this->user('nl');
        $this->preferences()->update($user, ['email' => [NotificationType::Race]]);

        $this->notifier()->notify($user, NotificationType::Message, new NotificationContent('Not this one'));
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent($this->message('race_won', ['%player%' => '<b>Max</b>']), url: '/race/1'));

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertSame('player@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('The Game', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'nl: &lt;b&gt;Max&lt;/b&gt; heeft gewonnen https://game.example/race/1');
    }

    public function testNoAddressNoEmail(): void
    {
        $user = $this->user(email: null);
        $this->preferences()->update($user, ['email' => ['race']]);
        $this->notifier()->notify($user, 'race', new NotificationContent('Hi'));

        self::assertEmailCount(0);
        self::assertCount(1, $this->feed()->latest($user));
    }

    public function testNothingIsSentToSomeoneWhoDoesntAcceptIt(): void
    {
        $user = $this->user();
        $user->deleted = true;
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent('Hi'));

        self::assertSame([], $this->feed()->latest($user));
        self::assertSame([], $this->push->sent);
    }

    public function testPreferencesOnlyKeepWhatDiffersFromTheDefault(): void
    {
        $user = $this->user();
        $preferences = $this->preferences();
        self::assertSame(['feed' => ['message', 'race'], 'push' => ['message', 'race'], 'email' => []], $preferences->wanted($user));

        $preferences->update($user, ['feed' => ['race'], 'push' => ['message', 'race'], 'email' => ['message']]);
        self::assertSame(['feed' => ['message' => false], 'email' => ['message' => true]], $user->getNotificationPreferences());

        // Channels left out stay as they are.
        $preferences->update($user, ['feed' => ['message', 'race']]);
        $this->em()->clear();
        $user = $this->em()->find(User::class, $user->getId());
        self::assertSame(['feed' => ['message', 'race'], 'push' => ['message', 'race'], 'email' => ['message']], $preferences->wanted($user));

        $preferences->update($user, ['push' => []]);
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent('Hi'));
        self::assertSame([], $this->push->sent);
        self::assertCount(1, $this->feed()->latest($user));
    }

    public function testAChannelThatIsntSetUpIsNotOfferedAndKeepsItsSettings(): void
    {
        $user = $this->user();
        $this->preferences()->update($user, ['push' => ['race']]);
        $this->push->enabled = false;

        self::assertSame(['feed', 'email'], array_keys($this->preferences()->wanted($user)));
        $this->preferences()->update($user, ['feed' => []]);
        self::assertSame(['message' => false], $user->getNotificationPreferences()['push']);
    }

    public function testTheSameTagReplacesTheOlderEntryOfThatUserOnly(): void
    {
        [$user, $other] = [$this->user(), $this->user()];
        $this->notifier()->notifyAll([$user, $other], NotificationType::Race, new NotificationContent('Lap 1', tag: 'race-1'));
        $this->feed()->markAllRead($user);
        $this->em()->clear();
        $user = $this->em()->find(User::class, $user->getId());

        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent('Lap 2', tag: 'race-1'));

        self::assertSame(['Lap 2'], $this->texts($user));
        self::assertSame(1, $this->feed()->countUnread($user));
        self::assertSame(['Lap 1'], $this->texts($this->em()->find(User::class, $other->getId())));

        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent('Lap 3', tag: 'race-1', replacesInFeed: false));
        self::assertSame(['Lap 3', 'Lap 2'], $this->texts($user));
    }

    public function testTheListKeepsTheNewestEntriesOfEachUser(): void
    {
        [$user, $other] = [$this->user(), $this->user()];
        $this->notifier()->notify($other, NotificationType::Race, new NotificationContent('Theirs'));
        foreach (range(1, 5) as $i) {
            static::getContainer()->get('clock')->sleep(1);
            $this->notifier()->notify($user, NotificationType::Race, new NotificationContent("Lap $i"));
        }

        self::assertSame(['Lap 5', 'Lap 4', 'Lap 3'], $this->texts($user));
        self::assertSame(['Theirs'], $this->texts($other));
    }

    public function testReadingOpeningAndClearing(): void
    {
        [$user, $other] = [$this->user(), $this->user()];
        $this->notifier()->notifyAll([$user, $other], NotificationType::Race, new NotificationContent('Hi'));
        $id = (int) $this->feed()->latest($user)[0]->getId();

        self::assertNull($this->feed()->find($other, $id), "Someone else's.");
        $entry = $this->feed()->find($user, $id);
        self::assertNotNull($entry);
        $this->feed()->markRead($entry);
        self::assertTrue($entry->isRead());
        self::assertSame([0, 1], [$this->feed()->countUnread($user), $this->feed()->countUnread($other)]);

        $this->feed()->clear($user);
        self::assertSame([[], ['Hi']], [$this->texts($user), $this->texts($other)]);
    }

    public function testTheListIsInTheReadersLanguageAlsoAfterTheySwitch(): void
    {
        $user = $this->user('nl');
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent($this->message('race_report', [
            '%winner%' => $this->message('race_won', ['%player%' => 'Max']),
            '%weather%' => Weather::Rain,
            '%laps%' => 3,
        ])));
        $this->em()->clear();
        $user = $this->em()->find(User::class, $user->getId());

        // The enum can't be stored, so it stays in the recipient's language.
        self::assertSame(['Max heeft gewonnen, regen, 3'], $this->texts($user, 'nl'));
        self::assertSame(['Max won, regen, 3'], $this->texts($user, 'en'));
    }

    public function testDatesSurviveTheDatabase(): void
    {
        $user = $this->user();
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent($this->message('start', ['at' => new \DateTimeImmutable('2026-12-24 20:00 UTC')])));
        $this->em()->clear();
        $user = $this->em()->find(User::class, $user->getId());

        $body = $this->feed()->latest($user)[0]->getBody();
        self::assertInstanceOf(TranslatableMessage::class, $body);
        self::assertSame(['Starts in 2026'], $this->texts($user));
        self::assertEquals(new \DateTimeImmutable('2026-12-24 20:00 UTC'), $body->getParameters()['at']);
    }

    public function testTheAppHearsAboutNewEntries(): void
    {
        $added = [];
        static::getContainer()->get('event_dispatcher')->addListener(NotificationAdded::class, static function (NotificationAdded $event) use (&$added): void {
            $added[] = [$event->notification->getId(), $event->locale];
        });
        $user = $this->user('nl');
        $this->notifier()->notify($user, NotificationType::Race, new NotificationContent('Hi'));

        self::assertSame([[$this->feed()->latest($user)[0]->getId(), 'nl']], $added);
    }

    #[TestWith(['https://evil.example/'])]
    #[TestWith(['//evil.example/'])]
    #[TestWith(['/\evil.example/'])]
    #[TestWith(['race/1'])]
    public function testItOnlyLinksToPathsOnThisSite(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new NotificationContent('Hi', url: $url);
    }

    public function testAnUnknownTypeIsRefused(): void
    {
        $this->expectExceptionMessage('"typo" is not one of');
        $this->notifier()->notify($this->user(), 'typo', new NotificationContent('Hi'));
    }

    public function testAnAppsChannelTakesThePlaceOfTheBundlesAndAWorkerSends(): void
    {
        $this->boot('custom');
        $user = $this->user('nl');
        $this->notifier()->queue($user, NotificationType::Race, new NotificationContent($this->message('race_won', ['%player%' => 'Max']), url: '/race/1'));

        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertSame([], $this->feed()->latest($user));
        self::assertCount(1, $transport->getSent());
        $message = $transport->getSent()[0]->getMessage();
        self::assertInstanceOf(SendNotification::class, $message);

        static::getContainer()->get(MessageBusInterface::class)->dispatch($message, [new ReceivedStamp('async')]);
        self::assertSame(['Max heeft gewonnen'], $this->texts($user, 'nl'));
        self::assertSame(['race nl'], static::getContainer()->get(SmsChannel::class)->sent);
        self::assertEmailCount(0);

        // Someone who's gone by the time the worker gets to it.
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new SendNotification(999, 'race', 'Hi', null, null, null, true), [new ReceivedStamp('async')]);
        self::assertCount(1, $this->feed()->latest($user));
    }

    private function boot(string $environment): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => $environment]);
        $this->push = InMemoryPushTransport::install(static::getContainer());
        (new SchemaTool($this->em()))->createSchema($this->em()->getMetadataFactory()->getAllMetadata());
    }

    private function user(?string $locale = null, ?string $email = 'player@example.com'): User
    {
        $user = new User($email, $locale);
        $this->em()->persist($user);
        $this->em()->flush();
        static::getContainer()->get(PushSubscriptions::class)->subscribe($user, 'https://fcm.googleapis.com/'.$user->getId(), 'key', 'auth');

        return $user;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function message(string $id, array $parameters): TranslatableMessage
    {
        return new TranslatableMessage($id, $parameters);
    }

    /**
     * @return list<string>
     */
    private function texts(User $user, string $locale = 'en'): array
    {
        $translator = static::getContainer()->get('translator');

        return array_map(static function (AbstractNotification $entry) use ($translator, $locale): string {
            $body = $entry->getBody();

            return $body instanceof TranslatableInterface ? $body->trans($translator, $locale) : $body;
        }, $this->feed()->latest($user));
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function notifier(): Notifier
    {
        return static::getContainer()->get('test.'.Notifier::class);
    }

    private function feed(): NotificationFeed
    {
        return static::getContainer()->get('test.'.NotificationFeed::class);
    }

    private function preferences(): NotificationPreferences
    {
        return static::getContainer()->get('test.'.NotificationPreferences::class);
    }
}
