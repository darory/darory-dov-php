<?php

namespace Darory\Dov\Testing;

use Darory\Dov\Dov;
use Darory\Dov\DovClient;
use Darory\Dov\EmbedLink;
use Darory\Dov\Exceptions\VideoNotFoundException;
use Darory\Dov\Video;
use PHPUnit\Framework\Assert;
use SplFileInfo;
use Throwable;

/**
 * Stands in for the real client in tests: nothing is sent, uploads and embeds are recorded.
 *
 *     $dov = Dov::fake()->withVideo('lesson-1', 'Lesson 1', duration: 142);
 *     // ... run your code ...
 *     $dov->assertUploaded('Lesson 2');
 */
class FakeDov implements DovClient
{
    /** @var array<string, Video> */
    protected array $videos = [];

    /** @var array<int, Video> */
    protected array $uploads = [];

    /** @var array<int, array{video: string, viewerId: string|int|null, viewerName: ?string, expiresIn: ?int, options: array<string, mixed>}> */
    protected array $embeds = [];

    /** @var array{0: string, 1: ?int}|null */
    protected ?array $uploadResult = null;

    protected ?Throwable $failure = null;

    /**
     * Add a video that exists in the account. Every other video is "not found".
     */
    public function withVideo(string $id, ?string $title = null, ?int $duration = null, string $status = Video::READY, ?string $logoUrl = null): static
    {
        $this->videos[$id] = Video::fromArray([
            'video_id' => $id,
            'title' => $title,
            'status' => $status,
            'duration' => $duration,
            'duration_formatted' => $duration === null ? null : gmdate($duration >= 3600 ? 'H:i:s' : 'i:s', $duration),
            'logo_url' => $logoUrl,
        ]);

        return $this;
    }

    /**
     * Choose the ID and duration the next upload gets.
     */
    public function withUploadResult(string $id, ?int $duration = null): static
    {
        $this->uploadResult = [$id, $duration];

        return $this;
    }

    /**
     * Make every call throw this, e.g. new ConnectionException('Offline').
     */
    public function failWith(?Throwable $exception): static
    {
        $this->failure = $exception;

        return $this;
    }

    public function video(string $video): Video
    {
        $this->failIfAsked();

        return $this->videos[Dov::videoId($video)] ?? throw new VideoNotFoundException('Video not found.', 404);
    }

    public function exists(string $video): bool
    {
        $this->failIfAsked();

        return isset($this->videos[Dov::videoId($video)]);
    }

    public function embed(string $video, string|int|null $viewerId = null, ?string $viewerName = null, ?int $expiresIn = null, array $options = []): EmbedLink
    {
        $details = $this->video($video);
        $this->embeds[] = ['video' => $details->id, 'viewerId' => $viewerId, 'viewerName' => $viewerName, 'expiresIn' => $expiresIn, 'options' => $options];

        return new EmbedLink("https://dov.test/embed/{$details->id}?signature=fake", $expiresIn ?? 7200, $details);
    }

    public function upload(string|SplFileInfo $file, string $title, ?callable $onProgress = null): Video
    {
        $this->failIfAsked();

        // Not the real client's file check: UploadedFile::fake()->create() makes empty files
        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;
        Assert::assertFileExists($path);
        $size = (int) filesize($path);

        [$id, $duration] = $this->uploadResult ?? ['fake-video-'.(count($this->uploads) + 1), null];
        $this->uploadResult = null;
        $this->withVideo($id, $title, $duration, Video::PROCESSING);

        if ($onProgress !== null) {
            $onProgress($size, $size);
        }

        return $this->uploads[] = $this->videos[$id];
    }

    public function assertUploaded(?string $title = null): void
    {
        $titles = array_map(fn (Video $video) => $video->title, $this->uploads);

        $title === null
            ? Assert::assertNotEmpty($titles, 'No video was uploaded to DOV.')
            : Assert::assertContains($title, $titles, "The video [{$title}] was not uploaded to DOV.");
    }

    public function assertNothingUploaded(): void
    {
        Assert::assertCount(0, $this->uploads, 'A video was uploaded to DOV.');
    }

    /**
     * Assert the video was embedded; with $viewerId, that it was for this viewer.
     */
    public function assertEmbedded(string $video, string|int|null $viewerId = null): void
    {
        $matches = array_filter($this->embeds, fn (array $embed) => $embed['video'] === $video
            && ($viewerId === null || (string) $embed['viewerId'] === (string) $viewerId));

        Assert::assertNotEmpty($matches, "The video [{$video}] was not embedded".($viewerId === null ? '.' : " for viewer [{$viewerId}]."));
    }

    protected function failIfAsked(): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
