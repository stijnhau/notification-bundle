# StijnhauNotificationBundle

In-app notifications for Symfony apps: a list per user, browser push and email, with a preference per type and channel. Made for [CityWars](https://github.com/stijnhau/CityWars), [Crime-Life](https://github.com/stijnhau/Crime-life) and [F1Manager](https://github.com/stijnhau/F1Manager).

| Piece | What it does |
|---|---|
| `Notifier` | `notify()`, `notifyAll()`, and `queue()` to send from a worker |
| `NotificationContent` | Body, title, link and tag |
| `NotificationFeed` | The list: `latest()`, `query()` to paginate, `find()`, `countUnread()`, `markRead()`, `markAllRead()`, `clear()` |
| `NotificationPreferences` | Which types a user wants on which channel: `wanted()` and `update()` for a settings form |
| `Channel\NotificationChannelInterface` | The list, push and email; implement it to add or replace one |
| `Event\NotificationAdded` | A new entry in someone's list, for live updates |
| `Model\AbstractNotification` | Mapped superclass of the app's entity |

Push goes through [stijnhau/push-bundle](https://github.com/stijnhau/push-bundle). The pages, the bell and the settings form stay in the app.

## Install

```bash
composer require stijnhau/notification-bundle
```

Without Flex, register `Stijnhau\NotificationBundle\StijnhauNotificationBundle` in `config/bundles.php`. Set up stijnhau/push-bundle as well; without VAPID keys push is simply off.

```php
enum NotificationType: string
{
    case RaceResults = 'race_results';
}

#[ORM\Entity]
#[ORM\Index(fields: ['user', 'updatedAt'])]
#[ORM\Index(fields: ['user', 'tag'])]
class Notification extends AbstractNotification
{
}

class User implements NotificationUserInterface
{
    use NotificationUserTrait; // the preferences column

    // getId() and getLocale() too

    public function getNotificationEmail(): ?string
    {
        return $this->verified ? $this->email : null; // null: no emails
    }
}
```

Override the trait's `acceptsNotifications()` to send nothing at all to, say, a deleted account.

```yaml
# config/packages/stijnhau_notification.yaml
stijnhau_notification:
    type_class: App\Enum\NotificationType
    default_title: My App                        # of a push or email without a title of its own
    # The rest is optional; these are the defaults.
    user_class: App\Entity\User
    notification_class: App\Entity\Notification
    feed_size: 50                                # entries a user keeps; null: all
    opt_in_channels: [email]                     # off until the user turns a type on
    email:
        template: ~                              # null: no emails from the bundle
        from: ~                                  # default: the mailer's
    messenger_transport: ~                       # e.g. async: queue() sends from a worker
```

Then `bin/console make:migration`.

## Sending

```php
$this->notifier->notify($user, NotificationType::RaceResults, new NotificationContent(
    t('race.finished', ['race' => $race->getName(), 'position' => 3]),
    title: t('race.results'),
    url: $this->urls->generate('race_show', ['id' => $race->getId()]),
    tag: 'race-'.$race->getId(),
));
```

- Texts are stored untranslated with their parameters, so the list is in the language of whoever reads it. Parameters can be scalars, dates and other `TranslatableMessage`s. Any other `TranslatableInterface`, such as an enum, is translated when it's sent.
- A newer notification with the same tag replaces the older one and is unread again. With `replacesInFeed: false` only push does that.
- `url` must be a path on this site.
- `notify()` flushes the entity manager. In a Doctrine event use `queue()`, with a `messenger_transport`.
- A push or email that fails is logged and doesn't stop the rest.

## Showing the list

```twig
{% for notification in notifications %} {# $feed->latest($user) #}
    <a href="{{ path('notification_open', {id: notification.id}) }}">{{ notification.body|trans }}</a>
{% endfor %}
```

`$feed->find($user, $id)` only finds the user's own entries.

## Preferences

A user has every type on every channel, except the `opt_in_channels`. Only what differs is saved, so a type added later starts at its default.

```php
$preferences->wanted($user);                            // ['feed' => ['race_results'], 'push' => [...], 'email' => []]
$preferences->update($user, ['email' => ['race_results']]); // other channels stay as they are
```

Channels that aren't set up on the server aren't in `wanted()`.

## The email

The template gets `user`, `type`, `title`, `body` (both translated) and `url` (absolute, or null).

## A channel of your own

Any service that implements `NotificationChannelInterface` is a channel. Give it the name `feed`, `push` or `email` to replace that one, for a daily digest instead of an email each time, say.

## Tests

```bash
composer install
vendor/bin/phpunit
```
