<?php

namespace justinholtweb\kody\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\Plugin;
use yii\console\ExitCode;

/**
 * Manage the snippet library from the command line.
 */
class SnippetsController extends Controller
{
    public $defaultAction = 'list';

    /** @var string|null Restrict to one language. */
    public ?string $language = null;

    /** @var string|null The handle to give an imported snippet. Defaults to the filename. */
    public ?string $handle = null;

    /** @var string|null Overwrite the snippet with this handle instead of creating a new one. */
    public ?string $update = null;

    public function options($actionID): array
    {
        $options = parent::options($actionID);

        return match ($actionID) {
            'list' => array_merge($options, ['language']),
            'import' => array_merge($options, ['handle', 'language', 'update']),
            default => $options,
        };
    }

    /** List every snippet in the library. */
    public function actionList(): int
    {
        $query = Plugin::getInstance()->snippets->find()->status(null);

        if ($this->language !== null) {
            $query->language(Plugin::getInstance()->languages->get($this->language)->id);
        }

        /** @var Snippet[] $snippets */
        $snippets = $query->all();

        if ($snippets === []) {
            $this->stdout("No snippets.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        $this->stdout(sprintf("%-28s %-14s %6s  %s\n", 'HANDLE', 'LANGUAGE', 'LINES', 'NAME'), Console::BOLD);

        foreach ($snippets as $snippet) {
            $this->stdout(sprintf(
                "%-28s %-14s %6d  %s\n",
                (string)$snippet->handle,
                $snippet->language,
                $snippet->getLineCount(),
                (string)$snippet->title,
            ));
        }

        $this->stdout(sprintf("\n%d snippet%s.\n", count($snippets), count($snippets) === 1 ? '' : 's'));

        return ExitCode::OK;
    }

    /**
     * Import a file into the snippet library.
     *
     * The language is guessed from the file extension unless `--language` says otherwise, which is
     * the whole reason the registry knows about extensions.
     */
    public function actionImport(string $path): int
    {
        if (!is_file($path) || !is_readable($path)) {
            $this->stderr("Cannot read $path\n", Console::FG_RED);

            return ExitCode::NOINPUT;
        }

        $contents = (string)file_get_contents($path);
        $basename = pathinfo($path, PATHINFO_FILENAME);
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        $language = Plugin::getInstance()->languages->get($this->language ?? $extension);
        $snippets = Plugin::getInstance()->snippets;

        $snippet = $this->update !== null
            ? $snippets->getByHandle($this->update)
            : null;

        if ($this->update !== null && $snippet === null) {
            $this->stderr("No snippet with the handle “{$this->update}”.\n", Console::FG_RED);

            return ExitCode::NOINPUT;
        }

        $snippet ??= new Snippet();
        $snippet->title = $snippet->title ?: $basename;
        $snippet->handle = $snippet->handle ?: ($this->handle ?? $basename);
        $snippet->language = $language->id;
        $snippet->setCodeText($contents);

        if (!$snippets->save($snippet)) {
            $this->stderr("Couldn’t save:\n", Console::FG_RED);

            foreach ($snippet->getErrorSummary(true) as $error) {
                $this->stderr("  - $error\n", Console::FG_RED);
            }

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout(sprintf(
            "Saved “%s” as {kody:%s} — %s, %d lines.\n",
            $snippet->title,
            $snippet->handle,
            $language->label,
            $snippet->getLineCount(),
        ), Console::FG_GREEN);

        return ExitCode::OK;
    }
}
