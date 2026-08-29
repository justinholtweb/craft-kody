<?php

namespace justinholtweb\kody\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\db\Table;
use justinholtweb\kody\elements\db\SnippetQuery;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\models\RenderOptions;
use Twig\Markup;

/**
 * The snippet library.
 *
 * Lookups by handle are memoised per request, because a snippet's whole reason to exist is being
 * used in more than one place, and a page that shows the same install command in three sections
 * should hit the database once.
 */
class Snippets extends Component
{
    /** @var array<string, Snippet|false> */
    private array $byHandle = [];

    public function find(): SnippetQuery
    {
        /** @var SnippetQuery */
        return Snippet::find();
    }

    public function getByHandle(?string $handle): ?Snippet
    {
        $handle = trim((string)$handle);

        if ($handle === '') {
            return null;
        }

        if (isset($this->byHandle[$handle])) {
            return $this->byHandle[$handle] ?: null;
        }

        /** @var Snippet|null $snippet */
        $snippet = $this->find()->handle($handle)->status(null)->one();

        $this->byHandle[$handle] = $snippet ?? false;

        return $snippet;
    }

    public function getById(int $id): ?Snippet
    {
        /** @var Snippet|null */
        return Craft::$app->getElements()->getElementById($id, Snippet::class);
    }

    /**
     * Render a snippet by handle. Renders nothing at all if the handle does not resolve — a
     * missing snippet should leave a hole in the page, not a stack trace on it.
     *
     * @param array<string, mixed>|RenderOptions|null $options
     */
    public function render(?string $handle, array|RenderOptions|null $options = null): Markup
    {
        $snippet = $this->getByHandle($handle);

        return $snippet?->render($options) ?? new Markup('', Craft::$app->charset);
    }

    /**
     * How many enabled snippets there are per language, for the index sidebar.
     *
     * @return array<string, int>
     */
    public function countsByLanguage(): array
    {
        $rows = (new Query())
            ->select(['kody_snippets.language', 'total' => 'COUNT(*)'])
            ->from(['kody_snippets' => '{{%kody_snippets}}'])
            ->innerJoin(['elements' => Table::ELEMENTS], '[[elements.id]] = [[kody_snippets.id]]')
            ->where(['elements.dateDeleted' => null])
            ->groupBy(['kody_snippets.language'])
            ->orderBy(['total' => SORT_DESC, 'kody_snippets.language' => SORT_ASC])
            ->all();

        $counts = [];

        foreach ($rows as $row) {
            // COUNT() comes back as a string on some drivers.
            $counts[(string)$row['language']] = (int)$row['total'];
        }

        return $counts;
    }

    /** @return array<string, string> Handles mapped to titles, for pickers and console output. */
    public function handleOptions(): array
    {
        $options = [];

        foreach ($this->find()->status(null)->all() as $snippet) {
            /** @var Snippet $snippet */
            $options[(string)$snippet->handle] = (string)$snippet->title;
        }

        return $options;
    }

    public function save(Snippet $snippet, bool $runValidation = true): bool
    {
        $saved = Craft::$app->getElements()->saveElement($snippet, $runValidation);

        if ($saved && $snippet->handle) {
            $this->byHandle[$snippet->handle] = $snippet;
        }

        return $saved;
    }

    public function delete(Snippet $snippet): bool
    {
        unset($this->byHandle[(string)$snippet->handle]);

        return Craft::$app->getElements()->deleteElement($snippet);
    }
}
