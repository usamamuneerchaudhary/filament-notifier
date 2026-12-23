# Security Policy

## Supported versions

| Version | Supported |
| --- | --- |
| 2.x | Yes |
| 1.x | No |

## Reporting a vulnerability

Please email hello@usamamuneer.me rather than opening a public issue. You should
get an acknowledgement within 72 hours and an assessment within a week.

Include the affected version, a description of the impact, and steps to
reproduce.

## Notes for auditors

These areas are worth the closest look:

- **Public links.** Click-tracking and unsubscribe URLs are signed routes.
  Links that cannot be vouched for go through a separate, stricter redirect.
- **Provider webhooks.** Delivery webhooks run without session or CSRF
  middleware, so each handler verifies the provider's signature itself. SES
  also needs an allowed SNS topic.
- **Admin pages.** Every panel user can open them unless the plugin is given an
  `authorize()` condition.
- **Preferences API.** `GET`/`PUT /api/notifier/preferences` requires a
  signed-in user (see `notifier.api.middleware`).
- **Stored errors.** Delivery failures are saved on the notification and shown
  in the admin. Webhook URLs and the SMS API URL are replaced with a label before saving.
