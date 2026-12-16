<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Data\HouseData\SourceFilterData;
use App\Enums\SourceAccess;
use App\Enums\SourceStatus;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Queries\HouseData\AdminSourcesQuery;
use App\Queries\HouseData\SourceFoldersQuery;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The admin pages of datasets and named queries: sources laid out as cards in folders, with a search
 * and three filters. The root shows the folders and the sources outside any; a search or filter at the
 * root covers every folder, inside a folder only that folder.
 */
trait BrowsesSources
{
    private const array DEFAULT_FILTERS = ['search' => '', 'folder' => '', 'connection' => '', 'status' => '', 'access' => ''];

    /** @var array{search: string, folder: string, connection: string, status: string, access: string} */
    #[Url(history: true, except: self::DEFAULT_FILTERS)]
    public array $filters = self::DEFAULT_FILTERS;

    /**
     * @return class-string<Dataset|NamedQuery>
     */
    abstract protected function sourceModel(): string;

    /**
     * @return list<array{name: string, total: int}>
     */
    #[Computed]
    public function folders(): array
    {
        return app(SourceFoldersQuery::class)->handle($this->sourceModel());
    }

    #[Computed]
    public function folder(): string
    {
        return $this->filter('folder');
    }

    /** Nothing typed or picked: the page shows one folder as it is, not results. */
    #[Computed]
    public function browsing(): bool
    {
        return $this->filtersInUse === 0 && trim($this->filter('search')) === '';
    }

    #[Computed]
    public function filtersInUse(): int
    {
        return count(array_filter([$this->filter('connection'), $this->filter('status'), $this->filter('access')], fn (string $value): bool => $value !== ''));
    }

    public function openFolder(string $folder): void
    {
        $this->filters = [...self::DEFAULT_FILTERS, 'folder' => $folder];
    }

    public function clearFilters(): void
    {
        $this->filters = [...self::DEFAULT_FILTERS, 'folder' => $this->folder];
    }

    /** What the list shows right now: the search, the open folder, or `$all`. */
    protected function listHeading(string $all): string
    {
        $search = trim($this->filter('search'));

        return match (true) {
            $search !== '' => 'Resultados para “'.$search.'”'.($this->folder === '' ? '' : ' em '.$this->folder),
            $this->folder !== '' => $this->folder,
            ! $this->browsing => 'Resultados',
            default => $all,
        };
    }

    /** How many sources the page counts: at the root, those in the folders too. */
    protected function shownCount(int $listed): int
    {
        return $listed + ($this->browsing && $this->folder === '' ? array_sum(array_column($this->folders, 'total')) : 0);
    }

    /**
     * @return Collection<int, Dataset|NamedQuery>
     */
    protected function listedSources(): Collection
    {
        $connection = $this->filter('connection');

        return app(AdminSourcesQuery::class)->handle($this->sourceModel(), new SourceFilterData(
            search: $this->filter('search'),
            // The root while browsing holds only the sources outside any folder; a search covers them all.
            folder: $this->folder === '' && ! $this->browsing ? null : $this->folder,
            connectionId: ctype_digit($connection) ? (int) $connection : null,
            status: SourceStatus::tryFrom($this->filter('status')),
            access: SourceAccess::tryFrom($this->filter('access')),
        ));
    }

    private function filter(string $key): string
    {
        $value = $this->filters[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
