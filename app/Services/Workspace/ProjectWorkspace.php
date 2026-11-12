<?php

declare(strict_types=1);

namespace App\Services\Workspace;

use App\Exceptions\Workspace\InvalidWorkspacePath;
use App\Exceptions\Workspace\WorkspaceCommandFailed;
use App\Models\Project;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * The Git repository holding a project's source code. Every change becomes a commit.
 */
final readonly class ProjectWorkspace
{
    private const string AUTHOR_NAME = 'PromoBuilder';

    private const string AUTHOR_EMAIL = 'promobuilder@localhost';

    /**
     * Any root-level config a build tool would load and execute (vite.config.js wins over .ts,
     * postcss.config.* runs inside Vite...). The builder also pins its own config.
     */
    private const string BUILD_CONFIG_PATTERN = '/^(?:(?:vite|vitest|postcss|tailwind|babel|rollup|rolldown|esbuild)\.config\.[a-z]+|\.babelrc(?:\.[a-z]+)?|\.postcssrc(?:\.[a-z]+)?)$/i';

    /**
     * Paths the agent and the editor never touch.
     */
    private const array PROTECTED_PREFIXES = ['.git/', 'node_modules/', 'dist/'];

    /**
     * Build and dependency manifests: the builder executes them, so only the platform changes them.
     */
    private const array PROTECTED_FILES = [
        '.gitignore',
        '.npmrc',
        'components.json',
        'package.json',
        'package-lock.json',
        'tsconfig.json',
        'tsconfig.app.json',
        'tsconfig.node.json',
        'vite.config.ts',
        // SDK talking to the platform gateway: its contract changes with the platform, not the app.
        'src/lib/promobuilder.ts',
    ];

    public function path(Project $project): string
    {
        return rtrim((string) config('promobuilder.workspaces_path'), '/').'/'.$project->public_id;
    }

    /**
     * Copies the template into a new repository and returns the initial commit.
     */
    public function initialize(Project $project): string
    {
        $path = $this->path($project);

        File::ensureDirectoryExists(dirname($path));
        File::deleteDirectory($path);
        File::copyDirectory((string) config('promobuilder.template_path'), $path);

        $this->git($project, ['init', '--quiet', '--initial-branch=main']);

        return $this->commit($project, 'Create project from template') ?? $this->head($project);
    }

    /**
     * @return list<string>
     */
    public function listFiles(Project $project): array
    {
        $present = $this->lines($this->git($project, ['ls-files', '--cached', '--others', '--exclude-standard']));
        $deleted = $this->lines($this->git($project, ['ls-files', '--deleted']));

        return array_values(array_unique(array_diff($present, $deleted)));
    }

    /**
     * @return list<string>
     */
    private function lines(string $output): array
    {
        return array_values(array_filter(explode("\n", trim($output)), fn (string $line): bool => $line !== ''));
    }

    public function readFile(Project $project, string $relativePath): string
    {
        $absolute = $this->resolve($project, $relativePath, forWriting: false);

        if (! File::isFile($absolute)) {
            throw InvalidWorkspacePath::missing($relativePath);
        }

        return File::get($absolute);
    }

    /**
     * Reads a file for the model, cut at the size limit so one read cannot flood the context.
     */
    public function readExcerpt(Project $project, string $relativePath): string
    {
        $contents = $this->readFile($project, $relativePath);
        $limit = (int) config('promobuilder.max_file_bytes');

        if (strlen($contents) <= $limit) {
            return $contents;
        }

        return mb_strcut($contents, 0, $limit)."\n\n[Truncated: the file has ".strlen($contents).' bytes.]';
    }

    public function writeFile(Project $project, string $relativePath, string $contents): void
    {
        $limit = (int) config('promobuilder.max_file_bytes');

        if (strlen($contents) > $limit) {
            throw InvalidWorkspacePath::tooLarge($relativePath, strlen($contents), $limit);
        }

        $absolute = $this->resolve($project, $relativePath);

        File::ensureDirectoryExists(dirname($absolute));
        File::put($absolute, $contents);
    }

    public function deleteFile(Project $project, string $relativePath): void
    {
        $absolute = $this->resolve($project, $relativePath);

        if (! File::isFile($absolute)) {
            throw InvalidWorkspacePath::missing($relativePath);
        }

        File::delete($absolute);
    }

    /**
     * Commits every pending change. Returns null when the tree did not change.
     */
    public function commit(Project $project, string $message): ?string
    {
        $this->git($project, ['add', '--all']);

        if (trim($this->git($project, ['status', '--porcelain'])) === '') {
            return null;
        }

        $this->git($project, ['commit', '--quiet', '--message', $message]);

        return $this->head($project);
    }

    /**
     * Discards uncommitted changes, e.g. after a failed generation.
     */
    public function discardChanges(Project $project): void
    {
        $this->git($project, ['reset', '--quiet', '--hard', 'HEAD']);
        $this->git($project, ['clean', '--quiet', '-d', '--force']);
    }

    /**
     * Makes the working tree match an earlier commit, ready to be committed as a new one.
     */
    public function checkoutTree(Project $project, string $sha): void
    {
        $this->git($project, ['read-tree', '-u', '--reset', $sha]);
    }

    /**
     * @return list<string>
     */
    public function changedFiles(Project $project, string $fromSha, string $toSha): array
    {
        $files = $this->lines($this->git($project, ['diff', '--name-only', $fromSha, $toSha]));
        sort($files);

        return $files;
    }

    public function isProtected(string $relativePath): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');

        return in_array($normalized, self::PROTECTED_FILES, true)
            || preg_match(self::BUILD_CONFIG_PATTERN, $normalized) === 1
            || Str::startsWith($normalized.'/', self::PROTECTED_PREFIXES);
    }

    public function head(Project $project): string
    {
        return trim($this->git($project, ['rev-parse', 'HEAD']));
    }

    /**
     * @param  list<string>  $arguments
     */
    private function git(Project $project, array $arguments): string
    {
        $command = [
            'git',
            '-c', 'user.name='.self::AUTHOR_NAME,
            '-c', 'user.email='.self::AUTHOR_EMAIL,
            '-c', 'safe.directory=*',
            ...$arguments,
        ];

        $result = Process::path($this->path($project))->timeout(60)->run($command);

        if ($result->failed()) {
            throw WorkspaceCommandFailed::for($arguments, $result->errorOutput().$result->output());
        }

        return $result->output();
    }

    private function resolve(Project $project, string $relativePath, bool $forWriting = true): string
    {
        $normalized = Str::of($relativePath)->replace('\\', '/')->ltrim('/')->toString();
        $segments = explode('/', $normalized);

        $isUnsafe = $normalized === ''
            || in_array('..', $segments, true)
            || in_array('.', $segments, true)
            || str_contains($normalized, "\0");

        if ($isUnsafe || Str::startsWith($normalized.'/', self::PROTECTED_PREFIXES)) {
            throw InvalidWorkspacePath::for($relativePath);
        }

        if ($forWriting && $this->isProtected($normalized)) {
            throw InvalidWorkspacePath::for($relativePath);
        }

        return $this->path($project).'/'.$normalized;
    }
}
