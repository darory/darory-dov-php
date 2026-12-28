<?php

namespace Darory\Dov;

use Darory\Dov\Exceptions\ConnectionException;
use Darory\Dov\Exceptions\DovException;
use Darory\Dov\Exceptions\VideoNotFoundException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use SplFileInfo;

/**
 * Client for one DOV creator account.
 *
 *     $dov = new Dov(apiKey: getenv('DOV_API_KEY'), origin: 'https://your-site.com');
 *     $video = $dov->upload('/path/lesson.mp4', 'Lesson 1');
 *     echo $dov->embed($video->id, viewerId: '42')->iframe();
 */
class Dov implements DovClient
{
    public const DEFAULT_BASE_URL = 'https://dov.darory.com/api/v1';

    /** The size DOV's own uploader uses; it fits common proxy and PHP upload limits. */
    public const CHUNK_SIZE = 5 * 1024 * 1024;

    protected const CHUNK_ATTEMPTS = 3;

    protected const EXTENSIONS = ['mp4', 'mov', 'mkv', 'webm', 'avi'];

    protected ClientInterface $http;

    /**
     * @param  string  $apiKey  From the DOV dashboard, under Security & API. Keep it secret.
     * @param  string|null  $origin  Your site's URL. Needed for uploads when the account has an Allowed Domains list.
     * @param  float  $timeout  Seconds to wait for a response. Short, because embed() usually runs during a page view.
     * @param  float  $uploadTimeout  Seconds to wait for each upload request. The last one is slow: DOV assembles the file then.
     * @param  ClientInterface|null  $http  A Guzzle client to use instead of the default one (proxies, tests).
     */
    public function __construct(
        protected string $apiKey,
        protected ?string $origin = null,
        protected string $baseUrl = self::DEFAULT_BASE_URL,
        protected float $timeout = 10.0,
        protected bool $verifySsl = true,
        ?ClientInterface $http = null,
        protected int $chunkSize = self::CHUNK_SIZE,
        protected float $uploadTimeout = 120.0,
    ) {
        if (trim($apiKey) === '') {
            throw new InvalidArgumentException('The DOV API key is empty.');
        }

        if ($chunkSize < 1) {
            throw new InvalidArgumentException('The chunk size must be at least 1 byte.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        $this->http = $http ?? new GuzzleClient;
    }

    public function video(string $video): Video
    {
        return Video::fromArray($this->request('GET', '/videos/'.rawurlencode(self::videoId($video))));
    }

    public function exists(string $video): bool
    {
        try {
            $this->video($video);

            return true;
        } catch (VideoNotFoundException) {
            return false;
        }
    }

    public function embed(string $video, string|int|null $viewerId = null, ?string $viewerName = null, ?int $expiresIn = null, array $options = []): EmbedLink
    {
        $query = array_map(fn ($value) => is_bool($value) ? (int) $value : $value, $options);

        foreach (['viewer_id' => $viewerId, 'viewer_name' => $viewerName, 'expires_in' => $expiresIn] as $key => $value) {
            if ($value !== null) {
                $query[$key] = $value;
            }
        }

        return EmbedLink::fromArray($this->request('GET', '/videos/'.rawurlencode(self::videoId($video)).'/embed-link', ['query' => $query]));
    }

    public function upload(string|SplFileInfo $file, string $title, ?callable $onProgress = null): Video
    {
        [$path, $name, $size] = self::inspectFile($file, $title);

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new InvalidArgumentException("The video file [{$path}] can't be read.");
        }

        $chunks = (int) ceil($size / $this->chunkSize);
        $uploadId = bin2hex(random_bytes(16));
        $sent = 0;
        $response = [];

        try {
            for ($index = 0; $index < $chunks; $index++) {
                $contents = (string) stream_get_contents($handle, $this->chunkSize);
                $isLast = $index === $chunks - 1;

                if ($contents === '') {
                    throw new InvalidArgumentException("The video file [{$path}] changed while it was being uploaded.");
                }

                $response = $this->sendChunk([
                    'title' => $title,
                    'upload_id' => $uploadId,
                    'chunk' => (string) $index,
                    'chunks' => (string) $chunks,
                ], $contents, $name, $isLast);

                $sent += strlen($contents);

                if ($onProgress !== null) {
                    $onProgress($sent, $size);
                }
            }
        } finally {
            fclose($handle);
        }

        if (! is_array($response['video'] ?? null)) {
            throw new DovException('DOV received the file but did not return a video.', 0, $response);
        }

        return Video::fromArray($response['video'] + ['embed_url' => $response['embed_url'] ?? null]);
    }

    /**
     * The video ID from an ID or from a DOV URL, e.g. https://dov.darory.com/embed/{id}?signature=...
     */
    public static function videoId(string $video): string
    {
        $video = trim($video);

        if (preg_match('#^https?://#i', $video) === 1) {
            $video = basename((string) parse_url($video, PHP_URL_PATH));
        }

        if ($video === '' || preg_match('/^[A-Za-z0-9_-]+$/', $video) !== 1) {
            throw new InvalidArgumentException('This is not a DOV video ID or URL.');
        }

        return $video;
    }

    /**
     * Check the file before anything is sent.
     *
     * @return array{0: string, 1: string, 2: int} Path, file name and size.
     *
     * @internal
     */
    public static function inspectFile(string|SplFileInfo $file, string $title): array
    {
        if (trim($title) === '') {
            throw new InvalidArgumentException('The video title is empty.');
        }

        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;
        // An uploaded file has a temporary path; its real name comes from the browser
        $name = $file instanceof SplFileInfo && method_exists($file, 'getClientOriginalName')
            ? basename((string) $file->getClientOriginalName())
            : basename($path);

        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("The video file [{$path}] can't be read.");
        }

        if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            throw new InvalidArgumentException('The video must be one of: '.implode(', ', self::EXTENSIONS).'.');
        }

        $size = (int) filesize($path);

        if ($size === 0) {
            throw new InvalidArgumentException("The video file [{$path}] is empty.");
        }

        return [$path, $name, $size];
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     */
    protected function sendChunk(array $fields, string $contents, string $name, bool $isLast): array
    {
        $multipart = [['name' => 'video', 'contents' => $contents, 'filename' => $name]];

        foreach ($fields as $field => $value) {
            $multipart[] = ['name' => $field, 'contents' => $value];
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->request('POST', '/videos/upload', ['multipart' => $multipart, 'timeout' => $this->uploadTimeout]);
            } catch (DovException $exception) {
                $temporary = $exception instanceof ConnectionException || $exception->statusCode() === 429 || $exception->statusCode() >= 500;

                // The last chunk creates the video. If only its response was lost, sending it again
                // would leave a second, broken upload, so that decision is the caller's.
                if ($isLast || ! $temporary || $attempt >= self::CHUNK_ATTEMPTS) {
                    throw $exception;
                }

                usleep($attempt * 500_000);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $options  Guzzle request options.
     * @return array<string, mixed>
     *
     * @throws DovException
     */
    protected function request(string $method, string $path, array $options = []): array
    {
        $options['headers'] = array_filter([
            'Authorization' => 'Bearer '.$this->apiKey,
            'Accept' => 'application/json',
            'Origin' => $this->origin ? rtrim($this->origin, '/') : null,
        ]);
        $options['http_errors'] = false;
        $options['timeout'] ??= $this->timeout;
        $options['connect_timeout'] = min(10, $this->timeout);
        $options['verify'] = $this->verifySsl;

        try {
            $response = $this->http->request($method, $this->baseUrl.$path, $options);
        } catch (GuzzleException $exception) {
            throw new ConnectionException('Could not reach DOV: '.$exception->getMessage(), 0, [], $exception);
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);

        if ($status >= 300 || ! is_array($body)) {
            throw DovException::fromResponse($status, is_array($body) ? $body : []);
        }

        return $body;
    }
}
