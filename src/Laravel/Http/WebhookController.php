<?php

namespace Darory\Dov\Laravel\Http;

use Darory\Dov\Exceptions\InvalidWebhookException;
use Darory\Dov\Laravel\Events\VideoFailed;
use Darory\Dov\Laravel\Events\VideoReady;
use Darory\Dov\Laravel\Events\VideoUploaded;
use Darory\Dov\Webhooks\Webhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController
{
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $webhook = Webhook::parse(
                $request->getContent(),
                (string) $request->header('X-Dov-Signature'),
                (string) config('darory-dov.webhook.secret'),
            );
        } catch (InvalidWebhookException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 403);
        }

        $event = match ($webhook->event) {
            Webhook::UPLOADED => VideoUploaded::class,
            Webhook::READY => VideoReady::class,
            Webhook::FAILED => VideoFailed::class,
            default => null,
        };

        if ($event !== null && $webhook->video !== null) {
            event(new $event($webhook->video, $webhook));
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
