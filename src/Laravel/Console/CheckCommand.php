<?php

namespace Darory\Dov\Laravel\Console;

use Darory\Dov\Exceptions\DovException;
use Darory\Dov\Laravel\DovManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

class CheckCommand extends Command
{
    protected $signature = 'darory-dov:check {video? : A video ID to look up}';

    protected $description = 'Check the DOV API key and print the webhook URL';

    public function handle(DovManager $dov): int
    {
        $video = $this->argument('video');

        try {
            if ($video) {
                $details = $dov->video($video);
                $this->components->twoColumnDetail('Video', (string) $details->title);
                $this->components->twoColumnDetail('Status', (string) $details->status);
            } else {
                // Any answer other than "unauthorized" means the key works
                $dov->exists('00000000-0000-0000-0000-000000000000');
            }
        } catch (InvalidArgumentException|DovException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('API key', '<fg=green>works</>');
        $this->components->twoColumnDetail('Origin', (string) config('darory-dov.origin'));

        if (Route::has('darory-dov.webhook')) {
            $this->components->twoColumnDetail('Webhook URL', route('darory-dov.webhook'));

            if (! config('darory-dov.webhook.secret')) {
                $this->components->warn('Save the webhook URL in the DOV dashboard, then set DOV_WEBHOOK_SECRET to the secret it shows. Until then webhooks are refused.');
            }
        }

        return self::SUCCESS;
    }
}
