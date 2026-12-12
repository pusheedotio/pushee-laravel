# Changelog

All notable changes to `pushee/laravel` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [semantic versioning](https://semver.org/).

## [1.2.0] - 2026-12-12

### Added

- The new resources of `pushee/pushee-php` 1.2 on the `Pushee` facade and `PusheeManager`: `media()` (image upload for `image()`), `recurrences()`, `inAppMessages()`, `inbox()`, `subscriberOperations()`, `whatsapp()` and `attributes()`, plus `notifications()->retryFailed()`, `users()->merge()` and `users()->consent()`.

### Changed

- Requires `pushee/pushee-php` ^1.2.

## [1.1.2]

### Changed

- Tested with PHPUnit 13 on Laravel 11, 12 and 13. No API change.

## [1.1.1]

### Fixed

- Installs in new Laravel 13 applications, which come with `guzzlehttp/psr7` 3: the package now accepts `guzzlehttp/psr7` 2 or 3.

## [1.1.0]

### Changed

- `PusheeMessage::url($link)` sets the notification's `launch_url`, which the Pushee SDKs open when the notification is tapped. Before, it put the link into `data.deep_link`; pass the key (`url($link, 'deep_link')`) to keep that.

## [1.0.0]

### Added

- `pushee` notification channel (`PusheeChannel`) with the fluent `PusheeMessage` builder for every field of `POST /api/v1/notifications`.
- Routing with `routeNotificationForPushee()` (external ids, subscriber ids, segments, filters or a `PusheeRoute`), on-demand notifications and a configurable fallback to the model key.
- Idempotency keys derived from the notification id and the recipient: queued retries never send twice.
- `PusheeNotificationSent` and `PusheeNotificationFailed` events; failures also dispatch Laravel's `NotificationFailed`.
- `Pushee` facade: direct sends, every SDK resource, several projects, `identityHash()`.
- Optional webhook route with the `pushee.signature` middleware, de-duplication and `PusheeWebhookReceived` / `pushee.{type}` events.
- Requests go through Laravel's HTTP client (`Http::fake()` works); waits use `Sleep` (`Sleep::fake()` works).
- Supports Laravel 11, 12 and 13 (`composer test:matrix`).
