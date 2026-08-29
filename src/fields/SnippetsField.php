<?php

namespace justinholtweb\kody\fields;

use Craft;
use craft\fields\BaseRelationField;
use GraphQL\Type\Definition\Type;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\Plugin;

/**
 * A field that points at snippets in the library rather than holding code of its own.
 *
 * This is the other half of the snippet idea. A `Code` field is where an author writes something
 * that belongs to this entry; a `Snippets` field is where they reach for something the site
 * already has — and when that snippet is corrected, every entry pointing at it is corrected too.
 */
class SnippetsField extends BaseRelationField
{
    public static function displayName(): string
    {
        return Craft::t('kody', 'Snippets');
    }

    public static function icon(): string
    {
        return 'code';
    }

    public static function elementType(): string
    {
        return Snippet::class;
    }

    public static function defaultSelectionLabel(): string
    {
        return Craft::t('kody', 'Add a snippet');
    }

    public static function phpType(): string
    {
        return sprintf('\\%s<\\%s>', \craft\elements\ElementCollection::class, Snippet::class);
    }

    /**
     * Snippets are not localised, so neither is a relation to one. Offering a site selector here
     * would suggest a per-site snippet exists to be picked, and none does.
     */
    public function getIsTranslatable(?\craft\base\ElementInterface $element = null): bool
    {
        return false;
    }

    public function getContentGqlType(): Type|array
    {
        return Type::listOf(Plugin::getInstance()->gql->snippetType());
    }
}
