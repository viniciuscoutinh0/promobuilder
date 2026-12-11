<?php

declare(strict_types=1);

use App\Services\Builder\BuilderContract;

return [

    /*
    | Local-only login without Entra ID (/dev/login/{user}). Ignored outside APP_ENV=local.
    */
    'dev_login' => (bool) env('PROMOBUILDER_DEV_LOGIN', false),

    /*
    | Email domains a project may be shared with by invitation, comma separated: the login is single
    | tenant, so nobody else could ever accept (ADR 0011).
    */
    'invite_domains' => array_values(array_filter(array_map(
        fn (string $domain): string => mb_strtolower(trim($domain)),
        explode(',', (string) env('PROMOBUILDER_INVITE_DOMAINS', 'promofarma.com.br')),
    ))),

    /*
    | Template copied into every new project of each kind (ADR 0014): apps (React + Vite +
    | shadcn/ui) and presentations (the same stack with slide layouts and the presenter).
    */
    'templates' => [
        'app' => resource_path('project-template'),
        'deck' => resource_path('deck-template'),
    ],

    /*
    | Files of the app template another kind of project starts with, under the same path: its own
    | template holds only what differs, so the stack, the design system and the SDK stay one copy.
    | A path ending in "/" is a folder.
    */
    'shared_template_files' => [
        'deck' => [
            '.gitignore', '.oxlintrc.json', 'components.json', 'public/brand/',
            'tsconfig.json', 'tsconfig.app.json', 'tsconfig.node.json', 'vite.config.ts',
            'src/index.css', 'src/design-tokens.css', 'src/vitest-env.d.ts',
            'src/lib/promobuilder.ts', 'src/lib/promobuilder-fake.ts', 'src/lib/theme.ts', 'src/lib/utils.ts',
            'src/components/ui/button.tsx', 'src/components/ui/chart.tsx', 'src/components/ui/spinner.tsx', 'src/components/ui/table.tsx',
        ],
    ],

    /*
    | One Git repository per project, shared with the builder container.
    */
    'workspaces_path' => env('PROMOBUILDER_WORKSPACES_PATH', storage_path('app/workspaces')),

    // Where the builder writes the builds nginx serves (/builds in the builder container).
    'builds_path' => env('PROMOBUILDER_BUILDS_PATH', storage_path('app/builds')),

    /*
    | Host suffix for previews: {public_id}.{preview_domain}. Must share the platform's registrable
    | domain (same site), otherwise browsers block the preview cookie inside the iframe.
    */
    'preview_domain' => env('PROMOBUILDER_PREVIEW_DOMAIN', 'preview.promobuilder.localhost'),

    /*
    | Host suffix for published apps: {slug}.{apps_domain}. Same site rule as preview_domain.
    */
    'apps_domain' => env('PROMOBUILDER_APPS_DOMAIN', 'apps.promobuilder.localhost'),

    /*
    | Largest file the agent or the editor may write, in bytes.
    */
    'max_file_bytes' => BuilderContract::maxSourceBytes(),

    /*
    | The AI configuration the .env held before it moved to /admin/models (ADR 0009). Read once,
    | by the migration that imports it; the app reads providers and models from the database.
    */
    'ai_import' => [
        'key' => env('OPENAI_API_KEY'),
        'url' => env('OPENAI_URL'),
        'store' => (bool) env('OPENAI_STORE', false),
        'code_model' => env('PROMOBUILDER_MODEL_CODE', 'gpt-6.1-sol'),
        'autofix_model' => env('PROMOBUILDER_MODEL_SMART', 'gpt-6-astra'),
    ],

    /*
    | Previous chat messages sent to the model with each prompt.
    */
    'history_messages' => (int) env('PROMOBUILDER_HISTORY_MESSAGES', 20),

    /*
    | Gateway of the generated apps (/_api on the preview and app hosts).
    */
    'apps' => [
        'requests_per_minute' => (int) env('PROMOBUILDER_APPS_REQUESTS_PER_MINUTE', 600),
    ],

    /*
    | Each project's own data: one SQLite file per environment (docs/design.md, "Dados próprios").
    */
    'app_databases' => [
        'path' => env('PROMOBUILDER_APP_DATABASES_PATH', storage_path('app/databases')),
        'max_megabytes' => [
            'preview' => (int) env('PROMOBUILDER_APP_DB_PREVIEW_MB', 100),
            'production' => (int) env('PROMOBUILDER_APP_DB_PRODUCTION_MB', 500),
        ],
        'busy_timeout_ms' => 5000,
        'max_page_size' => 100,
        'max_query_rows' => 1000,
        'max_query_bytes' => 5_000_000,
        // Nightly consistent copies of every production database, kept for backup_days.
        'backups_path' => env('PROMOBUILDER_APP_DATABASE_BACKUPS_PATH', storage_path('app/database-backups')),
        'backup_days' => 7,
    ],

    /*
    | Agent skills (ADR 0001): one directory per skill holding SKILL.md, loaded on demand by the
    | coding agent with the load_skill tool.
    */
    'agent_skills_path' => resource_path('agent-skills'),

    /*
    | Promofarma design tokens (ADR 0003): a snapshot of @promofarma/design-tokens, turned into the
    | template's src/design-tokens.css by php artisan promobuilder:sync-design-tokens.
    */
    'design_tokens' => [
        'snapshot_path' => resource_path('design-tokens/tokens.json'),
        'css_file' => 'src/design-tokens.css',
    ],

    /*
    | Agent evals (php artisan promobuilder:eval): fixed cases run against the real model.
    | Each case creates a project owned by the eval user; reports are kept as JSON.
    */
    'evals' => [
        'cases_path' => base_path('tests/evals'),
        'reports_path' => storage_path('app/evals'),
        'user_email' => env('PROMOBUILDER_EVAL_USER_EMAIL', 'evals@promobuilder.local'),
    ],

    /*
    | House databases (SQL Server) exposed to apps as datasets and named queries.
    */
    'house_data' => [
        'query_timeout_seconds' => (int) env('PROMOBUILDER_HOUSE_QUERY_TIMEOUT', 30),
        'max_query_rows' => (int) env('PROMOBUILDER_HOUSE_MAX_QUERY_ROWS', 1000),
        'max_page_size' => 100,
        'max_concurrent_queries' => (int) env('PROMOBUILDER_HOUSE_MAX_CONCURRENT', 8),
    ],

    /*
    | Files people upload to a project (docs/design.md, "Arquivos do projeto"). Originals are kept on
    | the local disk outside the project's git. max_file_kb is not read from the environment: the PHP
    | (.docker/php/uploads.ini) and nginx (.docker/nginx/default.conf) request limits are written
    | above it, and tests/Feature/Http/UploadLimitsTest.php fails when one is raised without them.
    */
    'files' => [
        'disk' => 'local',
        'directory' => 'project-files',
        'max_file_kb' => 50 * 1024,
        'max_project_mb' => (int) env('PROMOBUILDER_FILES_MAX_PROJECT_MB', 200),
        // Rows import_spreadsheet seeds at most; above that the data belongs in the company databases.
        // The seed file is also capped by the builder's limit of a database file.
        'max_seed_rows' => (int) env('PROMOBUILDER_FILES_MAX_SEED_ROWS', 10_000),
        // Guards against files built to exhaust the reader (zip bombs, sheets that claim a million rows).
        'max_entry_bytes' => 25 * 1024 * 1024,
        'max_sheet_cells' => 2_000_000,
    ],

];
