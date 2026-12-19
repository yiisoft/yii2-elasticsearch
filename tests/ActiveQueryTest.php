<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use PHPUnit\Framework\Attributes\Group;
use yiiunit\extensions\elasticsearch\data\ar\Item;

#[Group('elasticsearch')]
class ActiveQueryTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $command = $this->getConnection()->createCommand();

        // delete index
        if ($command->indexExists(Item::index())) {
            $command->deleteIndex(Item::index());
        }
        Item::setUpMapping($command);

        $command->insert(Item::index(), Item::type(), ['name' => 'item1', 'category_id' => 17], 1);

        $command->refreshIndex(Item::index());
    }

    /**
     * @throws \yii\elasticsearch\Exception
     */
    public function testColumn(): void
    {
        $activeQuery = Item::find()->where(['name' => 'item1'])->asArray();

        $result = $activeQuery->column('category_id', $this->getConnection());
        $this->assertEquals([17], $result);
        $result = $activeQuery->column('_id', $this->getConnection());
        $this->assertEquals([1], $result);
        $result = $activeQuery->column('noname', $this->getConnection());
        $this->assertEquals([null], $result);
        $result = $activeQuery->scalar('name', $this->getConnection());
        $this->assertEquals('item1', $result);
    }
}
