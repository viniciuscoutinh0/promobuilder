<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ProjectRole;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Worst-case data for UI stress tests (break-ui): the longest values the schema accepts and the realistic
 * awkward ones (one-letter names, suffixes, diacritics, emoji, long emails and file names). Local only.
 * Log in as the seeded admin through /dev/login/{id} and compare each screen against normal data.
 *
 *   php artisan db:seed --class=WorstCaseSeeder
 */
final class WorstCaseSeeder extends Seeder
{
    public const string EMAIL = 'aleksandra.wisniewska-kowalczyk@promofarma-distribuicao-farmaceutica.example.com';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('WorstCaseSeeder runs only in local and testing.');
        }

        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        $owner = User::factory()->admin()->creator()->create([
            'name' => 'Aleksandra Wiśniewska-Kowalczyk',
            'email' => self::EMAIL,
        ]);

        $people = collect([
            ['Jo', 'jo@promofarma.example.com'],
            ['João Pedro de Oliveira Santos Montgomery Jr.', 'joao.pedro.de.oliveira.santos.montgomery@promofarma-distribuicao-farmaceutica.example.com'],
            ['Nguyễn Thị Phương Thảo', 'nguyen.thi.phuong.thao@promofarma.example.com'],
            ['🌸 Mai Sakura', 'mai@promofarma.example.com'],
            ['Bartholomew Fitzgerald', 'bartholomew.fitzgerald@northwind-industries-holdings.example.com'],
        ])->map(fn (array $person): User => User::factory()->create(['name' => $person[0], 'email' => $person[1]]));

        $projects = collect([
            'Controle de estoque e reposição automática das filiais do Nordeste com integração ao ERP',
            'X',
            'Painel de indicadores comerciais — metas mensais por representante, região e canal (B2B/B2C)',
            'Relatório_de_vendas_consolidado_por_filial_e_categoria_terapeutica_2026',
            'Agenda de visitas',
            'Ünïcödé — Gestão de Promoções 🚀',
        ])->map(fn (string $name, int $index): Project => Project::factory()->create([
            'owner_id' => $index === 3 ? $people[1]->id : $owner->id,
            'name' => mb_substr($name, 0, 80),
            'updated_at' => now()->subMinutes($index * 97),
        ]));

        $main = $projects[0];
        $versions = collect([
            'Adicionei a tela de reposição automática com filtros por filial, categoria terapêutica, fornecedor e faixa de cobertura de estoque em dias',
            null,
            'Ajuste',
        ])->map(fn (?string $summary, int $index): Version => Version::factory()->create([
            'project_id' => $main->id, 'number' => 1284 + $index, 'summary' => $summary,
        ]));
        $main->update(['current_version_id' => $versions->last()->id, 'published_version_id' => $versions->first()->id]);
        $projects[2]->update(['published_version_id' => Version::factory()->create(['project_id' => $projects[2]->id])->id]);

        foreach ($people as $index => $person) {
            ProjectMember::factory()->create([
                'project_id' => $main->id,
                'user_id' => $person->id,
                'role' => $index % 2 === 0 ? ProjectRole::Editor : ProjectRole::Viewer,
            ]);
        }

        foreach ([
            ['Planilha de reposição de estoque — filiais Nordeste (revisão final v12) FINAL-FINAL.xlsx', 'xlsx', 48_312_221],
            ['a.csv', 'csv', 1],
            ['briefing_projeto_controle_estoque_reposicao_automatica_filiais_nordeste_2026_v3.docx', 'docx', 1_048_576],
        ] as [$name, $extension, $size]) {
            ProjectFile::factory()->create([
                'project_id' => $main->id, 'uploaded_by' => $owner->id, 'name' => $name, 'extension' => $extension, 'size' => $size,
            ]);
        }
        ProjectFile::factory()->failed()->create(['project_id' => $main->id, 'name' => 'Apresentação comercial — resultados do 3º trimestre.pptx', 'extension' => 'pptx']);

        Message::factory()->create([
            'project_id' => $main->id,
            'user_id' => $owner->id,
            'content' => "Quero que a tela de reposição use os dados desta planilha: https://promofarma.sharepoint.com/sites/comercial/Documentos%20Compartilhados/Reposicao/Planilha_reposicao_estoque_filiais_nordeste_revisao_final_v12.xlsx?web=1&download=0\n\nCódigo do erro: ERR_REPOSICAO_FILIAL_SEM_CENTRO_DE_DISTRIBUICAO_CADASTRADO_NO_ERP",
        ]);
        Message::factory()->assistant()->create([
            'project_id' => $main->id,
            'content' => "Feito. Liguei a tela ao arquivo `Planilha_reposicao_estoque_filiais_nordeste_revisao_final_v12.xlsx` e tratei o erro `ERR_REPOSICAO_FILIAL_SEM_CENTRO_DE_DISTRIBUICAO_CADASTRADO_NO_ERP`.\n\n```sql\nSELECT filial_id, categoria_terapeutica, SUM(quantidade_em_estoque) AS estoque_total_por_categoria FROM estoque_filiais WHERE regiao = 'NE' GROUP BY filial_id, categoria_terapeutica;\n```",
        ]);
        Message::factory()->create(['project_id' => $main->id, 'user_id' => $owner->id, 'content' => 'ok']);

        $this->command?->info("Worst-case admin: /dev/login/{$owner->id}");
    }
}
