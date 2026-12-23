# Changelog

All notable changes to this package are documented in this file.

## [2.4] - 2026-12-24

Read [UPGRADE.md](UPGRADE.md) before updating if you use Amazon SES webhooks: they now need `topic_arns`.

### Security

- Values in a plain-text email template were not escaped, although the email was sent as HTML when open tracking was on or when a value contained a tag. A user could put a link or other markup in, for example, their name, and it reached the recipient as a working link, signed by your app when click tracking was on. This affects every earlier version. Plain-text templates now go out as text plus an escaped HTML part.
- Amazon SES webhooks accepted messages from any AWS account when `notifier.webhooks.ses.topic_arns` was empty, which was the default. An empty list now rejects every SES webhook. The signing certificate is only downloaded from the exact address SNS uses, only for an allowed topic, and at most 10 times a minute.
- `FilamentNotifierPlugin::make()->authorize(...)` limits the dashboard, settings, channels, events, templates and notifications to some panel users. Without it, every user of the panel can open them, as before.
- An SMS connection error stored the full `api_url`, including any token in it, in the notification's `error` column and in the log. The URL is now replaced with `[SMS API URL]`.
- An unsigned click-tracking link was followed when its URL was only the beginning of a URL in the notification, which can be a different host. The whole URL has to match now.
- Mailgun webhooks signed more than a day ago are rejected.
- Requests with an unknown tracking token no longer scan the notifications table.

### Fixed

- Unsubscribing from an event registered only in code showed "You have been unsubscribed", but the emails kept coming. The event now gets a record on Notifier → Events when somebody unsubscribes, so the choice can be stored.
- The Event Channels page could not save a ticked channel, and saving it unchanged removed the channels of every event. It also failed to open when an event had comma separated channels.
- Editing an event removed all of its settings when its channels were stored as a list.
- The Settings page saved without validating. A blank or invalid rate limit became 0 and stopped every notification. Invalid values are now rejected, and a blank limit stored earlier uses the config value.
- Plain-text emails lost their line breaks when open tracking was on.
- Notifications sent inside a database transaction could be picked up by a worker before the commit and stay pending forever. They are now queued after the commit, and not at all when the transaction is rolled back.
- A failed download of the SNS signing certificate was cached for a day, so SES webhooks were rejected until it expired.
- The Save button on the Settings and Event Channels pages touched the form above it.
- A provider error returned as an HTML page, such as a proxy's 502, was stored as raw markup on the notification. Tags, CSS, scripts and extra whitespace are now removed before it is saved.

### Changed

- The Event Channels page is hidden until there is an active event and an active channel. It used to show only a Save button.
- On the Settings page, the email From Address and From Name may be empty (your mail config is used), and the global rate limits and data retention have a minimum of 1.
- `NOTIFIER_SES_TOPIC_ARNS` sets the allowed SNS topics, comma separated.
- The Composer download no longer includes tests, CI config or screenshots. It is about 350 KB instead of about 2.3 MB.

## [2.3] - 2026-12-05

### Fixed

- A notification cancelled while a worker was already handling it could still be sent and end up marked as sent. The worker now only moves a notification to `sending` while it is still pending, so a cancel that lands first always wins.
- Slack and Discord connection errors stored the full webhook URL, which contains the webhook's secret token, in the notification's `error` column and in the log. The URL is now replaced with `[webhook URL]`.
- Plain-text error responses, such as Slack's `channel_not_found`, were recorded as just "Slack returned HTTP 404." The response text is now kept (up to 200 characters).

### Changed

- A driver registered as an instance (`Notifier::extend('pager', new PagerDriver)`) is cloned for each send, so state such as a failure reason no longer carries over to the next send. Class names and closures were already resolved for every send.
- The move to `sending` is now a conditional query rather than an Eloquent update, so Eloquent `updating`/`updated` events on `Notification` no longer fire for it. `NotificationStatusUpdated` is still dispatched.

## [2.2] - 2026-11-29

### Fixed

- Sending to many users no longer writes the same log line once per recipient. "Channel X is not available, active or enabled for the user", "event is inactive", "blocked due to rate limit", "rate limit exceeded" and the missing event and template warnings are now logged once per 5 minutes, and the next line logged says how many were suppressed. A large send used to flood your logs and log-billed services such as Nightwatch. Change the window with `logging.throttle` (`NOTIFIER_LOG_THROTTLE`), or set it to `0` to log every occurrence. Delivery errors are still logged every time.

## [2.1] - 2026-11-29

### Added

- `Notifier::extend('telegram', TelegramDriver::class, 'Telegram')` registers a channel driver from a class, a closure or an instance. Custom types appear in the channel form, the filters and the table. Registering a built-in type replaces its driver.
- A `cancelled` status, `Notifier::cancelScheduled($user, ?$eventKey)`, `Notification::cancel()`, and Cancel / Cancel pending actions in Filament. `Notifier::fake()` supports `cancelScheduled()` and `assertCancelled()`.
- `ReportsFailureReason` and the `RecordsFailureReason` trait. Built-in drivers now record why a send failed ("The recipient has no phone number.", "Slack returned HTTP 404. channel_not_found") instead of "Driver failed to send notification".
- `php artisan notifier:prune --days=` deletes old notification records, keeping anything pending or sending. `notifier.prune.after_days` sets the default.
- Admin settings are cached (`notifier.cache.settings_ttl`, 300 seconds by default) and forgotten when saved.

### Fixed

- Custom channel drivers never delivered. `registerChannel()` stored the driver, but the queue job only knew the built-in types and failed with "No driver found for channel".
- Events and templates switched off in the admin still sent.
- Scheduled, deferred and retried notifications ignored unsubscribes, preference changes and channels switched off after they were queued. They are now checked at delivery and cancelled instead.
- Scheduled notifications reserved a rate-limit slot when scheduled and skipped the limit when sent. In `drop` mode, scheduling more than the limit dropped the extras.
- Deferred and scheduled jobs that waited on the rate limit could expire before their first run when delayed by more than a day.
- Every request and artisan command ran a schema check and a channels query to register channels that nothing read.
- `notifier:cleanup-analytics` updated one row per query.
- `phpunit.xml` used the deprecated `<coverage>` schema.

### Changed

- Queuing a single-channel send runs 6 queries instead of 13. The delivery job runs 9 instead of 7 because of the new delivery-time checks.

## [2.0] - 2026-10-11

### Added

- Filament in-app channel (`in_app`) that delivers to the panel bell icon via `sendToDatabase()`.
- Self-service Notification Preferences page, plus a reusable `<livewire:notifier-preferences />` component.
- Signed one-click unsubscribe links, `List-Unsubscribe` / `List-Unsubscribe-Post` email headers, and a confirmation page.
- Delivery webhooks for Mailgun, Postmark, SES (via SNS), and Twilio, with signature verification.
- Richer delivery statuses (`pending`, `sending`, `sent`, `delivered`, `bounced`, `complained`, `failed`) and a `NotificationStatusUpdated` event.
- Retry with configurable exponential backoff, fallback channels, and Filament "Retry" / "Retry failed" actions.
- Per-user and per-channel rate limits, plus a `defer` mode that queues instead of dropping.
- Signed click-tracking URLs and a host allow-list for unsigned redirects.
- HTML-escaped `{{variable}}` substitution in HTML emails, with `{{{variable}}}` for trusted HTML.
- `Notifier::fake()` with `assertSent`, `assertSentTo`, `assertNotSent`, `assertSentCount`, and related helpers.
- CI generated by [laravel-slipway](https://github.com/usamamuneerchaudhary/laravel-slipway) (`.github/workflows/slipway.yml`).
- `CHANGELOG.md` and `UPGRADE.md`.

### Changed

- PHP 8.3+, Laravel 11–13, and Filament 4–5.
- Push notifications use the FCM HTTP v1 API (service account). The legacy server key no longer works.
- Preferences API routes now require authentication (`auth:sanctum` when Sanctum is installed, otherwise `web` + `auth`).
- `sendNow()` delivers synchronously. `schedule()` queues a notification once, at the scheduled time.
- `sendToChannel()` and `schedule()` honour user preferences.
- Tracking tokens are stored on an indexed column.
- Click-through rate is treated as the primary engagement metric (Apple Mail Privacy Protection inflates opens).

### Fixed

- Scheduled notifications were also dispatched immediately.
- Click tracking could redirect to an arbitrary http(s) host.
- Template variables were inserted unescaped into HTML emails.
- The preferences API had no authentication middleware.
- The preferences page existed but was never registered on the panel.
