<?php

declare(strict_types=1);

namespace App\Data\Youtube;

/**
 * A YouTube video as a search returns it and an assessment stores it.
 */
final readonly class YoutubeVideoData
{
    public function __construct(
        public string $id,
        public string $title,
        public string $channel,
        public ?string $thumbnailUrl,
    ) {}

    /**
     * An item of search.list, or null when it is not a video.
     *
     * @param  array<string, mixed>  $item
     */
    public static function fromSearchItem(array $item): ?self
    {
        $id = $item['id']['videoId'] ?? null;

        if (! is_string($id) || $id === '') {
            return null;
        }

        $snippet = $item['snippet'] ?? [];

        // The API returns titles HTML-escaped.
        return new self(
            $id,
            html_entity_decode((string) ($snippet['title'] ?? ''), ENT_QUOTES | ENT_HTML5),
            html_entity_decode((string) ($snippet['channelTitle'] ?? ''), ENT_QUOTES | ENT_HTML5),
            $snippet['thumbnails']['medium']['url'] ?? $snippet['thumbnails']['default']['url'] ?? null,
        );
    }

    /**
     * @param  array{id: string, title: string, channel: string, thumbnail_url: ?string}  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self($stored['id'], $stored['title'], $stored['channel'], $stored['thumbnail_url']);
    }

    /**
     * @return array{id: string, title: string, channel: string, thumbnail_url: ?string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'channel' => $this->channel, 'thumbnail_url' => $this->thumbnailUrl];
    }

    public function url(): string
    {
        return 'https://www.youtube.com/watch?v='.rawurlencode($this->id);
    }
}
