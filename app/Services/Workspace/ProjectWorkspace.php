<?php

declare(strict_types=1);

namespace App\Services\Workspace;

use App\Enums\ProjectKind;
use App\Exceptions\Workspace\InvalidWorkspacePath;
use App\Exceptions\Workspace\WorkspaceCommandFailed;
use App\Models\Project;
use App\Services\Builder\BuilderContract;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * The Git repository holding a project's source code. Every change becomes a commit.
 */
final readonly class ProjectWorkspace
{
    private const string AUTHOR_NAME = 'Builder';

    private const string AUTHOR_EMAIL = 'promobuilder@localhost';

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
    ];

    public function path(Project $project): string
    {
        return rtrim((string) config('promobuilder.workspaces_path'), '/').'/'.$project->public_id;
    }

    public function initialize(Project $project): string
    {
        $path = $this->path($project);

        File::ensureDirectoryExists(dirname($path));
        File::deleteDirectory($path);
        $this->copyTemplate($project->kind, $path);

        $this->git($project, ['init', '--quiet', '--initial-branch=main']);

        return $this->commit($project, 'Create project from template') ?? $this->head($project);
    }

    private function copyTemplate(ProjectKind $kind, string $path): void
    {
        $shared = ProjectKind::sharedTemplatePath();

        foreach ($kind->sharedTemplateFiles() as $file) {
            if (str_ends_with($file, '/')) {
                File::copyDirectory("{$shared}/{$file}", "{$path}/{$file}");
            } else {
                File::ensureDirectoryExists(dirname("{$path}/{$file}"));
                File::copy("{$shared}/{$file}", "{$path}/{$file}");
            }
        }

        File::copyDirectory($kind->templatePath(), $path);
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
     * A file the project may or may not have yet (SPEC.md, DESIGN.md).
     */
    public function readIfExists(Project $project, string $relativePath): ?string
    {
        $absolute = $this->resolve($project, $relativePath, forWriting: false);

        return File::isFile($absolute) ? File::get($absolute) : null;
    }

    /**
     * Reads a file for the model, cut at the size limit so one read cannot flood the context.
     */
    public function readExcerpt(Project $project, string $relativePath): string
    {
        $contents = $this->platformCopy($project, $relativePath) ?? $this->readFile($project, $relativePath);
        $limit = (int) config('promobuilder.max_file_bytes');

        if (strlen($contents) <= $limit) {
            return $contents;
        }

        return mb_strcut($contents, 0, $limit)."\n\n[Truncated: the file has ".strlen($contents).' bytes.]';
    }

    /**
     * The builder replaces the platform's files (the SDK and its fake, a presentation's engine) on
     * every build, but the project keeps the copy it was born with: the model reads what the build
     * will use, so a newer SDK method is not missing to it.
     */
    private function platformCopy(Project $project, string $relativePath): ?string
    {
        $this->resolve($project, $relativePath, forWriting: false);
        $normalized = $this->normalize($relativePath);

        if (! BuilderContract::isPlatformPath($normalized, $project->kind)) {
            return null;
        }

        // The kind's own template first, then the files every kind shares with the app template.
        foreach ([$project->kind->templatePath(), ProjectKind::sharedTemplatePath()] as $template) {
            if (File::isFile("{$template}/{$normalized}")) {
                return File::get("{$template}/{$normalized}");
            }
        }

        return null;
    }

    /**
     * Copies a file from outside the project into it, byte for byte: an uploaded image or PDF the
     * app shows. Not bound by max_file_bytes, which is for code the agent writes.
     */
    public function copyInto(Project $project, string $relativePath, string $sourcePath): void
    {
        $absolute = $this->resolve($project, $relativePath);

        File::ensureDirectoryExists(dirname($absolute));
        File::copy($sourcePath, $absolute);
    }

    /**
     * @param  int|null  $maxBytes  a larger limit for data the platform writes (a seed migration);
     *                              code keeps promobuilder.max_file_bytes
     */
    public function writeFile(Project $project, string $relativePath, string $contents, ?int $maxBytes = null): void
    {
        $limit = $maxBytes ?? (int) config('promobuilder.max_file_bytes');

        // The builder refuses a larger app.config.json: the write fails now, not the next build.
        if ($this->normalize($relativePath) === BuilderContract::appConfigFile()) {
            $limit = min($limit, BuilderContract::appConfigMaxBytes());
        }

        if (strlen($contents) > $limit) {
            throw InvalidWorkspacePath::tooLarge($relativePath, strlen($contents), $limit);
        }

        $absolute = $this->resolve($project, $relativePath);
        $this->ensureDatabaseFoldersFit($project, $absolute, strlen($contents));

        File::ensureDirectoryExists(dirname($absolute));
        File::put($absolute, $contents);
    }

    /**
     * The builder refuses database folders with too many .sql files or too many bytes in all: the
     * write fails now, not the next build.
     */
    private function ensureDatabaseFoldersFit(Project $project, string $absolute, int $bytes): void
    {
        $root = $this->path($project).'/';
        $folders = [$root.BuilderContract::migrationsDirectory(), $root.BuilderContract::queriesDirectory()];

        if (! str_ends_with($absolute, '.sql') || ! in_array(dirname($absolute), $folders, true)) {
            return;
        }

        $others = array_filter(
            array_merge(...array_map(fn (string $folder): array => File::glob($folder.'/*.sql'), $folders)),
            fn (string $path): bool => $path !== $absolute,
        );
        $inFolder = array_filter($others, fn (string $path): bool => dirname($path) === dirname($absolute));

        if (count($inFolder) + 1 > BuilderContract::maxDbFiles()) {
            throw InvalidWorkspacePath::tooManyFiles(Str::after(dirname($absolute), $root), BuilderContract::maxDbFiles());
        }

        $total = $bytes + array_sum(array_map(fn (string $path): int => (int) File::size($path), $others));

        if ($total > BuilderContract::maxDbTotalBytes()) {
            throw InvalidWorkspacePath::foldersTooLarge($total, BuilderContract::maxDbTotalBytes());
        }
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
     * @return string|null Null when the tree did not change.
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
     * A commit of the working tree outside every branch, to check edits the agent has not
     * committed yet. Git prunes these objects with its usual garbage collection.
     */
    public function snapshot(Project $project): string
    {
        $env = ['GIT_INDEX_FILE' => sys_get_temp_dir().'/promobuilder-index-'.Str::random(20)];

        try {
            $this->git($project, ['read-tree', 'HEAD'], $env);
            $this->git($project, ['add', '--all'], $env);
            $tree = trim($this->git($project, ['write-tree'], $env));

            return trim($this->git($project, ['commit-tree', $tree, '-p', 'HEAD', '-m', 'Checks snapshot'], $env));
        } finally {
            File::delete($env['GIT_INDEX_FILE']);
        }
    }

    public function discardChanges(Project $project): void
    {
        $this->resetTo($project, 'HEAD');
    }

    public function resetTo(Project $project, string $sha): void
    {
        $this->git($project, ['reset', '--quiet', '--hard', $sha]);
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

    /**
     * @param  list<string>  $pathspecs  Git pathspecs limiting the diff, e.g. "*.test.ts".
     */
    public function diff(Project $project, string $fromSha, string $toSha, array $pathspecs = []): string
    {
        return $this->git($project, ['diff', '--unified=0', '--no-color', '--no-ext-diff', '--no-renames', $fromSha, $toSha, '--', ...$pathspecs]);
    }

    public function isProtected(string $relativePath, ProjectKind $kind): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');

        // Also any root-level config a build tool would load and execute, and the platform's own
        // files (the SDK talking to the gateway): the builder drops or replaces both on every build.
        return in_array($normalized, self::PROTECTED_FILES, true)
            || BuilderContract::isPlatformPath($normalized, $kind)
            // Promofarma design tokens, generated by the platform (ADR 0003).
            || $normalized === config('promobuilder.design_tokens.css_file')
            || preg_match(BuilderContract::buildConfigPattern(), $normalized) === 1
            || Str::startsWith($normalized.'/', self::PROTECTED_PREFIXES);
    }

    public function head(Project $project): string
    {
        return trim($this->git($project, ['rev-parse', 'HEAD']));
    }

    /**
     * @param  list<string>  $arguments
     * @param  array<string, string>  $env
     */
    private function git(Project $project, array $arguments, array $env = []): string
    {
        $command = [
            'git',
            '-c', 'user.name='.self::AUTHOR_NAME,
            '-c', 'user.email='.self::AUTHOR_EMAIL,
            '-c', 'safe.directory=*',
            // Passed on to the git a nested repository spawns: its own config never runs a command.
            '-c', 'core.fsmonitor=false',
            ...$arguments,
        ];

        $result = Process::path($this->path($project))->env($env)->timeout(60)->run($command);

        if ($result->failed()) {
            throw WorkspaceCommandFailed::for($arguments, $result->errorOutput().$result->output());
        }

        return $result->output();
    }

    private function normalize(string $relativePath): string
    {
        return Str::of($relativePath)->replace('\\', '/')->ltrim('/')->toString();
    }

    private function resolve(Project $project, string $relativePath, bool $forWriting = true): string
    {
        $normalized = $this->normalize($relativePath);
        $segments = explode('/', $normalized);

        $isUnsafe = $normalized === ''
            || in_array('..', $segments, true)
            || in_array('.', $segments, true)
            // A .git folder anywhere is a repository whose config git would obey.
            || in_array('.git', array_map(strtolower(...), $segments), true)
            || str_contains($normalized, "\0");

        if ($isUnsafe || Str::startsWith($normalized.'/', self::PROTECTED_PREFIXES)) {
            throw InvalidWorkspacePath::for($relativePath);
        }

        if ($forWriting && $this->isProtected($normalized, $project->kind)) {
            throw InvalidWorkspacePath::for($relativePath);
        }

        return $this->path($project).'/'.$normalized;
    }
}
