# Upgrade Guide

## 2.3 to 2.4

2.4 has no migrations and no breaking API changes:

```bash
composer require usamamuneerchaudhary/filament-notifier:^2.4
```

Some behaviour changed:

- **Amazon SES webhooks need an allowed topic.** If you use them, set your SNS topic ARN before you deploy. Without it, every SES webhook is rejected with a 403 and a warning is logged.

  ```env
  NOTIFIER_SES_TOPIC_ARNS=arn:aws:sns:us-east-1:123456789012:ses-events
  ```

  If you published `config/notifier.php`, it does not read this variable yet. Set `webhooks.ses.topic_arns` in the file instead.

- **Decide who may manage notifications.** Every user of the panel can open the Notifier pages, including channel credentials and sent messages. If your panel is not only for admins, limit them:

  ```php
  FilamentNotifierPlugin::make()->authorize(fn ($user) => $user->is_admin)
  ```

- **Check your events' channels.** Saving the Event Channels page used to remove the channels of every event, which then went out by email only. Open Notifier → Event Channels once and tick what is missing.
- **Plain-text email templates** are sent as text with an escaped HTML copy when open tracking is on. HTML in an ordinary `{{variable}}` shows up as text. Use an HTML template or `{{{variable}}}` for HTML you trust. Emails queued before the update are sent as they were rendered.
- **Notifications sent inside a transaction** are queued after it commits.
- **Old SMS errors may contain your API URL.** If its address includes a token, clear those values and rotate the token:

  ```sql
  UPDATE notifier_notifications SET error = 'SMS request failed.'
  WHERE error LIKE 'SMS request failed:%';
  ```

Laravel 11 stopped receiving security fixes in March 2026. 2.x still allows it, but it is no longer tested in CI. Plan to move to Laravel 12 or 13; a future 3.0 will drop Laravel 11.

## 2.2 to 2.3

2.3 has no migrations and no breaking API changes:

```bash
composer require usamamuneerchaudhary/filament-notifier:^2.3
```

- **Old error messages may contain webhook URLs.** Before 2.3, a Slack or Discord connection error stored the full webhook URL in `notifier_notifications.error`. If that matters to you, clear those values or rotate the webhooks:

  ```sql
  UPDATE notifier_notifications SET error = 'Webhook request failed.'
  WHERE error LIKE '%hooks.slack.com%' OR error LIKE '%discord.com/api/webhooks%';
  ```

- **Driver instances are cloned per send.** If you registered a driver as an instance and relied on it keeping state between sends, register a class name or a closure that returns a shared service instead.
- **Model events.** If you listen for Eloquent `updated` events on `Notification` to see the move to `sending`, listen for `NotificationStatusUpdated` instead.

## 2.0 to 2.1

2.1 has no migrations and no breaking API changes. Update the package:

```bash
composer require usamamuneerchaudhary/filament-notifier:^2.1
```

Three behaviour changes are worth knowing about:

- **Delivery-time checks.** A queued notification is cancelled, rather than sent, when the recipient has since turned that channel off for the event, or when an admin has switched off the event or channel. It ends up with the new `cancelled` status and the reason in `error`. If you filter on `status`, include `cancelled` where it matters.
- **Inactive events and templates no longer send.** Check Notifier → Events and Templates before upgrading if you rely on an inactive record still sending.
- **Scheduled notifications and rate limits.** A scheduled notification takes its rate-limit slot when it is sent. If the limit is full, it waits for a slot even in `drop` mode, rather than being dropped.

Settings reads are now cached for 5 minutes. If you run several servers on a per-server cache store (`file` or `array`), admin changes can take up to that long to reach the other servers. Use a shared store, or set `NOTIFIER_SETTINGS_CACHE_TTL=0`.

If you registered custom drivers with `registerChannel()`, they now actually deliver. Switching to `Notifier::extend()` is optional.


## 1.5 to 2.0

2.0 is additive at the database layer. Run the new migrations after updating the package. A few configuration and environment requirements changed.

### Requirements

| | 1.5 | 2.0 |
| --- | --- | --- |
| PHP | 8.2+ | **8.3+** |
| Laravel | 11, 12, 13 | 11, 12, 13 |
| Filament | 4 or 5 | 4 or 5 |

### 1. Update the package

```bash
composer require usamamuneerchaudhary/filament-notifier:^2.0
php artisan vendor:publish --tag=notifier-migrations
php artisan migrate
```

New columns on `notifier_notifications`: `tracking_token`, `event_key`, `attempts`, `next_retry_at`, `delivered_at`, `bounced_at`, `complained_at`, `provider_message_id`, `fallback_for_notification_id`. Existing `data.tracking_token` values are copied onto the new column.

### 2. PHP 8.3

Laravel 13 already requires PHP 8.3. If you are still on Laravel 11 or 12 with PHP 8.2, upgrade PHP before installing 2.0.

### 3. Authenticate the preferences API

`GET`/`PUT /api/notifier/preferences` now requires a signed-in user. The default middleware is `api` + `auth:sanctum` when Laravel Sanctum is installed, otherwise `web` + `auth`. Override it:

```php
// config/notifier.php
'api' => [
    'middleware' => ['api', 'auth:sanctum'],
],
```

Unauthenticated calls that previously 500 now return 401 or a login redirect.

### 4. Push (FCM)

The legacy `https://fcm.googleapis.com/fcm/send` server-key API is gone. Replace `firebase_server_key` on the Push channel with:

- `firebase_project_id`
- `firebase_service_account` (the service account JSON, or an absolute path to it)

The device token is still read from `$user->fcm_token` or `$user->push_token`.

### 5. Click tracking redirects

New tracking links are signed. Unsigned legacy links only redirect to:

- a URL that already appeared in that notification, or
- the application host, or
- hosts listed in `config('notifier.tracking.allowed_hosts')`

Everything else redirects home. Re-send important emails if you still rely on unsigned tracking links to third-party hosts.

### 6. HTML templates

`{{variable}}` in HTML emails is now escaped. Use `{{{variable}}}` only for trusted HTML.

### 7. Rate limiting

Exceeding a limit still **drops** the notification by default. To queue it instead:

```env
NOTIFIER_RATE_LIMIT_MODE=defer
```

Optional extra limits (`max_per_user_per_hour`, `max_per_user_per_day`, `max_per_channel_per_minute`) default to off (`0`).

### 8. In-app channel

To use Filament's bell icon:

```bash
php artisan make:notifications-table
php artisan migrate
```

Then add `->databaseNotifications()` to the panel. `notifier:install` warns if the `notifications` table is missing.

### 9. Preferences page

The panel now shows **Notification Preferences** for signed-in users. Hide it with:

```php
FilamentNotifierPlugin::make()->preferencesPage(false)
```

Embed the same UI outside Filament with `<livewire:notifier-preferences />`.

### 10. `Notifier::fake()`

Host-app tests can swap the real manager:

```php
use Usamamuneerchaudhary\Notifier\Facades\Notifier;

$fake = Notifier::fake();

// ... code that calls Notifier::send()

$fake->assertSent('user.registered');
$fake->assertSentTo($user, 'user.registered');
$fake->assertSentCount(1);
```

### 11. CI

The GitHub Actions workflow is generated by [laravel-slipway](https://github.com/usamamuneerchaudhary/laravel-slipway). Do not edit `.github/workflows/slipway.yml` by hand. Change `slipway.php` and run `composer slipway:compile`.
