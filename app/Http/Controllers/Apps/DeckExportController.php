<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Exports\RequestDeckExport;
use App\Data\Apps\AppContextData;
use App\Data\Exports\DeckExportData;
use App\Enums\DeckExportFormat;
use App\Exceptions\Apps\AppDeckExportNotFound;
use App\Services\Exports\DeckExports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        // On the published host the middleware always names the version.
        $export = $requestExport->handle($context->project->id, (int) $context->versionId, $context->user->id, $format);

        return response()->json($this->state($export), 202);
    }

    public function show(Request $request): JsonResponse
    {
        $export = $this->export($request, $this->deck($request));

        return response()->json($this->state($this->exports->settle($export)));
    }

    public function file(Request $request): StreamedResponse
    {
        $context = $this->deck($request);
        $export = $this->export($request, $context);

        return $this->exports->download($export, $context->project->deckFileName($export->format))
            ?? throw AppDeckExportNotFound::file();
    }

    private function deck(Request $request): AppContextData
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        if (! $context->project->kind->exports()) {
            throw AppDeckExportNotFound::notADeck();
        }

        return $context;
    }

    /**
     * The export the route names, only for the person who asked for it.
     */
    private function export(Request $request, AppContextData $context): DeckExportData
    {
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
