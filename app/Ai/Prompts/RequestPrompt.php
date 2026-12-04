<?php

declare(strict_types=1);

namespace App\Ai\Prompts;

use App\Ai\Interview\RoundText;
use App\Ai\Skills\CatalogSkillPrompt;
use App\Ai\Tools\ReadUpload;
use App\Enums\FileKind;
use App\Enums\MessageRole;
use App\Enums\VersionSource;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Version;
use App\Queries\Chat\ChatHistoryQuery;
use App\Services\Files\ProjectFileStorage;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message as AiMessage;
use Laravel\Ai\Messages\UserMessage;

/**
 * What the coding agent receives for one request: the conversation before it, the request text with
 * the notes the platform adds, and the attached files the model sees itself.
 */
final readonly class RequestPrompt
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private ProjectFileStorage $files,
        private CatalogSkillPrompt $catalogSkills,
        private ChatHistoryQuery $history,
    ) {}

    /**
     * The model's conversation; a round of questions reads as its text, since the history keeps text only.
     *
     * @return list<AiMessage>
     */
    public function history(Message $request): array
    {
        return $this->history->handle($request)
            ->map(fn (Message $message): AiMessage => $message->role === MessageRole::User
                ? new UserMessage($message->content)
                : new AssistantMessage($message->questions === null ? $message->content : $message->content."\n\n".RoundText::questions($message->questions)))
            ->values()
            ->all();
    }

    /**
     * The request, preceded by the files people edited by hand since the agent last worked (so it
     * rereads them instead of trusting its memory), the names of the attached files and the bodies
     * of the tagged skills, which ride on this request only: the history keeps the plain text.
     *
     * @param  Collection<int, ProjectFile>  $attached
     * @param  Collection<int, AgentSkill>  $skills
     */
    public function text(Project $project, Message $request, Collection $attached, Collection $skills): string
    {
        $text = $this->handEditedNote($project).$request->content;

        if ($attached->isNotEmpty()) {
            $text = '[Files attached to this request (read them with '.ReadUpload::NAME.'; images are shown to you): '.$attached->pluck('name')->implode(', ')."]\n\n".$text;
        }

        return $this->catalogSkills->tagged($skills).$text;
    }

    /**
     * The attached files the model sees itself instead of their text (FileType::seenByModelAsFile).
     *
     * @param  Collection<int, ProjectFile>  $attached  From ProjectFilesByIdsQuery, which selects has_text.
     * @return list<StoredImage|StoredDocument>
     */
    public function attachments(Collection $attached): array
    {
        $disk = $this->files->diskName();

        return $attached
            ->filter(fn (ProjectFile $file): bool => $file->status->isReady() && $file->type()->seenByModelAsFile($file->has_text))
            ->map(fn (ProjectFile $file): StoredImage|StoredDocument => $file->kind === FileKind::Image
                ? Image::fromStorage($file->path, $disk)
                : Document::fromStorage($file->path, $disk))
            ->values()
            ->all();
    }

    private function handEditedNote(Project $project): string
    {
        $versions = $project->versions()->latest('number')->get(['id', 'number', 'commit_sha', 'source']);
        $handEdited = [VersionSource::Manual, VersionSource::Visual];
        $latest = $versions->first();
        $base = $versions->first(fn (Version $version): bool => ! in_array($version->source, $handEdited, true));

        if ($latest === null || $base === null || $latest->is($base)) {
            return '';
        }

        $files = $this->workspace->changedFiles($project, $base->commit_sha, $latest->commit_sha);

        if ($files === []) {
            return '';
        }

        return '[Files edited by hand since your last change; read them before editing: '.implode(', ', $files)."]\n\n";
    }
}
