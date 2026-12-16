<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Admin\HouseData\CreateSourceFolder;
use App\Actions\Admin\HouseData\DeleteSourceFolder;
use App\Actions\Admin\HouseData\MoveSourceToFolder;
use App\Data\HouseData\SourceFilterData;
use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
use App\Enums\SourceStatus;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Queries\HouseData\AdminSourcesQuery;
use App\Queries\HouseData\SourceFoldersQuery;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The admin pages of datasets and named queries: sources laid out as cards in folders, with a search
 * and three filters. The root shows the folders and the sources outside any; a search or filter at the
 * root covers every folder, inside a folder only that folder. Folders exist on their own (SourceFolder):
 * the admin creates one empty and drops cards on it.
 */
trait BrowsesSources
{
    private const array DEFAULT_FILTERS = ['search' => '', 'connection' => '', 'status' => '', 'access' => ''];

    /** @var array{search: string, connection: string, status: string, access: string} */
    #[Url(except: self::DEFAULT_FILTERS)]
    public array $filters = self::DEFAULT_FILTERS;

    /** The open folder, '' at the root. Its own URL key with history, so Back leaves a folder but not a search. */
    #[Url(history: true, except: '')]
    public string $folder = '';

    public string $newFolder = '';

    abstract protected function sourceKind(): GrantableKind;

    /**
     * @return list<array{name: string, total: int}>
     */
    #[Computed]
    public function folders(): array
    {
        return app(SourceFoldersQuery::class)->handle($this->sourceKind());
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
        $this->folder = $folder;
        $this->filters = self::DEFAULT_FILTERS;
        unset($this->browsing, $this->filtersInUse);
        $this->forgetListed();
    }

    public function clearFilters(): void
    {
        $this->filters = self::DEFAULT_FILTERS;
        unset($this->browsing, $this->filtersInUse);
        $this->forgetListed();
    }

    public function createFolder(CreateSourceFolder $create): void
    {
        $this->newFolder = trim($this->newFolder);
        $this->validate(['newFolder' => ['required', 'string', 'max:80']], attributes: ['newFolder' => 'nome da pasta']);

        if (in_array(Str::lower($this->newFolder), array_map(Str::lower(...), array_column($this->folders, 'name')), true)) {
            $this->addError('newFolder', 'Já existe uma pasta com esse nome.');

            return;
        }

        $create->handle($this->sourceKind(), $this->newFolder);

        $this->reset('newFolder');
        unset($this->folders);
        Flux::modal('folder-form')->close();
        Flux::toast('Pasta criada.');
    }

    /** A card dropped on a folder, or on the root ('') from inside one; also the card's "Mover para" menu. */
    public function moveToFolder(int $id, string $folder, MoveSourceToFolder $move): void
    {
        $source = $this->sourceKind()->modelClass()::query()->findOrFail($id);

        if ($folder !== '' && ! in_array($folder, array_column($this->folders, 'name'), true)) {
            // Deleted by another admin since this page loaded.
            unset($this->folders);
            Flux::toast('Essa pasta não existe mais.', variant: 'warning');

            return;
        }

        $move->handle($source, $folder === '' ? null : $folder);

        unset($this->folders);
        $this->forgetListed();
        // Names the item and where it went: the card leaves the screen, so the toast is the only trace.
        Flux::toast('“'.$source->label.'” '.($folder === '' ? 'voltou para a raiz.' : 'foi para '.$folder.'.'));
    }

    /** Deletes the open folder; its sources go back to the root. */
    public function deleteFolder(DeleteSourceFolder $delete): void
    {
        if ($this->folder === '') {
            return;
        }

        $delete->handle($this->sourceKind(), $this->folder);

        $this->openFolder('');
        unset($this->folders);
        $this->forgetListed();
        Flux::toast('Pasta excluída.');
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

        return app(AdminSourcesQuery::class)->handle($this->sourceKind()->modelClass(), new SourceFilterData(
            search: $this->filter('search'),
            // The root while browsing holds only the sources outside any folder; a search covers them all.
            folder: $this->folder === '' && ! $this->browsing ? null : $this->folder,
            connectionId: ctype_digit($connection) ? (int) $connection : null,
            status: SourceStatus::tryFrom($this->filter('status')),
            access: SourceAccess::tryFrom($this->filter('access')),
        ));
    }

    /** Drops the page's memoized list of sources after a write. */
    abstract protected function forgetListed(): void;

    private function filter(string $key): string
    {
        $value = $this->filters[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
