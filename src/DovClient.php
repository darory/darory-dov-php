<?php

namespace Darory\Dov;

use Darory\Dov\Exceptions\VideoNotFoundException;
use SplFileInfo;

/**
 * What the real client and the test fake have in common. Type-hint this to accept either.
 */
interface DovClient
{
    /**
     * A video's details.
     *
     * @param  string  $video  The video ID, or a DOV URL that ends with it.
     *
     * @throws VideoNotFoundException
     */
    public function video(string $video): Video;

    /**
     * Whether the video exists in your account.
     */
    public function exists(string $video): bool;

    /**
     * A signed link for the player iframe.
     *
     * The first device that opens a link locks it to itself, so request a new one
     * for every page view: don't cache it or share it between viewers.
     *
     * @param  string|int|null  $viewerId  Shown in the watermark and in watch reports, e.g. the student's ID or email.
     * @param  int|null  $expiresIn  Seconds, from 60 to 604800 (7 days). Default: the video's duration + 20%.
     * @param  array<string, bool|int|string>  $options  Player options: watermark, controls, autoplay, dnt, start.
     */
    public function embed(string $video, string|int|null $viewerId = null, ?string $viewerName = null, ?int $expiresIn = null, array $options = []): EmbedLink;

    /**
     * Upload a video file. It is read from disk in small chunks, so its size doesn't affect memory.
     * The returned video is still being converted: wait for the video.ready webhook, or check video($id)->isReady().
     *
     * @param  string|SplFileInfo  $file  A path, or a file object such as Laravel's UploadedFile.
     * @param  (callable(int $sentBytes, int $totalBytes): void)|null  $onProgress
     */
    public function upload(string|SplFileInfo $file, string $title, ?callable $onProgress = null): Video;
}
