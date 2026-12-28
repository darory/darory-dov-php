<?php

namespace Darory\Dov\Laravel\Events;

use Darory\Dov\Video;
use Darory\Dov\Webhooks\Webhook;

/**
 * DOV could not convert a video. It has to be uploaded again.
 */
class VideoFailed
{
    public function __construct(public readonly Video $video, public readonly Webhook $webhook) {}
}
