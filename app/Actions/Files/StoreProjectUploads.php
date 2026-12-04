<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Data\Files\RefusedUploadData;
use App\Data\Files\StoredUploadsData;
use App\Exceptions\Files\UploadRefused;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Keeps a batch of uploads as project files, one by one: a refused file does not stop the others,
 * and says why it was refused (the Arquivos panel, the chat and the new project screen).
 */
final readonly class StoreProjectUploads
{
    public function __construct(private StoreProjectFile $storeProjectFile) {}

    /**
     * @param  list<UploadedFile>  $uploads
     */
    public function handle(Project $project, User $user, array $uploads): StoredUploadsData
    {
        $files = [];
        $refused = [];

        foreach ($uploads as $upload) {
            try {
                $files[] = $this->storeProjectFile->handle($project, $user, $upload);
            } catch (UploadRefused $exception) {
                $refused[] = new RefusedUploadData($upload->getClientOriginalName(), $exception->reason());
            }
        }

        return new StoredUploadsData($files, $refused);
    }
}
