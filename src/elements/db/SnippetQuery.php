<?php

namespace justinholtweb\kody\elements\db;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;

/**
 * Element query for snippets.
 *
 * The `ref` param is what makes `{kody:site-footer}` work in rich text: Craft's `parseRefs()`
 * calls `->ref()` with the non-numeric part of the tag and indexes the results on
 * `$element->ref`, so this and {@see \justinholtweb\kody\elements\Snippet::getRef()} have to name
 * the same column.
 *
 * @method \justinholtweb\kody\elements\Snippet[] all($db = null)
 * @method \justinholtweb\kody\elements\Snippet|null one($db = null)
 * @method \justinholtweb\kody\elements\Snippet|null nth(int $n, ?\yii\db\Connection $db = null)
 */
class SnippetQuery extends ElementQuery
{
    public mixed $handle = null;

    public mixed $language = null;

    protected array $defaultOrderBy = ['elements_sites.title' => SORT_ASC];

    public function handle(mixed $value): static
    {
        $this->handle = $value;
        return $this;
    }

    public function language(mixed $value): static
    {
        $this->language = $value;
        return $this;
    }

    protected function beforePrepare(): bool
    {
        if (!parent::beforePrepare()) {
            return false;
        }

        $this->joinElementTable('kody_snippets');

        // `code` is aliased to `codeText` on purpose. The element exposes `code` as a value
        // object with no setter, so selecting the column under its own name makes Craft try to
        // assign a string to a read-only property and every snippet load throws.
        $this->query->addSelect([
            'kody_snippets.handle',
            'kody_snippets.language',
            'codeText' => 'kody_snippets.code',
            'kody_snippets.description',
        ]);

        if ($this->handle) {
            $this->subQuery->andWhere(Db::parseParam('kody_snippets.handle', $this->handle));
        }

        if ($this->language) {
            $this->subQuery->andWhere(Db::parseParam('kody_snippets.language', $this->language));
        }

        if ($this->ref) {
            $this->subQuery->andWhere(Db::parseParam('kody_snippets.handle', $this->ref));
        }

        return true;
    }
}
