<?php

namespace Darory\Dov\Tests\Unit;

use Darory\Dov\Dov;
use Darory\Dov\Exceptions\AuthenticationException;
use Darory\Dov\Exceptions\ConnectionException;
use Darory\Dov\Exceptions\DomainNotAllowedException;
use Darory\Dov\Exceptions\DovException;
use Darory\Dov\Exceptions\InvalidRequestException;
use Darory\Dov\Exceptions\VideoNotFoundException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DovTest extends TestCase
{
    /** @var array<int, array{request: Request}> */
    private array $history = [];

    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/dov-'.bin2hex(random_bytes(4)).'.mp4';
        file_put_contents($this->file, 'AAAABBBBCC');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    private function dov(mixed ...$responses): Dov
    {
        $stack = HandlerStack::create(new MockHandler(array_map(
            fn ($response) => is_array($response) ? new Response($response[0], [], json_encode($response[1])) : $response,
            $responses,
        )));
        $stack->push(Middleware::history($this->history));

        return new Dov('key', 'https://school.com/', 'https://dov.test/api/v1/', http: new Client(['handler' => $stack]), chunkSize: 4);
    }

    private function body(int $index): string
    {
        return (string) $this->history[$index]['request']->getBody();
    }

    private function field(int $index, string $name): ?string
    {
        preg_match('/name="'.$name.'"(?:;[^\r\n]*)?\r\n(?:[^\r\n]+\r\n)*\r\n(.*?)\r\n--/s', $this->body($index), $matches);

        return $matches[1] ?? null;
    }

    public function test_it_gets_a_video(): void
    {
        $video = $this->dov([200, ['valid' => true, 'video_id' => 'abc', 'title' => 'T', 'duration' => 142, 'duration_formatted' => '02:22', 'status' => 'ready', 'logo_url' => 'https://dov.test/logo.png']])
            ->video('https://dov.darory.com/embed/abc?signature=x');

        $this->assertSame(['abc', 'T', 142, '02:22', true], [$video->id, $video->title, $video->duration, $video->durationFormatted, $video->isReady()]);
        $this->assertSame('https://dov.test/logo.png', $video->logoUrl);

        $request = $this->history[0]['request'];
        $this->assertSame('https://dov.test/api/v1/videos/abc', (string) $request->getUri());
        $this->assertSame('Bearer key', $request->getHeaderLine('Authorization'));
        $this->assertSame('https://school.com', $request->getHeaderLine('Origin'));
    }

    public function test_exists(): void
    {
        $this->assertFalse($this->dov([404, ['error' => 'Video not found.']])->exists('abc'));

        $this->expectException(AuthenticationException::class);
        $this->dov([401, ['error' => 'no']])->exists('abc');
    }

    public function test_embed_sends_viewer_and_player_options(): void
    {
        $link = $this->dov([200, ['video_id' => 'abc', 'title' => 'A "quoted" title', 'embed_url' => 'https://dov.test/embed/abc?a=1&b=2', 'expires_in' => 170]])
            ->embed('abc', 7, 'Sara', 600, ['watermark' => false, 'autoplay' => true, 'start' => 30]);

        parse_str($this->history[0]['request']->getUri()->getQuery(), $query);
        $this->assertSame(['watermark' => '0', 'autoplay' => '1', 'start' => '30', 'viewer_id' => '7', 'viewer_name' => 'Sara', 'expires_in' => '600'], $query);
        $this->assertSame(170, $link->expiresIn);
        $this->assertNull($link->video->logoUrl);
        $this->assertStringContainsString('src="https://dov.test/embed/abc?a=1&amp;b=2"', $link->iframe());
        $this->assertStringContainsString('A &quot;quoted&quot; title', $link->iframe());
    }

    public function test_upload_splits_the_file_into_chunks(): void
    {
        $progress = [];
        $video = $this->dov([200, ['status' => 'uploading']], [200, ['status' => 'uploading']], [201, ['video' => ['id' => 'new', 'title' => 'درس', 'status' => 'processing']]])
            ->upload($this->file, 'درس', function (int $sent, int $total) use (&$progress) {
                $progress[] = [$sent, $total];
            });

        $this->assertSame('new', $video->id);
        $this->assertTrue($video->isProcessing());
        $this->assertSame([[4, 10], [8, 10], [10, 10]], $progress);
        $this->assertSame(['AAAA', 'BBBB', 'CC'], array_map(fn ($i) => $this->field($i, 'video'), [0, 1, 2]));
        $this->assertSame(['0', '1', '2'], array_map(fn ($i) => $this->field($i, 'chunk'), [0, 1, 2]));
        $this->assertSame('3', $this->field(0, 'chunks'));
        $this->assertSame('درس', $this->field(2, 'title'));
        $this->assertSame($this->field(0, 'upload_id'), $this->field(2, 'upload_id'));
        $this->assertStringContainsString('filename="'.basename($this->file).'"', $this->body(0));
    }

    public function test_a_failed_chunk_is_retried(): void
    {
        $offline = new ConnectException('offline', new Request('POST', '/'));
        $video = $this->dov($offline, [200, []], [200, []], [201, ['video' => ['id' => 'new']]])->upload($this->file, 'T');

        $this->assertSame('new', $video->id);
        $this->assertSame('AAAA', $this->field(1, 'video'));
        $this->assertCount(4, $this->history);
    }

    public function test_the_last_chunk_is_not_retried(): void
    {
        $dov = $this->dov([200, []], [200, []], [500, []], [201, ['video' => ['id' => 'duplicate']]]);

        try {
            $dov->upload($this->file, 'T');
            $this->fail('No exception.');
        } catch (DovException $exception) {
            $this->assertSame(500, $exception->statusCode());
        }

        $this->assertCount(3, $this->history);
    }

    public function test_a_refused_upload_stops_at_once(): void
    {
        try {
            $this->dov([403, ['error' => 'Forbidden.']])->upload($this->file, 'T');
            $this->fail('No exception.');
        } catch (DomainNotAllowedException $exception) {
            $this->assertSame('Forbidden.', $exception->getMessage());
        }

        $this->assertCount(1, $this->history);
    }

    public function test_bad_files_are_refused_before_sending(): void
    {
        $text = tempnam(sys_get_temp_dir(), 'dov').'.txt';
        file_put_contents($text, 'x');

        foreach (['/nope.mp4', $text] as $path) {
            try {
                $this->dov()->upload($path, 'T');
                $this->fail('No exception.');
            } catch (InvalidArgumentException) {
                $this->assertCount(0, $this->history);
            }
        }

        unlink($text);
    }

    #[DataProvider('errors')]
    public function test_errors(int $status, string $class): void
    {
        $this->expectException($class);
        $this->dov([$status, ['message' => 'Bad', 'errors' => ['title' => ['Required']]]])->video('abc');
    }

    public static function errors(): array
    {
        return [
            [401, AuthenticationException::class],
            [403, DomainNotAllowedException::class],
            [404, VideoNotFoundException::class],
            [422, InvalidRequestException::class],
            [500, DovException::class],
        ];
    }

    public function test_connection_errors_and_html_responses(): void
    {
        try {
            $this->dov(new Response(200, [], '<html>'))->video('abc');
            $this->fail('No exception.');
        } catch (DovException $exception) {
            $this->assertSame(200, $exception->statusCode());
        }

        $this->expectException(ConnectionException::class);
        $this->dov(new ConnectException('offline', new Request('GET', '/')))->video('abc');
    }

    public function test_video_ids_that_could_change_the_path_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Dov::videoId('../creators');
    }
}
