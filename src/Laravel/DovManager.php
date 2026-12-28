<?php

namespace Darory\Dov\Laravel;

use Darory\Dov\Dov;
use Darory\Dov\DovClient;
use Darory\Dov\EmbedLink;
use Darory\Dov\Testing\FakeDov;
use Darory\Dov\Video;
use GuzzleHttp\ClientInterface;
use InvalidArgumentException;
use SplFileInfo;

/**
 * The client for the configured API key. It is built on first use, so an app without a key still boots.
 */
class DovManager implements DovClient
{
    protected ?DovClient $client = null;

    protected ?FakeDov $fake = null;

    public function __construct(protected ?ClientInterface $http = null) {}

    public function client(): DovClient
    {
        if ($this->fake !== null) {
            return $this->fake;
        }

        if (! $this->isConfigured()) {
            throw new InvalidArgumentException('Set DOV_API_KEY in your .env file.');
        }

        return $this->client ??= $this->build((string) config('darory-dov.api_key'));
    }

    public function isConfigured(): bool
    {
        return $this->fake !== null || (string) config('darory-dov.api_key') !== '';
    }

    /**
     * A client for an API key you store yourself, e.g. one DOV account per customer.
     */
    public function using(string $apiKey): DovClient
    {
        return $this->fake ?? $this->build($apiKey);
    }

    /**
     * Send nothing; record uploads and embeds for assertions instead.
     */
    public function fake(): FakeDov
    {
        return $this->fake = new FakeDov;
    }

    public function video(string $video): Video
    {
        return $this->client()->video($video);
    }

    public function exists(string $video): bool
    {
        return $this->client()->exists($video);
    }

    public function embed(string $video, string|int|null $viewerId = null, ?string $viewerName = null, ?int $expiresIn = null, array $options = []): EmbedLink
    {
        return $this->client()->embed($video, $viewerId, $viewerName, $expiresIn, $options);
    }

    public function upload(string|SplFileInfo $file, string $title, ?callable $onProgress = null): Video
    {
        return $this->client()->upload($file, $title, $onProgress);
    }

    protected function build(string $apiKey): DovClient
    {
        return new Dov(
            apiKey: $apiKey,
            origin: config('darory-dov.origin'),
            baseUrl: (string) (config('darory-dov.base_url') ?: Dov::DEFAULT_BASE_URL),
            timeout: (float) config('darory-dov.timeout', 10),
            verifySsl: (bool) config('darory-dov.verify_ssl', true),
            http: $this->http,
            uploadTimeout: (float) config('darory-dov.upload_timeout', 120),
        );
    }
}
