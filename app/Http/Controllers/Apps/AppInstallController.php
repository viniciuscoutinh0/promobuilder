<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Enums\HostKind;
use App\Enums\ProjectKind;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * What Chrome needs to offer "Instalar" on a published app (ADR 0023): the manifest, an empty service
 * worker and the Promofarma icon. Served with no session check: they show only the app's name and icon.
 * Published apps only; a presentation is not installed.
 */
final class AppInstallController
{
    /** Chrome cuts longer names under the icon. */
    private const int SHORT_NAME_LENGTH = 12;

    public function manifest(string $slug): JsonResponse
    {
        $project = $this->installable($slug);
        $short = mb_strlen($project->name) <= self::SHORT_NAME_LENGTH
            ? $project->name
            : Str::limit(Str::before($project->name, ' '), self::SHORT_NAME_LENGTH, '');

        return response()->json([
            'name' => $project->name,
            'short_name' => $short,
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'icons' => [
                ['src' => '/__pb/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/__pb/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    /**
     * Registered only so the app is installable: it handles no request, so it never serves an old build.
     */
    public function serviceWorker(string $slug): Response
    {
        $this->installable($slug);

        return response("// Builder: makes the app installable; it caches nothing.\n", headers: [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            // The worker lives under /__pb/ but must cover the whole app.
            'Service-Worker-Allowed' => '/',
        ]);
    }

    public function icon(string $slug, string $size): BinaryFileResponse
    {
        $this->installable($slug);

        return response()->file(resource_path("pwa/icon-{$size}.png"), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function installable(string $slug): Project
    {
        $project = HostKind::App->findProject($slug);

        abort_if($project === null || $project->kind !== ProjectKind::App || $project->published_version_id === null, 404);

        return $project;
    }
}
