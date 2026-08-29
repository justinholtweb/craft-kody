<?php

namespace justinholtweb\kody\records;

use craft\db\ActiveRecord;

/**
 * @property int $id
 * @property string $handle
 * @property string $language
 * @property string|null $code
 * @property string|null $description
 */
class SnippetRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%kody_snippets}}';
    }
}
