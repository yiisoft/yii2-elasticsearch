<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use PHPUnit\Framework\Attributes\Group;
use yii\elasticsearch\Connection;

#[Group('elasticsearch')]
class ElasticsearchConnectionTest extends TestCase
{
    public function testOpen(): void
    {
        $esHost = getenv('ES_HOST');

        if (false === $esHost) {
            $esHost = 'inet[/127.0.0.1:9200]';
        }

        $connection = new Connection();
        $connection->autodetectCluster = true;
        $connection->nodes = [
            ['http_address' => $esHost],
        ];
        $this->assertNull($connection->activeNode);
        $connection->open();
        $this->assertNotNull($connection->activeNode);
        $this->assertArrayHasKey('name', reset($connection->nodes));
        $this->assertArrayHasKey('version', reset($connection->nodes));
        $this->assertArrayHasKey('http_address', reset($connection->nodes));
    }
}
