<?php

namespace Darory\Dov\Laravel\Events;

use Darory\Dov\Video;
use Darory\Dov\Webhooks\Webhook;

/**
 * DOV received a video and started converting it.
 */
class VideoUploaded
{
    public function __construct(public readonly Video $video, public readonly Webhook $webhook) {}
}
