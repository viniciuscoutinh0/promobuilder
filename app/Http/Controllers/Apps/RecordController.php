<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Apps\CreateAppRecord;
use App\Actions\Apps\DeleteAppRecord;
use App\Actions\Apps\UpdateAppRecord;
use App\Data\Apps\AppCollectionData;
use App\Data\Apps\AppContextData;
use App\Exceptions\Apps\AppRecordNotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\Apps\ListAppRecordsRequest;
use App\Http\Requests\Apps\SaveAppRecordRequest;
use App\Http\Resources\AppRecordResource;
use App\Models\AppRecord;
use App\Queries\Apps\AppRecordsQuery;
use App\Queries\Apps\FindAppRecordQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * db.collection(name) of the SDK. The session middleware authenticated the user; the manifest and
 * the collection scope decide which records they reach.
 */
final class RecordController extends Controller
{
    public function index(ListAppRecordsRequest $request, string $publicId, string $collection, AppRecordsQuery $query): JsonResponse
    {
        $page = $query->handle($this->collection($request, $collection), $request->filter());

        return response()->json([
            'data' => $page->records->map(fn (AppRecord $record): array => $this->present($request, $record))->all(),
            'page' => $page->page,
            'perPage' => $page->perPage,
            'hasMore' => $page->hasMore,
        ]);
    }

    public function store(SaveAppRecordRequest $request, string $publicId, string $collection, CreateAppRecord $create): JsonResponse
    {
        $record = $create->handle($this->collection($request, $collection), $request->record());

        return response()->json($this->present($request, $record), 201);
    }

    public function show(Request $request, string $publicId, string $collection, string $id, FindAppRecordQuery $find): JsonResponse
    {
        $record = $find->handle($this->collection($request, $collection), $id)
            ?? throw AppRecordNotFound::withId($collection, $id);

        return response()->json($this->present($request, $record));
    }

    public function update(SaveAppRecordRequest $request, string $publicId, string $collection, string $id, UpdateAppRecord $update): JsonResponse
    {
        $record = $update->handle($this->collection($request, $collection), $id, $request->record());

        return response()->json($this->present($request, $record));
    }

    public function destroy(Request $request, string $publicId, string $collection, string $id, DeleteAppRecord $delete): Response
    {
        $delete->handle($this->collection($request, $collection), $id);

        return response()->noContent();
    }

    private function collection(Request $request, string $name): AppCollectionData
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        return $context->collection($name);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Request $request, AppRecord $record): array
    {
        return (new AppRecordResource($record))->toArray($request);
    }
}
