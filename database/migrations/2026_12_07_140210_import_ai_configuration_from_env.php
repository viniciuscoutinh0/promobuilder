<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Moves the OpenAI provider and the two models the .env configured into the database, once
     * (ADR 0009). Prices are unknown here: the admin fills them in.
     */
    public function up(): void
    {
        $import = (array) config('promobuilder.ai_import');
        $models = array_values(array_unique(array_filter([$import['code_model'] ?? null, $import['autofix_model'] ?? null])));

        if ($models === [] || DB::table('ai_providers')->exists()) {
            return;
        }

        $now = now();
        $key = $import['key'] ?? null;
        $providerId = DB::table('ai_providers')->insertGetId([
            'name' => 'OpenAI',
            'driver' => 'openai',
            'api_key' => filled($key) ? Crypt::encryptString((string) $key) : null,
            'url' => filled($import['url'] ?? null) ? $import['url'] : null,
            'store' => (bool) ($import['store'] ?? false),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $ids = [];
        foreach ($models as $model) {
            $ids[$model] = DB::table('ai_models')->insertGetId([
                'ai_provider_id' => $providerId,
                'name' => $model,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('ai_settings')->insert([
            'code_model_id' => $ids[$import['code_model'] ?? ''] ?? null,
            'autofix_model_id' => $ids[$import['autofix_model'] ?? ''] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('ai_settings')->delete();
        DB::table('ai_models')->delete();
        DB::table('ai_providers')->delete();
    }
};
