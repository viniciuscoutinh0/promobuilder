<?php

declare(strict_types=1);

return [

    /*
    | Template copied into every new project (React + Vite + shadcn/ui).
    */
    'template_path' => resource_path('project-template'),

    /*
    | One Git repository per project, shared with the builder container.
    */
    'workspaces_path' => env('PROMOBUILDER_WORKSPACES_PATH', storage_path('app/workspaces')),

    /*
    | Build output (dist) per project and version, served as the preview.
    */
    'builds_path' => env('PROMOBUILDER_BUILDS_PATH', storage_path('app/builds')),

    /*
    | Host suffix for previews: {public_id}.{preview_domain}.
    */
    'preview_domain' => env('PROMOBUILDER_PREVIEW_DOMAIN', 'preview.localhost'),

    /*
    | Largest file the agent or the editor may write, in bytes.
    */
    'max_file_bytes' => (int) env('PROMOBUILDER_MAX_FILE_BYTES', 200_000),

    /*
    | Daily token quota per user when the user has no limit of their own.
    */
    'default_daily_token_limit' => (int) env('PROMOBUILDER_DAILY_TOKEN_LIMIT', 2_000_000),

];
