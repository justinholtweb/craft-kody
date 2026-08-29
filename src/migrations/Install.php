<?php

namespace justinholtweb\kody\migrations;

use craft\db\Migration;
use craft\db\Table;
use craft\helpers\MigrationHelper;
use justinholtweb\kody\elements\Snippet;

/**
 * Kody's one table.
 *
 * The Kody *field* needs no schema at all — its values live in Craft's own content column, keyed
 * by the field layout. Only the snippet library needs somewhere to live.
 */
class Install extends Migration
{
    public function safeUp(): bool
    {
        if ($this->getDb()->tableExists('{{%kody_snippets}}')) {
            return true;
        }

        $this->createTable('{{%kody_snippets}}', [
            'id' => $this->integer()->notNull(),
            'handle' => $this->string()->notNull(),
            'language' => $this->string(64)->notNull()->defaultValue('plaintext'),
            'code' => $this->mediumText(),
            'description' => $this->text(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
            'PRIMARY KEY([[id]])',
        ]);

        $this->createIndex(null, '{{%kody_snippets}}', ['handle'], true);
        $this->createIndex(null, '{{%kody_snippets}}', ['language'], false);

        // The element row is the parent: delete the element and the snippet row goes with it.
        $this->addForeignKey(null, '{{%kody_snippets}}', ['id'], Table::ELEMENTS, ['id'], 'CASCADE', null);

        return true;
    }

    public function safeDown(): bool
    {
        // Elements first. Dropping the table while element rows still point at Snippet::class
        // leaves Craft with elements it can instantiate but not load.
        $this->delete(Table::ELEMENTS, ['type' => Snippet::class]);

        if ($this->getDb()->tableExists('{{%kody_snippets}}')) {
            MigrationHelper::dropAllForeignKeysToTable('{{%kody_snippets}}', $this);
            $this->dropTableIfExists('{{%kody_snippets}}');
        }

        return true;
    }
}
