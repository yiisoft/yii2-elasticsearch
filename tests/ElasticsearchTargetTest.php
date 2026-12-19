<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

/**
 * @author Eugene Terentev <eugene@terentev.net>
 */

namespace yiiunit\extensions\elasticsearch;

use yii\elasticsearch\ElasticsearchTarget;
use yii\elasticsearch\Query;
use yii\log\Dispatcher;
use yii\log\Logger;

class ElasticsearchTargetTest extends TestCase
{
    private Logger $logger;
    public string $index = 'yiilogtest';
    public string $type = 'log';

    public function testExport(): void
    {
        $logger = $this->logger;

        $logger->log('Test message', Logger::LEVEL_INFO, 'test-category');
        $logger->flush(true);
        $this->getConnection()->createCommand()->refreshIndex($this->index);

        $query = new Query();
        $query->from($this->index, $this->type);
        $message = $query->one($this->getConnection());
        $this->assertIsArray($message);
        $this->assertArrayHasKey('_source', $message);

        $source = $message['_source'];
        $this->assertArrayHasKey('@timestamp', $source);
        $this->assertArrayHasKey('message', $source);
        $this->assertArrayHasKey('level', $source);
        $this->assertArrayHasKey('category', $source);
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $command = $this->getConnection()->createCommand();

        // delete index
        if ($command->indexExists($this->index)) {
            $command->deleteIndex($this->index);
        }

        $this->logger = new Logger();
        $dispatcher = new Dispatcher([
            'logger' => $this->logger,
            'targets' => [
                [
                    'class' => ElasticsearchTarget::class,
                    'db' => $this->getConnection(),
                    'index' => $this->index,
                    'type' => $this->type,
                ]
            ]
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $command = $this->getConnection()->createCommand();
        $command->deleteIndex($this->index);

        parent::tearDown();
    }
}
