<?php

namespace Darory\Dov;

/**
 * A signed player link for one viewer. Don't cache it: the first device that opens it locks it to itself.
 */
final class EmbedLink
{
    public function __construct(
        public readonly string $url,
        public readonly int $expiresIn,
        public readonly Video $video,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) ($data['embed_url'] ?? ''), (int) ($data['expires_in'] ?? 0), Video::fromArray($data));
    }

    /**
     * The player as an HTML iframe.
     *
     * @param  array<string, string>  $attributes  Extra HTML attributes; they replace the defaults.
     */
    public function iframe(array $attributes = []): string
    {
        $attributes = array_merge([
            'src' => $this->url,
            'title' => $this->video->title ?? 'Video',
            'style' => 'width: 100%; aspect-ratio: 16 / 9; border: 0;',
            'allow' => 'autoplay; fullscreen; encrypted-media; picture-in-picture',
        ], $attributes);

        $html = '';

        foreach ($attributes as $name => $value) {
            $html .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES).'"';
        }

        return "<iframe{$html} allowfullscreen></iframe>";
    }

    public function __toString(): string
    {
        return $this->url;
    }
}
