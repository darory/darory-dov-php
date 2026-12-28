@if ($link)
    <iframe {{ $attributes->merge([
        'src' => $link->url,
        'title' => $link->video->title ?? 'Video',
        'style' => 'width: 100%; aspect-ratio: 16 / 9; border: 0;',
        'allow' => 'autoplay; fullscreen; encrypted-media; picture-in-picture',
    ]) }} allowfullscreen></iframe>
@else
    {{ $slot }}
@endif
