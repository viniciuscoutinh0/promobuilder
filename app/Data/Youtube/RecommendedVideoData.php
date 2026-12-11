<?php

declare(strict_types=1);

namespace App\Data\Youtube;

/**
 * A video an assessment recommends: as its search found it, with what to try in PromoBuilder after it.
 */
final readonly class RecommendedVideoData
{
    public function __construct(
        public YoutubeVideoData $video,
        public string $tip,
    ) {}

    /**
     * @param  array{id: string, title: string, channel: string, thumbnail_url: ?string, tip: string}  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self(YoutubeVideoData::fromArray($stored), $stored['tip']);
    }

    /**
     * @return array{id: string, title: string, channel: string, thumbnail_url: ?string, tip: string}
     */
    public function toArray(): array
    {
        return [...$this->video->toArray(), 'tip' => $this->tip];
    }
}
