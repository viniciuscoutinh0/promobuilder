<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Data\HouseData\DatasetData;
use App\Enums\GrantableKind;
use App\Exceptions\HouseData\InvalidDataset;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Services\HouseData\HouseDatabase;
use Illuminate\Support\Facades\DB;

final readonly class SaveDataset
{
    public function __construct(private HouseDatabase $database, private ApproveProjectUses $approveProjectUses, private CreateSourceFolder $createFolder) {}

    public function handle(?Dataset $dataset, DatasetData $data): Dataset
    {
        $connection = DbConnection::query()->findOrFail($data->connectionId);

        if (! in_array($data->source, $this->database->sources($connection), true)) {
            throw InvalidDataset::unknownSource($data->source);
        }

        // Types come from the database, never from the form: the SDK and the agent rely on them.
        $available = $this->database->columns($connection, $data->source);
        $unknown = array_values(array_diff($data->columns, array_keys($available)));

        if ($unknown !== []) {
            throw InvalidDataset::unknownColumns($unknown);
        }

        $dataset ??= new Dataset;
        $dataset->fill([
            'db_connection_id' => $connection->id,
            'name' => $data->name,
            'label' => $data->label,
            'description' => $data->description,
            'source' => $data->source,
            'columns' => array_map(
                fn (string $column): array => ['name' => $column, 'type' => $available[$column]->value],
                array_values(array_unique($data->columns)),
            ),
            'is_active' => $data->isActive,
            'folder' => $data->folder,
            ...$data->access->flags(),
        ]);

        DB::transaction(function () use ($dataset, $data): void {
            if ($data->folder !== null) {
                $this->createFolder->handle(GrantableKind::Dataset, $data->folder);
            }

            $dataset->save();
            $this->approveProjectUses->handle($dataset);
        });

        return $dataset;
    }
}
