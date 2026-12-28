<?php

namespace Darory\Dov\Tests\Laravel;

use Darory\Dov\Dov as Client;
use Darory\Dov\DovClient;
use Darory\Dov\Exceptions\AuthenticationException;
use Darory\Dov\Exceptions\ConnectionException;
use Darory\Dov\Exceptions\VideoNotFoundException;
use Darory\Dov\Laravel\Events\VideoFailed;
use Darory\Dov\Laravel\Events\VideoReady;
use Darory\Dov\Laravel\Events\VideoUploaded;
use Darory\Dov\Laravel\Facades\Dov;
use Darory\Dov\Webhooks\Webhook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

class LaravelTest extends TestCase
{
    private function webhook(string $event, string $secret = 'hook-secret')
    {
        $body = json_encode(['id' => 'e', 'event' => $event, 'data' => $event === 'ping' ? (object) [] : ['video_id' => 'abc', 'status' => 'ready']]);

        return $this->call('POST', '/darory-dov/webhook', server: [
            'HTTP_X_DOV_SIGNATURE' => Webhook::sign($body, $secret),
            'CONTENT_TYPE' => 'application/json',
        ], content: $body);
    }

    public function test_the_webhook_fires_events(): void
    {
        Event::fake();

        foreach (['video.uploaded', 'video.ready', 'video.failed', 'ping'] as $event) {
            $this->webhook($event)->assertOk();
        }

        Event::assertDispatchedTimes(VideoUploaded::class, 1);
        Event::assertDispatchedTimes(VideoFailed::class, 1);
        Event::assertDispatched(VideoReady::class, fn (VideoReady $event) => $event->video->id === 'abc');
    }

    public function test_the_webhook_refuses_a_wrong_signature_and_a_missing_secret(): void
    {
        Event::fake();
        $this->webhook('video.ready', 'wrong')->assertForbidden();

        config(['darory-dov.webhook.secret' => null]);
        $this->webhook('video.ready', '')->assertForbidden();

        Event::assertNotDispatched(VideoReady::class);
    }

    public function test_the_client_is_resolved_from_config(): void
    {
        $this->assertInstanceOf(Client::class, Dov::client());
        $this->assertInstanceOf(Client::class, Dov::using('customer-key'));
        $this->assertInstanceOf(DovClient::class, app(DovClient::class));
    }

    public function test_a_missing_key_is_reported_on_first_use(): void
    {
        config(['darory-dov.api_key' => null]);
        $this->assertFalse(Dov::isConfigured());

        $this->expectException(InvalidArgumentException::class);
        Dov::video('abc');
    }

    public function test_the_fake_records_uploads_and_embeds(): void
    {
        $dov = Dov::fake()->withVideo('abc', 'Lesson', 142);
        $dov->assertNothingUploaded();

        $video = Dov::upload(UploadedFile::fake()->createWithContent('a.mp4', 'x'), 'New');
        $this->assertTrue(Dov::video($video->id)->isProcessing());
        $dov->withUploadResult('chosen', 60);
        $this->assertSame('chosen', Dov::upload(UploadedFile::fake()->create('b.mp4', 10), 'Second')->id);
        $this->assertSame(60, Dov::video('chosen')->duration);
        Dov::embed('abc', viewerId: 7);

        $this->assertSame('02:22', Dov::video('abc')->durationFormatted);
        $this->assertFalse(Dov::exists('other'));
        $dov->assertUploaded('New');
        $dov->assertEmbedded('abc', '7');

        $this->expectException(VideoNotFoundException::class);
        Dov::embed('other');
    }

    public function test_the_player_component(): void
    {
        $dov = Dov::fake()->withVideo('abc', 'Lesson');

        $html = Blade::render('<x-dov-player video="abc" :viewer-id="7" :options="[\'watermark\' => false]" class="rounded" />');
        $this->assertStringContainsString('src="https://dov.test/embed/abc?signature=fake"', $html);
        $this->assertStringContainsString('class="rounded"', $html);
        $dov->assertEmbedded('abc', 7);

        $dov->failWith(new ConnectionException('Offline'));
        $html = Blade::render('<x-dov-player video="abc">Try again later</x-dov-player>');
        $this->assertSame('Try again later', trim($html));
    }

    public function test_the_check_command(): void
    {
        $dov = Dov::fake()->withVideo('abc', 'Lesson');
        $this->artisan('darory-dov:check')->expectsOutputToContain('darory-dov/webhook')->assertSuccessful();
        $this->artisan('darory-dov:check', ['video' => 'abc'])->expectsOutputToContain('Lesson')->assertSuccessful();

        $dov->failWith(new AuthenticationException('Unauthorized. Invalid API Key.', 401));
        $this->artisan('darory-dov:check')->expectsOutputToContain('Invalid API Key')->assertFailed();
    }
}
