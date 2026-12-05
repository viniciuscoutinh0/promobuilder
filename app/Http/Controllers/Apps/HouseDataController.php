<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Exceptions\Apps\AppSourceBusy;
use App\Exceptions\Apps\AppSourceUnavailable;
use App\Exceptions\HouseData\HouseDatabaseBusy;
use App\Exceptions\HouseData\HouseDatabaseUnavailable;
use App\Exceptions\HouseData\HouseDataException;
use App\Exceptions\HouseData\InvalidDataset;
use App\Http\Requests\Apps\ListDatasetRowsRequest;
use App\Http\Requests\Apps\RunNamedQueryRequest;
use App\Services\HouseData\HouseDatabase;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

final class HouseDataController
{
    public function dataset(ListDatasetRowsRequest $request, HouseDatabase $database): JsonResponse
    {
        $dataset = $request->dataset();
        $page = $this->read($dataset->name, fn () => $database->selectDataset($dataset, $request->filter()));

        return response()->json($page->toArray());
    }

    public function query(RunNamedQueryRequest $request, HouseDatabase $database): JsonResponse
    {
        $query = $request->namedQuery();
        $rows = $this->read($query->name, fn () => $database->runQuery($query, $request->parameters()));

        return response()->json(['data' => $rows]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function read(string $name, Closure $read): mixed
    {
        try {
            return $read();
        } catch (HouseDataException $exception) {
            throw $this->toAppException($name, $exception);
        }
    }

    private function toAppException(string $name, HouseDataException $exception): Throwable
    {
        if ($exception instanceof HouseDatabaseUnavailable) {
            report($exception);
        }

        return match (true) {
            $exception instanceof HouseDatabaseBusy => AppSourceBusy::because($name, $exception),
            $exception instanceof HouseDatabaseUnavailable => AppSourceUnavailable::because($name, $exception),
            $exception instanceof InvalidDataset => ValidationException::withMessages(['where' => $exception->getMessage()]),
            default => $exception,
        };
    }
}
