<?php

namespace Darory\Dov\Tests\Unit;

use Darory\Dov\Exceptions\InvalidWebhookException;
use Darory\Dov\Webhooks\Webhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WebhookTest extends TestCase
{
    private const BODY = '{"id":"e1","event":"video.ready","data":{"video_id":"abc","status":"ready","duration":5}}';

    public function test_it_reads_a_signed_webhook(): void
    {
        $webhook = Webhook::parse(self::BODY, Webhook::sign(self::BODY, 's'), 's');

        $this->assertSame(['e1', Webhook::READY, 'abc', 5], [$webhook->id, $webhook->event, $webhook->video->id, $webhook->video->duration]);
    }

    public function test_a_ping_has_no_video(): void
    {
        $body = '{"id":"e2","event":"ping","data":{}}';

        $this->assertNull(Webhook::parse($body, Webhook::sign($body, 's'), 's')->video);
    }

    #[DataProvider('invalid')]
    public function test_it_refuses(string $body, string $signature, string $secret): void
    {
        $this->expectException(InvalidWebhookException::class);
        Webhook::parse($body, $signature, $secret);
    }

    public static function invalid(): array
    {
        return [
            'changed body' => [self::BODY.' ', Webhook::sign(self::BODY, 's'), 's'],
            'wrong secret' => [self::BODY, Webhook::sign(self::BODY, 'other'), 's'],
            'no secret' => [self::BODY, Webhook::sign(self::BODY, ''), ''],
            'no signature' => [self::BODY, '', 's'],
            'old' => [self::BODY, Webhook::sign(self::BODY, 's', time() - 301), 's'],
            'not a webhook' => ['[]', Webhook::sign('[]', 's'), 's'],
        ];
    }
}
