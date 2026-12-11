<?php

declare(strict_types=1);

namespace App\Data\Youtube;

/**
 * A video of an assessment's trail: as its search found it, the theme it belongs to and what to try in
 * PromoBuilder after it.
 */
final readonly class RecommendedVideoData
{
    public function __construct(
        public YoutubeVideoData $video,
        public string $theme,
        public string $tip,
    ) {}

    /**
     * @param  array{id: string, title: string, channel: string, thumbnail_url: ?string, theme?: string, tip: string}  $stored
     */
    public static function fromArray(array $stored): self
    {
        // shortcut: dev rows from before the trail have no theme; drop the fallback once they are gone.
        return new self(YoutubeVideoData::fromArray($stored), $stored['theme'] ?? 'Vídeos', $stored['tip']);
    }

    /**
     * @return array{id: string, title: string, channel: string, thumbnail_url: ?string, theme: string, tip: string}
     */
    public function toArray(): array
    {
        return [...$this->video->toArray(), 'theme' => $this->theme, 'tip' => $this->tip];
    }
}
