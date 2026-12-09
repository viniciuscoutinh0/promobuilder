<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Exports\RequestDeckExport;
use App\Data\Apps\AppContextData;
use App\Data\Exports\DeckExportData;
use App\Enums\DeckExportFormat;
use App\Enums\ProjectKind;
use App\Exceptions\Apps\AppDeckExportNotFound;
use App\Models\Version;
use App\Services\Exports\DeckExports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads of a published deck as .pptx or PDF (ADR 0016), on the deck's own host: the person
 * downloads what they may open, as they see it.
 */
final readonly class DeckExportController
{
    public function __construct(private DeckExports $exports) {}

    public function index(Request $request): JsonResponse
    {
        $this->deck($request);

        return response()->json(['formats' => array_column(DeckExportFormat::cases(), 'value')]);
    }

    public function store(Request $request, RequestDeckExport $requestExport): JsonResponse
    {
        $context = $this->deck($request);
        $format = DeckExportFormat::from($request->validate(['format' => ['required', Rule::enum(DeckExportFormat::class)]])['format']);
        $version = Version::query()->findOrFail($context->versionId);

        return response()->json($this->state($requestExport->handle($version, $context->user, $format)), 202);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($this->export($request)));
    }

    public function file(Request $request): StreamedResponse
    {
        $context = $this->deck($request);
        $export = $this->export($request);
        $path = $this->exports->file($export) ?? throw AppDeckExportNotFound::file();

        return Storage::disk('local')->download($path, $this->fileName($context->project->name).".{$export->format->value}", [
            'Content-Type' => $export->format->mimeType(),
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * The deck's name as a file name: no path separators, quotes or control characters.
     */
    private function fileName(string $name): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1f\x7f\s]+/', ' ', str_replace(['/', '\\', '"'], ' ', $name)));

        return $clean === '' ? 'apresentacao' : $clean;
    }

    private function deck(Request $request): AppContextData
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        if ($context->project->kind !== ProjectKind::Deck) {
            throw AppDeckExportNotFound::notADeck();
        }

        return $context;
    }

    /**
     * The export the route names, only for the person who asked for it.
     */
    private function export(Request $request): DeckExportData
    {
        $context = $this->deck($request);
        // By name: the host's {slug} comes first among the route parameters.
        $id = (string) $request->route('export');
        $export = $this->exports->find($id);

        if ($export === null || $export->projectId !== $context->project->id || $export->userId !== $context->user->id) {
            throw AppDeckExportNotFound::export($id);
        }

        return $export;
    }

    /**
     * @return array{id: string, status: string, message?: string}
     */
    private function state(DeckExportData $export): array
    {
        return ['id' => $export->id, 'status' => $export->status->value, ...($export->message === null ? [] : ['message' => $export->message])];
    }
}
