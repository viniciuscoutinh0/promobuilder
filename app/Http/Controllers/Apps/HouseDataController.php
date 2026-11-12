<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Exceptions\Apps\AppSourceBusy;
use App\Exceptions\Apps\AppSourceUnavailable;
use App\Exceptions\HouseData\HouseDatabaseBusy;
use App\Exceptions\HouseData\HouseDatabaseUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Apps\ListDatasetRowsRequest;
use App\Http\Requests\Apps\RunNamedQueryRequest;
use App\Services\HouseData\HouseDatabase;
use Illuminate\Http\JsonResponse;

/**
 * api.dataset(...) and api.query(...) of the SDK: read-only access to the house databases,
 * limited to what an admin approved for the project. Input is validated by the form requests.
 */
final class HouseDataController extends Controller
{
    public function dataset(ListDatasetRowsRequest $request, HouseDatabase $database): JsonResponse
    {
        $filter = $request->filter();
        $name = $request->dataset()->name;

        try {
            $page = $database->selectDataset($request->dataset(), $filter);
        } catch (HouseDatabaseBusy $exception) {
            throw AppSourceBusy::because($name, $exception);
        } catch (HouseDatabaseUnavailable $exception) {
            report($exception);

            throw AppSourceUnavailable::because($name, $exception);
        }

        return response()->json([
            'data' => $page['rows'],
            'page' => $filter->page,
            'perPage' => $filter->perPage,
            'hasMore' => $page['hasMore'],
        ]);
    }

    public function query(RunNamedQueryRequest $request, HouseDatabase $database): JsonResponse
    {
        $name = $request->namedQuery()->name;

        try {
            $rows = $database->runQuery($request->namedQuery(), $request->parameters());
        } catch (HouseDatabaseBusy $exception) {
            throw AppSourceBusy::because($name, $exception);
        } catch (HouseDatabaseUnavailable $exception) {
            report($exception);

            throw AppSourceUnavailable::because($name, $exception);
        }

        return response()->json(['data' => $rows]);
    }
}
