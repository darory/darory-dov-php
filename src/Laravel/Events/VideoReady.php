<?php

namespace Darory\Dov\Laravel\Events;

use Darory\Dov\Video;
use Darory\Dov\Webhooks\Webhook;

/**
 * A video finished converting and can be played.
 */
class VideoReady
{
    public function __construct(public readonly Video $video, public readonly Webhook $webhook) {}
}
