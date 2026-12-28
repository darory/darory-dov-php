<?php

namespace Darory\Dov\Webhooks;

use Darory\Dov\Exceptions\InvalidWebhookException;
use Darory\Dov\Video;

/**
 * A verified webhook from DOV.
 *
 *     $webhook = Webhook::parse(file_get_contents('php://input'), $_SERVER['HTTP_X_DOV_SIGNATURE'] ?? '', $secret);
 *     if ($webhook->event === Webhook::READY) { ... $webhook->video->id ... }
 */
final class Webhook
{
    public const UPLOADED = 'video.uploaded';

    public const READY = 'video.ready';

    public const FAILED = 'video.failed';

    /** Sent by the "Send test" button; it has no video. */
    public const PING = 'ping';

    /** Older signatures are refused, so a captured request can't be replayed later. */
    public const TOLERANCE = 300;

    /**
     * @param  string  $id  The same when DOV retries a delivery: use it to skip duplicates.
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $id,
        public readonly string $event,
        public readonly ?Video $video,
        public readonly array $payload = [],
    ) {}

    /**
     * Check the signature and read the webhook.
     *
     * @param  string  $body  The raw request body, exactly as received.
     * @param  string  $signature  The X-Dov-Signature header.
     * @param  string  $secret  The webhook secret from the DOV dashboard.
     *
     * @throws InvalidWebhookException
     */
    public static function parse(string $body, string $signature, string $secret): self
    {
        if ($secret === '') {
            throw new InvalidWebhookException('The DOV webhook secret is not set.');
        }

        if (preg_match('/^t=(\d{1,12}),v1=([a-f0-9]{64})$/', $signature, $matches) !== 1
            || ! hash_equals(hash_hmac('sha256', $matches[1].'.'.$body, $secret), $matches[2])) {
            throw new InvalidWebhookException('The DOV webhook signature is wrong.');
        }

        if (abs(time() - (int) $matches[1]) > self::TOLERANCE) {
            throw new InvalidWebhookException('The DOV webhook signature has expired.');
        }

        $payload = json_decode($body, true);

        if (! is_array($payload) || ! is_string($payload['event'] ?? null)) {
            throw new InvalidWebhookException('This is not a DOV webhook.');
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        return new self(
            (string) ($payload['id'] ?? ''),
            $payload['event'],
            isset($data['video_id']) ? Video::fromArray($data) : null,
            $payload,
        );
    }

    /**
     * Sign a body the way DOV does, to test your webhook endpoint.
     */
    public static function sign(string $body, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return "t={$timestamp},v1=".hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
