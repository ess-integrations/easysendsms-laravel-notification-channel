<?php

declare(strict_types=1);

namespace EasySendSms\Laravel\Tests;

use EasySendSms\Laravel\EasySendSmsChannel;
use EasySendSms\Laravel\EasySendSmsServiceProvider;
use EasySendSms\Laravel\SmsClient;
use EasySendSms\Laravel\SmsMessage;
use EasySendSms\Laravel\SmsReceipt;
use EasySendSms\Laravel\SmsSubmissionException;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SmsChannelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [EasySendSmsServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('easysendsms.api_key', 'mock-key-not-real');
        config()->set('easysendsms.sender', 'Notify');
        Http::preventStrayRequests();
    }

    public function test_native_notification_dispatch_uses_expected_json_and_emits_receipt(): void
    {
        Http::fake([SmsClient::ENDPOINT => Http::response(['status' => 'OK', 'scheduled' => 'Now', 'messageIds' => ['OK: test-id-1']], 200)]);
        Event::fake([NotificationSent::class]);
        NotificationFacade::route('easysendsms', '+12025550123')->notify(new OrderReadyNotification());

        Http::assertSent(function (Request $request): bool {
            return $request->url() === SmsClient::ENDPOINT
                && $request->method() === 'POST'
                && $request->hasHeader('apikey', 'mock-key-not-real')
                && $request->hasHeader('Accept', 'application/json')
                && str_contains($request->header('Content-Type')[0], 'application/json')
                && $request->data() === ['from' => 'Notify', 'to' => '12025550123', 'text' => 'Your order is ready.', 'type' => '0'];
        });
        Http::assertSentCount(1);
        Event::assertDispatched(NotificationSent::class, fn ($event): bool => $event->response instanceof SmsReceipt && $event->response->messageId === 'test-id-1');
    }

    public function test_notifiable_model_route_and_sender_override(): void
    {
        Http::fake([SmsClient::ENDPOINT => Http::response(['status' => 'OK', 'messageIds' => ['OK: receipt-2']])]);
        $notifiable = new class {
            use Notifiable;
            public function routeNotificationForEasysendsms(Notification $notification): string
            {
                return '+12025550124';
            }
        };
        $notification = new class extends Notification {
            public function toEasySendSms(object $notifiable): SmsMessage
            {
                return SmsMessage::create('مرحبا')->from('Orders');
            }
        };
        $receipt = $this->app->make(EasySendSmsChannel::class)->send($notifiable, $notification);
        self::assertSame('receipt-2', $receipt->messageId);
        Http::assertSent(fn (Request $request) => $request['type'] === '1' && $request['from'] === 'Orders' && $request['to'] === '12025550124');
    }

    public function test_missing_route_skips_submission(): void
    {
        Http::fake();
        $this->assertNull($this->app->make(EasySendSmsChannel::class)->send(new AnonymousNotifiable(), new OrderReadyNotification()));
        Http::assertNothingSent();
    }

    public function test_invalid_route_does_not_send(): void
    {
        Http::fake();
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->app->make(EasySendSmsChannel::class)->send((new AnonymousNotifiable())->route('easysendsms', ['12025550123']), new OrderReadyNotification());
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_missing_api_key_does_not_send(): void
    {
        Http::fake();
        config()->set('easysendsms.api_key', '');
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->app->make(SmsClient::class)->send('12025550123', SmsMessage::create('Hello'));
        } finally {
            Http::assertNothingSent();
        }
    }

    #[DataProvider('failures')]
    public function test_error_response_is_sanitized_and_never_retried(mixed $body, int $status, string $outcome, ?int $code): void
    {
        Http::fake([SmsClient::ENDPOINT => Http::response($body, $status)]);
        try {
            $this->app->make(SmsClient::class)->send('12025550123', SmsMessage::create('Hello'));
            self::fail('Expected a submission exception.');
        } catch (SmsSubmissionException $e) {
            self::assertSame($outcome, $e->outcome);
            self::assertSame($status, $e->httpStatus);
            self::assertSame($code, $e->apiCode);
            self::assertStringNotContainsString('mock-key-not-real', $e->getMessage());
            self::assertStringNotContainsString('sensitive', $e->getMessage());
            self::assertStringNotContainsString('12025550123', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
        Http::assertSentCount(1);
    }

    public static function failures(): array
    {
        return [
            'invalid key' => [['error' => 4003, 'description' => 'sensitive mock-key-not-real'], 401, 'rejected', 4003],
            'insufficient balance' => [['error' => 4015], 402, 'rejected', 4015],
            'rate limited' => ['sensitive', 429, 'rejected', null],
            'validation inside OK HTTP' => [['error' => 4012], 200, 'rejected', 4012],
            'recipient rejected in receipt' => [['status' => 'OK', 'messageIds' => ['ERR: 4012']], 200, 'rejected', 4012],
            'vendor internal error' => [['error' => 4008], 500, 'unknown', 4008],
            'service unavailable' => [['error' => 4009], 503, 'unknown', 4009],
            'HTTP timeout' => ['sensitive', 408, 'unknown', null],
            'redirect' => ['sensitive', 302, 'unknown', null],
            'non-JSON' => ['sensitive', 200, 'unknown', null],
            'missing id' => [['status' => 'OK', 'messageIds' => []], 200, 'unknown', null],
            'unmatched id count' => [['status' => 'OK', 'messageIds' => ['OK: id1', 'OK: id2']], 200, 'unknown', null],
            'unknown status' => [['status' => 'FAILED', 'messageIds' => ['OK: id1']], 200, 'unknown', null],
            'malformed id' => [['status' => 'OK', 'messageIds' => ['OK: sensitive invalid id']], 200, 'unknown', null],
        ];
    }

    public function test_connection_error_is_unknown_and_sanitized(): void
    {
        Http::fake([SmsClient::ENDPOINT => Http::failedConnection('sensitive mock-key-not-real')]);
        try {
            $this->app->make(SmsClient::class)->send('12025550123', SmsMessage::create('Hello'));
            self::fail('Expected a submission exception.');
        } catch (SmsSubmissionException $e) {
            self::assertSame('unknown', $e->outcome);
            self::assertNull($e->httpStatus);
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString('sensitive', $e->getMessage());
        }
    }
}

final class OrderReadyNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return [EasySendSmsChannel::class];
    }

    public function toEasySendSms(object $notifiable): string
    {
        return 'Your order is ready.';
    }
}
