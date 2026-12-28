<?php

namespace Darory\Dov\Laravel\View;

use Darory\Dov\EmbedLink;
use Darory\Dov\Exceptions\DovException;
use Darory\Dov\Laravel\DovManager;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * <x-dov-player :video="$lesson->video" :viewer-id="$user->id" :viewer-name="$user->name" />
 */
class Player extends Component
{
    public ?EmbedLink $link = null;

    /**
     * @param  array<string, bool|int|string>  $options
     */
    public function __construct(DovManager $dov, string $video, string|int|null $viewerId = null, ?string $viewerName = null, ?int $expiresIn = null, array $options = [])
    {
        try {
            $this->link = $dov->embed($video, $viewerId, $viewerName, $expiresIn, $options);
        } catch (DovException $exception) {
            // Show the slot instead of breaking the whole page
            report($exception);
        }
    }

    public function render(): View
    {
        return view('darory-dov::components.player');
    }
}
