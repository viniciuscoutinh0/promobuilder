<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Apps\AppContextData;
use App\Data\HouseData\DatasetFilterData;
use App\Enums\GrantableKind;
use App\Exceptions\Apps\AppDataNotGranted;
use App\Http\Requests\Apps\Concerns\ValidatesListing;
use App\Models\Dataset;
use App\Queries\HouseData\GrantedSourceQuery;
use App\Rules\WhereFilter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * api.dataset(name).list(...): the dataset is resolved first, because the valid filters and
 * orderings are its exposed columns.
 */
final class ListDatasetRowsRequest extends FormRequest
{
    use ValidatesListing;

    private ?Dataset $dataset = null;

    public function authorize(GrantedSourceQuery $granted): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $name = (string) $this->route('dataset');

        $this->dataset = $granted->handle($context->project, Dataset::class, $name)
            ?? throw AppDataNotGranted::for(GrantableKind::Dataset, $name);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $columns = array_column($this->dataset?->columns ?? [], 'name');

        return $this->listingRules($columns, WhereFilter::forDataset($columns), (int) config('promobuilder.house_data.max_page_size'));
    }

    public function dataset(): Dataset
    {
        /** @var Dataset */
        return $this->dataset;
    }

    public function filter(): DatasetFilterData
    {
        return new DatasetFilterData(...$this->listing());
    }
}
