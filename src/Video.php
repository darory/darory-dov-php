<?php

namespace Darory\Dov;

/**
 * A video in your DOV account.
 */
final class Video
{
    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    /**
     * @param  string|null  $status  processing, ready or failed.
     * @param  int|null  $duration  Seconds.
     * @param  string|null  $durationFormatted  E.g. 02:22 or 01:05:09.
     * @param  array<string, mixed>  $raw  The data as DOV sent it.
     * @param  string|null  $logoUrl  The account's logo, if it has one. The player already shows it.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $title = null,
        public readonly ?string $status = null,
        public readonly ?int $duration = null,
        public readonly ?string $durationFormatted = null,
        public readonly array $raw = [],
        public readonly ?string $logoUrl = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['video_id'] ?? $data['id'] ?? ''),
            title: isset($data['title']) ? (string) $data['title'] : null,
            status: isset($data['status']) ? (string) $data['status'] : null,
            duration: is_numeric($data['duration'] ?? null) ? (int) $data['duration'] : null,
            durationFormatted: isset($data['duration_formatted']) ? (string) $data['duration_formatted'] : null,
            raw: $data,
            logoUrl: isset($data['logo_url']) ? (string) $data['logo_url'] : null,
        );
    }

    /**
     * Whether it can be played.
     */
    public function isReady(): bool
    {
        return $this->status === self::READY;
    }

    public function isProcessing(): bool
    {
        return $this->status === self::PROCESSING;
    }

    /**
     * Whether DOV could not convert the file. Upload it again.
     */
    public function hasFailed(): bool
    {
        return $this->status === self::FAILED;
    }
}
