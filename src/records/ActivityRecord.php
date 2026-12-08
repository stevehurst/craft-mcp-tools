<?php

namespace foundbrand\mcptools\records;

use craft\db\ActiveRecord;

/**
 * @property int         $id
 * @property null|int    $userId
 * @property string      $tool
 * @property string      $transport
 * @property bool        $success
 * @property int         $durationMs
 * @property null|string $message
 */
class ActivityRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%foundmcptools_activity}}';
    }
}
