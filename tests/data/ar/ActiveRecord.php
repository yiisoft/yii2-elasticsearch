<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch\data\ar;

/**
 * ActiveRecord is ...
 *
 * @author Qiang Xue <qiang.xue@gmail.com>
 * @since 2.0
 */
class ActiveRecord extends \yii\elasticsearch\ActiveRecord
{
    public static \yii\elasticsearch\Connection $db;

    /**
     * @return \yii\elasticsearch\Connection
     */
    #[\Override]
    public static function getDb()
    {
        return self::$db;
    }
}
