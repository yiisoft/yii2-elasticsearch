<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

/**
 * @author Aleksandar Panic
 */

namespace yii\elasticsearch\tests\helpers;

use yii\elasticsearch\ActiveRecord;

class Record
{
    /**
     * @param array<mixed> $data
     */
    public static function insert(string $modelClass, array $data): ActiveRecord
    {
        /** @var ActiveRecord $model */
        $model = new $modelClass($data);
        $model->save(false);

        return $model;
    }

    /**
     * @param array<array<mixed>> $rows
     * @return list<ActiveRecord>
     */
    public static function insertMany(string $modelClass, array $rows): array
    {
        $results = [];

        foreach ($rows as $row) {
            $results[] = static::insert($modelClass, $row);
        }

        return $results;
    }

    public static function initIndex(string $class, \yii\elasticsearch\Connection $db): void
    {
        $index = $class::index();

        if ($db->createCommand()->indexExists($index)) {
            $db->createCommand()->deleteIndex($index);
        }
        $db->createCommand()->createIndex($index);

        $class::setUpMapping($db->createCommand());
    }

    public static function refreshIndex(string $class, \yii\elasticsearch\Connection $db): void
    {
        $db->createCommand()->refreshIndex($class::index());
    }
}
