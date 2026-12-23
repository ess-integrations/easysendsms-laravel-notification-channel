# easysendsms SMS notification channel for Laravel

Send transactional SMS notifications from a Laravel application using the [easysendsms REST API](https://www.easysendsms.com/rest-api). Use Laravel's native notification system for order updates, billing reminders, account alerts and verification messages.

**Requirements:** PHP 8.3 or newer, Laravel 12 or 13, an easysendsms account, REST API key and permitted sender ID. The package submits SMS; the service may charge SMS credits. It does not create OTPs, confirm handset delivery or implement delivery webhooks.

## Installation

Install with Composer:

```sh
composer require easysendsms/laravel-notification-channel
```

Laravel discovers the service provider automatically. In your application's server-side `.env`, set:

```dotenv
EASYSENDSMS_API_KEY=your_rest_api_key
EASYSENDSMS_SENDER=YourSender
```

Generate a REST API key in your [easysendsms account](https://www.easysendsms.com/) and use a sender approved for your account and destinations. Do not use the HTTP API password or account password.

Configuration is optional to publish:

```sh
php artisan vendor:publish --tag=easysendsms-config
```

This creates `config/easysendsms.php` for adjusting the bounded HTTP timeouts. Refresh cached configuration after changing environment variables.

## Send a notification

Create a Laravel notification (for example, `php artisan make:notification OrderReady`).

```php
<?php

namespace App\Notifications;

use EasySendSms\Laravel\EasySendSmsChannel;
use EasySendSms\Laravel\SmsMessage;
use Illuminate\Notifications\Notification;

class OrderReady extends Notification
{
    public function via(object $notifiable): array
    {
        return [EasySendSmsChannel::class];
    }

    public function toEasySendSms(object $notifiable): SmsMessage
    {
        return SmsMessage::create('Your order is ready for pickup.');
    }
}
```

Add the SMS route to a model using Laravel's `Notifiable` trait:

```php
public function routeNotificationForEasysendsms(
    \Illuminate\Notifications\Notification $notification
): ?string {
    return $this->phone_number;
}
```

Return a single international phone number string containing the country code and digits, with an optional leading `+`. Use verified phone numbers, not a comma-separated list. The channel normalizes the leading `+` for the API. Null or an empty string skips this channel. Other invalid values raise an exception.

Then call:

```php
$user->notify(new \App\Notifications\OrderReady());
```

You may also use an on-demand notification without a model:

```php
use Illuminate\Support\Facades\Notification;
use App\Notifications\OrderReady;

Notification::route('easysendsms', '+12025550123')
    ->notify(new OrderReady());
```

Replace the example number with a consenting test recipient. In tests, fake the API to avoid spending credits.

## Sender and message encoding

The default sender is read from config. You may override it for a specific message:

```php
return SmsMessage::create('مرحبا، طلبك جاهز')
    ->from('Orders')
    ->encoding('1');
```

Encoding defaults to automatic GSM 3.38 or Unicode selection. An explicit `0` requires GSM-compatible text, and `1` forces Unicode. Unicode message length is checked conservatively in UTF-16 code units; GSM extension characters consume two septets. The documented API limit is five concatenated parts. Carrier rules, restrictions and actual charges are determined by the service.

## Receipts, failures and queues

A successful notification submission returns an `EasySendSms\Laravel\SmsReceipt` containing the gateway message ID. It is also available in Laravel's `NotificationSent` event response. **Acceptance does not mean delivery to the handset.**

For documented API errors, the channel raises `SmsSubmissionException`. Its `outcome`, `httpStatus` and `apiCode` contain sanitized metadata. A rejected outcome indicates an explicit documented API rejection or rate-limit response. An unknown outcome means submission may already have succeeded; do not send again blindly. Validation errors throw `InvalidArgumentException` before a request.

Laravel queues are supported through the normal `ShouldQueue` notification mechanism. The channel does not perform automatic HTTP retries. If using a queue, set the job/worker retry policy appropriately (for example a single attempt for this notification) and reconcile unknown outcomes before retrying. A worker retry can duplicate an SMS if it fails after the gateway accepts the message. Keep secrets, message content and phone numbers out of application logs, including Laravel HTTP middleware and event listeners.

## Testing your application

Use `Notification::fake()` to test notification dispatch without sending a message. To test the actual channel transport, use:

```php
use EasySendSms\Laravel\SmsClient;
use Illuminate\Support\Facades\Http;

Http::preventStrayRequests();
Http::fake([
    SmsClient::ENDPOINT => Http::response([
        'status' => 'OK',
        'messageIds' => ['OK: test-receipt'],
    ], 200),
]);
```

Package development tests: `composer install`, then `composer test`.

## Support and documentation

- [easysendsms](https://www.easysendsms.com/)
- [REST API documentation](https://www.easysendsms.com/rest-api)
- Support: support@easysendsms.com
- Security issues: see [SECURITY.md](SECURITY.md).

This independently maintained package is compatible with Laravel's notifications system; it is not an official Laravel product. Licensed under MIT.
