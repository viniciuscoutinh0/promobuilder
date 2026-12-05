<?php

declare(strict_types=1);

// The largest project file (promobuilder.files.max_file_kb) must reach Laravel: nginx and PHP cut
// the request before it with limits of their own, written in their config files.

/**
 * A size like 55M or 55m, in kilobytes.
 */
function kilobytes(string $size): int
{
    return (int) $size * match (strtolower(substr($size, -1))) {
        'g' => 1024 * 1024,
        'm' => 1024,
        'k' => 1,
        default => throw new UnexpectedValueException("Unknown size {$size}."),
    };
}

it('lets PHP receive the largest project file with the rest of the request', function (): void {
    $ini = parse_ini_file(base_path('.docker/php/uploads.ini'));

    expect(kilobytes($ini['upload_max_filesize']))->toBeGreaterThan(config('promobuilder.files.max_file_kb'))
        ->and(kilobytes($ini['post_max_size']))->toBeGreaterThan(kilobytes($ini['upload_max_filesize']));
});

it('lets nginx pass the largest project file to the platform', function (): void {
    preg_match('/^\s*client_max_body_size\s+(\d+[kmg]);/mi', (string) file_get_contents(base_path('.docker/nginx/default.conf')), $match);

    expect(kilobytes($match[1]))->toBeGreaterThan(config('promobuilder.files.max_file_kb'));
});
