<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\elasticsearch\ActiveFixture;
use yii\elasticsearch\ElasticsearchTarget;
use yii\elasticsearch\Exception;
use yii\log\Logger;
use yiiunit\extensions\elasticsearch\data\ar\Customer;
use yiiunit\extensions\elasticsearch\helpers\RecordingConnection;

final class RequestTest extends TestCase
{
    private RecordingConnection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = new RecordingConnection(['autodetectCluster' => false, 'dslVersion' => 6]);
        $this->db->open();
    }

    public function testTypedDocuments(): void
    {
        $command = $this->db->createCommand(['index' => 'i', 'type' => 't']);
        $command->search();
        $command->insert('i', 't', [], 1);
        $command->insert('i', 't', []);
        $command->get('i', 't', '1');
        $command->mget('i', 't', ['1']);
        $command->getSource('i', 't', '1');
        $command->exists('i', 't', '1');
        $command->typeExists('i', 't');
        $command->delete('i', 't', '1');
        $command->update('i', 't', '1', ['x' => 2], ['detect_noop' => false]);
        $command->setMapping('i', 't', []);
        $command->getMapping('i', 't');
        $this->db->dslVersion = 8;
        $command->getSource('i', 't', '1');
        $command->exists('i', 't', '1');
        $command->typeExists('i', 't');
        self::assertSame([
            'i/t/_search', 'i/t/1', 'i/t', 'i/t/1', 'i/t/_mget', 'i/t/1', 'i/t/1',
            'i/t', 'i/t/1', 'i/t/1/_update', 'i/_mapping/t', 'i/_mapping/t',
            'i/_doc/1', 'i/_doc/1', 'i/_doc',
        ], array_column($this->db->requests, 1));
        self::assertJsonStringEqualsJsonString('{"doc":{"x":2},"detect_noop":false}', (string) $this->db->requests[9][2]);
    }

    public function testIndexMaintenance(): void
    {
        $command = $this->db->createCommand();
        $command->updateAnalyzers('i', ['analysis' => []]);
        $command->getIndexRecoveryStats('i');
        $command->clearIndexCache('i');
        $command->flushIndex('i');
        $command->createTemplate('tpl', 'i*', [], [], 3);
        $command->getTemplate('tpl');
        $command->deleteTemplate('tpl');
        $command->deleteAllIndexes();
        self::assertSame([
            'i/_close', 'i/_settings', 'i/_open', 'i/_recovery', 'i/_cache/clear',
            'i/_flush', '_template/tpl', '_template/tpl', '_template/tpl', '_all',
        ], array_column($this->db->requests, 1));
        self::assertSame(
            ['POST', 'PUT', 'POST', 'GET', 'POST', 'POST', 'PUT', 'GET', 'DELETE', 'DELETE'],
            array_column($this->db->requests, 0)
        );
        self::assertJsonStringEqualsJsonString(
            '{"template":"i*","order":3,"settings":{},"mappings":{}}',
            (string) $this->db->requests[6][2]
        );
    }

    public function testEmptyRequests(): void
    {
        $command = $this->db->createCommand();
        $this->db->responses = [['suggest' => []]];
        self::assertSame([], $command->suggest([]));
        $command->scroll();
        $command->clearScroll();
        self::assertSame(['{"suggest":{},"size":0}', '{}', '{}'], array_column($this->db->requests, 2));
        $this->expectException(InvalidCallException::class);
        $command->deleteByQuery();
    }

    public function testBulk(): void
    {
        $bulk = $this->db->createBulkCommand();
        $bulk->execute();
        $bulk->index = 'i';
        $bulk->actions = "{}\n";
        $bulk->execute();
        $bulk->type = 't';
        $bulk->addDeleteAction('2', 'other', 'item');
        $bulk->execute();
        self::assertSame(['_bulk', 'i/_bulk', 'i/t/_bulk'], array_column($this->db->requests, 1));
        self::assertSame(
            ['{}', "{}\n", '{"delete":{"_id":"2","_index":"other","_type":"item"}}' . "\n"],
            array_column($this->db->requests, 2)
        );
        $bulk = $this->db->createBulkCommand(['type' => 't']);
        $this->expectException(InvalidCallException::class);
        $bulk->execute();
    }

    public function testLegacyLog(): void
    {
        $target = new ElasticsearchTarget(['db' => $this->db, 'index' => 'logs', 'type' => 'log', 'includeContext' => true]);
        $target->messages = [[new Exception('test failure'), Logger::LEVEL_ERROR, 'test', 123]];
        $target->export();
        self::assertSame('logs/log/_bulk', $this->db->requests[0][1]);
        $entry = json_decode(explode("\n", (string) $this->db->requests[0][2])[1], true);
        self::assertStringContainsString('test failure', $entry['message']);
        self::assertArrayHasKey('context', $entry);
    }

    public function testFixture(): void
    {
        $fixture = new ActiveFixture(['db' => $this->db, 'modelClass' => Customer::class]);
        $fixture->load();
        self::assertSame([], $fixture->data);
        $fixture->dataFile = __DIR__ . '/data/fixture.php';
        $this->db->responses = [[], ['_id' => '42']];
        $fixture->load();
        self::assertSame(['name' => 'Alice', '_id' => '42'], $fixture->data['customer']);
        self::assertStringEndsWith('?parent=1', $this->db->requests[3][1]);
        self::assertStringEndsWith('/_refresh', $this->db->requests[4][1]);
        $error = new Exception('invalid document');
        $this->db->responses = [[], $error];
        try {
            $fixture->load();
            self::fail('Failed insert accepted');
        } catch (\yii\base\Exception $e) {
            self::assertStringContainsString('Failed to insert fixture data "customer": invalid document', $e->getMessage());
            self::assertSame($error, $e->getPrevious());
        }
    }

    public function testMissingFixtureIndex(): void
    {
        $this->expectException(InvalidConfigException::class);
        new ActiveFixture(['db' => $this->db]);
    }

    public function testInvalidFixtureConnection(): void
    {
        $fixture = new ActiveFixture(['index' => 'i', 'type' => 't', 'db' => new \yii\base\BaseObject()]);
        $this->expectException(InvalidConfigException::class);
        $fixture->load();
    }
}
