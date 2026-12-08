<?php

namespace foundbrand\mcptools\migrations;

use craft\db\Migration;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists('{{%foundmcptools_activity}}')) {
            $this->createTable('{{%foundmcptools_activity}}', [
                'id' => $this->primaryKey(),
                'userId' => $this->integer()->null(),
                'tool' => $this->string()->notNull(),
                'transport' => $this->string(16)->notNull(),
                'success' => $this->boolean()->notNull()->defaultValue(false),
                'durationMs' => $this->integer()->notNull()->defaultValue(0),
                'message' => $this->text()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, '{{%foundmcptools_activity}}', ['tool'], false);
            $this->createIndex(null, '{{%foundmcptools_activity}}', ['dateCreated'], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%foundmcptools_activity}}');

        return true;
    }
}
