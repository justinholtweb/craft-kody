<?php

namespace justinholtweb\kody\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\kody\Plugin;
use yii\console\ExitCode;

/**
 * Inspect what Kody knows about languages, and check the highlighter against a real file.
 */
class LanguagesController extends Controller
{
    public $defaultAction = 'list';

    /** @var bool Only show languages Kody can highlight on the front end. */
    public bool $highlightable = false;

    public function options($actionID): array
    {
        return $actionID === 'list'
            ? array_merge(parent::options($actionID), ['highlightable'])
            : parent::options($actionID);
    }

    /** List every language, and say whether Kody highlights it or only edits it. */
    public function actionList(): int
    {
        $languages = Plugin::getInstance()->languages;
        $rows = $this->highlightable ? $languages->highlightable() : $languages->all();

        $this->stdout(sprintf("%-16s %-22s %-12s %s\n", 'ID', 'NAME', 'HIGHLIGHT', 'ALIASES'), Console::BOLD);

        foreach ($rows as $id => $language) {
            $this->stdout(sprintf(
                "%-16s %-22s %-12s %s\n",
                $id,
                $language->label,
                $language->isHighlightable() ? 'yes' : 'editor only',
                implode(', ', $language->aliases),
            ));
        }

        $total = count($languages->all());
        $highlighted = count($languages->highlightable());

        $this->stdout(sprintf(
            "\n%d languages, %d highlighted on the front end.\n",
            $total,
            $highlighted,
        ));

        return ExitCode::OK;
    }

    /**
     * Highlight a file and report what came out.
     *
     * Useful when adding or changing a grammar: a grammar that has quietly stopped matching shows
     * up here as a token count that has fallen off a cliff, long before anybody notices a page
     * looking flat.
     */
    public function actionCheck(string $path, ?string $language = null): int
    {
        if (!is_file($path) || !is_readable($path)) {
            $this->stderr("Cannot read $path\n", Console::FG_RED);

            return ExitCode::NOINPUT;
        }

        $plugin = Plugin::getInstance();
        $code = (string)file_get_contents($path);
        $resolved = $plugin->languages->get($language ?? pathinfo($path, PATHINFO_EXTENSION));

        $started = microtime(true);
        $html = $plugin->highlighter->highlight($code, $resolved->id);
        $elapsed = (microtime(true) - $started) * 1000;

        preg_match_all('~<span class="k-([a-z]+)">~', $html, $matches);
        $counts = array_count_values($matches[1]);
        arsort($counts);

        $this->stdout("Language: {$resolved->label} ({$resolved->id})\n");
        $this->stdout('Highlighting: ' . ($resolved->isHighlightable() ? 'yes' : 'editor only') . "\n");
        $this->stdout(sprintf("Source: %d bytes, %d lines\n", strlen($code), substr_count($code, "\n") + 1));
        $this->stdout(sprintf("Tokenized in %.1f ms into %d tokens\n\n", $elapsed, count($matches[1])));

        foreach ($counts as $type => $count) {
            $this->stdout(sprintf("  %-6s %d\n", $type, $count));
        }

        if ($counts === []) {
            $this->stdout("  (nothing matched)\n", Console::FG_YELLOW);
        }

        return ExitCode::OK;
    }
}
