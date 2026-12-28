<?php

namespace Darory\Dov\Laravel\Facades;

use Darory\Dov\DovClient;
use Darory\Dov\EmbedLink;
use Darory\Dov\Laravel\DovManager;
use Darory\Dov\Testing\FakeDov;
use Darory\Dov\Video;
use Illuminate\Support\Facades\Facade;

/**
 * @method static Video video(string $video)
 * @method static bool exists(string $video)
 * @method static EmbedLink embed(string $video, string|int|null $viewerId = null, ?string $viewerName = null, ?int $expiresIn = null, array $options = [])
 * @method static Video upload(string|\SplFileInfo $file, string $title, ?callable $onProgress = null)
 * @method static DovClient using(string $apiKey)
 * @method static bool isConfigured()
 *
 * @see DovManager
 */
class Dov extends Facade
{
    /**
     * Send nothing during the test; assert on what would have been sent.
     */
    public static function fake(): FakeDov
    {
        return static::getFacadeRoot()->fake();
    }

    protected static function getFacadeAccessor(): string
    {
        return DovManager::class;
    }
}
