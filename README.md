# DOV for PHP & Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/darory/dov.svg)](https://packagist.org/packages/darory/dov)
[![PHP Version](https://img.shields.io/packagist/dependency-v/darory/dov/php.svg)](https://packagist.org/packages/darory/dov)
[![License](https://img.shields.io/packagist/l/darory/dov.svg)](LICENSE)

Upload videos to [DOV](https://dov.darory.com), embed the protected player and get a webhook when a video is ready, from any PHP 8.1+ project, with first-class Laravel support (10 to 13).

```php
$video = Dov::upload($request->file('video'), 'Lesson 1');

echo Dov::embed($video->id, viewerId: $user->id, viewerName: $user->name)->iframe();
```

## Contents

- [Installation](#installation)
- [Laravel](#laravel)
  - [Uploading](#uploading)
  - [Showing the player](#showing-the-player)
  - [Video details](#video-details)
  - [Webhooks](#webhooks)
  - [One account per customer](#one-account-per-customer)
  - [Testing](#testing)
- [Plain PHP](#plain-php)
- [Player events in the browser](#player-events-in-the-browser)
- [Errors](#errors)

## Installation

```bash
composer require darory/dov
```

In the DOV dashboard, open **Security & API** and:

1. Generate an API key. Keep it on the server; never send it to the browser.
2. Add your site to **Allowed Embed Domains**. The player only loads on these domains, and uploads are only accepted from them.

## Laravel

```dotenv
DOV_API_KEY=dov_...
```

Then check it:

```bash
php artisan darory-dov:check
```

| Variable | Default | |
| --- | --- | --- |
| `DOV_API_KEY` | | Your API key |
| `DOV_ORIGIN` | `APP_URL` | The domain sent to DOV; must be one of your allowed domains |
| `DOV_WEBHOOK_SECRET` | | See [Webhooks](#webhooks) |
| `DOV_TIMEOUT` | `10` | Seconds to wait for a response |
| `DOV_UPLOAD_TIMEOUT` | `120` | Seconds to wait for each upload request |
| `DOV_BASE_URL` | `https://dov.darory.com/api/v1` | |
| `DOV_VERIFY_SSL` | `true` | Turn off only for a local DOV |

To publish the config file: `php artisan vendor:publish --tag=darory-dov-config`

### Uploading

```php
use Darory\Dov\Laravel\Facades\Dov;

$video = Dov::upload($request->file('video'), 'Lesson 1');   // or a path: '/videos/lesson.mp4'

$lesson->update(['video' => $video->id]);
```

The file is sent in 5 MB chunks straight from disk, so large videos don't use much memory. Upload from a queued job when files are large, and pass a third argument to follow the progress:

```php
Dov::upload($path, 'Lesson 1', fn (int $sent, int $total) => $job->setProgress($sent / $total * 100));
```

Accepted files: mp4, mov, mkv, webm, avi. A chunk that fails is sent again, except the last one, because DOV may already have created the video. If the last one fails, check your dashboard before you upload again.

After the upload DOV converts the video, which can take several minutes. It can be played once its status is `ready`: use the [webhook](#webhooks), or `Dov::video($id)->isReady()`.

### Showing the player

```blade
<x-dov-player :video="$lesson->video" :viewer-id="$user->id" :viewer-name="$user->name">
    The video is not available right now.
</x-dov-player>
```

The text inside is shown if DOV can't be reached or the video doesn't exist. Or get the link yourself:

```php
$link = Dov::embed($lesson->video, viewerId: $user->id, viewerName: $user->name, options: ['watermark' => false]);

$link->url;        // for your own <iframe>
$link->expiresIn;  // seconds
$link->video;      // title, duration, logoUrl...
```

> **Request a new link for every page view and don't cache it.** The first device that opens a link locks it to itself, so a cached link fails for the next viewer, or for the same viewer on another device.

The viewer is shown in the anti-piracy watermark. Links last for the video's duration plus 20%; change that with `expiresIn` (60 seconds to 7 days).

Player options: `watermark`, `controls`, `autoplay`, `dnt` (no watch tracking) and `start` (the second to begin at).

### Video details

```php
$video = Dov::video($id);   // an ID or a DOV URL

$video->title;
$video->status;             // processing, ready or failed
$video->duration;           // 142
$video->durationFormatted;  // 02:22
$video->logoUrl;            // your account's logo, or null; the player already shows it

Dov::exists($id);           // true or false
```

### Webhooks

DOV can call your app when a video is uploaded, ready or failed. The package adds the route for you:

1. Run `php artisan darory-dov:check` to print the webhook URL.
2. Save it in the DOV dashboard under **Security & API → Webhook**.
3. Copy the secret shown there to `DOV_WEBHOOK_SECRET`. Without it, every webhook is refused.
4. Press **Send test** in the dashboard.

Then listen to the events:

```php
use Darory\Dov\Laravel\Events\VideoReady;

Event::listen(function (VideoReady $event) {
    Lesson::where('video', $event->video->id)->update([
        'duration' => $event->video->duration,
        'published' => true,
    ]);
});
```

| Event | When |
| --- | --- |
| `VideoUploaded` | DOV received the file and started converting it |
| `VideoReady` | The video can be played |
| `VideoFailed` | DOV couldn't convert the file; upload it again |

Answer within 10 seconds, so queue slow listeners. DOV retries up to 4 more times over about 20 minutes. A retry has the same `$event->webhook->id`, and events can arrive out of order.

### One account per customer

```php
Dov::using($customer->dov_api_key)->upload($path, 'Lesson 1');
```

### Testing

```php
$dov = Dov::fake()->withVideo('video-id', 'Lesson 1', duration: 142);

// ... run your code; nothing is sent ...

$dov->assertUploaded('Lesson 2');
$dov->assertEmbedded('video-id', viewerId: $user->id);
$dov->assertNothingUploaded();
```

Uploads get made-up IDs; use `withUploadResult('my-id', duration: 142)` to choose. `failWith(new ConnectionException('Offline'))` makes every call throw. `Http::fake()` does not affect this package.

## Plain PHP

```php
use Darory\Dov\Dov;

$dov = new Dov(apiKey: getenv('DOV_API_KEY'), origin: 'https://your-site.com');

$video = $dov->upload('/videos/lesson.mp4', 'Lesson 1');
echo $dov->embed($video->id, viewerId: '42')->iframe();
```

Webhook endpoint:

```php
use Darory\Dov\Exceptions\InvalidWebhookException;
use Darory\Dov\Webhooks\Webhook;

try {
    $webhook = Webhook::parse(
        file_get_contents('php://input'),
        $_SERVER['HTTP_X_DOV_SIGNATURE'] ?? '',
        getenv('DOV_WEBHOOK_SECRET'),
    );
} catch (InvalidWebhookException) {
    http_response_code(403);
    exit;
}

if ($webhook->event === Webhook::READY) {
    // $webhook->video->id can be played
}
```

## Player events in the browser

The player tells your page about its progress, for example to mark a lesson as completed:

```js
window.addEventListener('message', (event) => {
    if (event.origin !== 'https://dov.darory.com') return;

    if (event.data.type === 'dov:timeupdate') {
        console.log(event.data.video_id, event.data.current_time, event.data.duration, event.data.percent);
    }

    if (event.data.type === 'dov:ended') {
        console.log('finished', event.data.video_id);
    }
});
```

These come from the viewer's browser, so don't rely on them for anything a viewer could gain by faking.

## Errors

Every error from DOV extends `Darory\Dov\Exceptions\DovException`, with `statusCode()` and `response()`:

| Exception | Meaning |
| --- | --- |
| `AuthenticationException` | The API key is missing, wrong or revoked |
| `DomainNotAllowedException` | `DOV_ORIGIN` is not one of your allowed domains |
| `VideoNotFoundException` | No such video in your account |
| `InvalidRequestException` | The data was refused; see `errors()` |
| `ConnectionException` | DOV could not be reached |

A missing API key, an unreadable file or an unsupported file type throws `InvalidArgumentException` before anything is sent.

## License

[MIT](LICENSE)
