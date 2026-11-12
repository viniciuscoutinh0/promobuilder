<?php

declare(strict_types=1);

use App\Models\Project;
use App\Services\Preview\PreviewUrl;

it('builds a browser-style origin without default ports', function (string $appUrl, string $origin): void {
    config()->set('app.url', $appUrl);
    config()->set('promobuilder.preview_domain', 'preview.example.com');
    $project = new Project(['public_id' => 'abc']);

    expect(app(PreviewUrl::class)->origin($project))->toBe($origin);
})->with([
    ['https://builder.example.com:443', 'https://abc.preview.example.com'],
    ['http://builder.example.com:80', 'http://abc.preview.example.com'],
    ['http://builder.example.com:8080', 'http://abc.preview.example.com:8080'],
]);
