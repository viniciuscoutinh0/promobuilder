<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Apps\CreateAppRow;
use App\Actions\Apps\DeleteAppRow;
use App\Actions\Apps\UpdateAppRow;
use App\Data\Apps\AppContextData;
use App\Exceptions\Apps\AppRowNotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\Apps\ListAppRowsRequest;
use App\Http\Requests\Apps\RunAppQueryRequest;
use App\Http\Requests\Apps\SaveAppRowRequest;
use App\Services\AppData\AppTableStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * db.table(...) and db.query(...) of the SDK: the app's own SQLite database, under the access rules
 * of app.config.json. Input is validated by the form requests.
 */
final class TableController extends Controller
{
    public function index(ListAppRowsRequest $request, AppTableStore $store): JsonResponse
    {
        $filter = $request->filter();
        $page = $store->list($request->table(), $filter);

        return response()->json(['data' => $page['rows'], 'page' => $filter->page, 'perPage' => $filter->perPage, 'hasMore' => $page['hasMore']]);
    }

    public function show(Request $request, AppTableStore $store): JsonResponse
    {
        $appTable = $this->context($request)->table((string) $request->route('table'));
        $store->schemaOf($appTable);
        $id = $this->id($request);

        return response()->json($store->find($appTable, $id) ?? throw AppRowNotFound::in($appTable->name, $id));
    }

    public function store(SaveAppRowRequest $request, CreateAppRow $create): JsonResponse
    {
        return response()->json($create->handle($request->table(), $request->rowData()), 201);
    }

    public function update(SaveAppRowRequest $request, UpdateAppRow $update): JsonResponse
    {
        return response()->json($update->handle($request->table(), $this->id($request), $request->rowData()));
    }

    public function destroy(Request $request, DeleteAppRow $delete, AppTableStore $store): Response
    {
        $appTable = $this->context($request)->table((string) $request->route('table'));
        $store->schemaOf($appTable);
        $delete->handle($appTable, $this->id($request));

        return response()->noContent();
    }

    public function query(RunAppQueryRequest $request, AppTableStore $store): JsonResponse
    {
        $context = $this->context($request);

        return response()->json(['data' => $store->query(
            $context->project,
            $context->environment,
            $request->appQuery(),
            $request->parameters(),
            $context->user->id,
            $context->manifest->perUserTables(),
        )]);
    }

    /**
     * Read by name: the host's own parameter ({publicId} or {slug}) comes first in the route.
     */
    private function id(Request $request): int
    {
        return (int) $request->route('id');
    }

    private function context(Request $request): AppContextData
    {
        /** @var AppContextData */
        return $request->attributes->get(AppContextData::class);
    }
}
