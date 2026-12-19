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
use yii\base\NotSupportedException;
use yii\elasticsearch\ActiveDataProvider;
use yii\elasticsearch\Exception;
use yii\elasticsearch\Query;
use yiiunit\extensions\elasticsearch\data\ar\Customer;
use yiiunit\extensions\elasticsearch\helpers\RecordingConnection;

final class QueryOptionsTest extends TestCase
{
    private RecordingConnection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = new RecordingConnection(['autodetectCluster' => false]);
        $app = \Yii::$app;
        self::assertNotNull($app);
        $app->set('elasticsearch', $this->db);
    }

    public function testOptions(): void
    {
        $query = (new Query())->stats(['group'])->highlight(['fields' => ['title' => []]])
            ->addAgg('price', 'max', ['field' => 'price'])->addCollapse(['field' => 'brand'])
            ->fields('a')->scriptFields('b')->runtimeMappings('c')->timeout(3000)
            ->options(['size' => 1])->addOptions(['size' => 2])->orWhere(['a' => 1]);
        $query->search_after = [42];
        $command = $query->createCommand();
        self::assertSame(['size' => 2, 'timeout' => 3000], $command->options);
        self::assertSame(['a' => 1], $query->where);
        self::assertSame(['group'], $command->queryParts['stats']);
        self::assertSame(['fields' => ['title' => []]], $command->queryParts['highlight']);
        self::assertSame(['field' => 'brand'], $command->queryParts['collapse']);
        self::assertSame([42], $command->queryParts['search_after']);
        self::assertSame(['a'], $command->queryParts['fields']);
        self::assertSame(['b'], $command->queryParts['script_fields']);
        self::assertSame(['c'], $command->queryParts['runtime_mappings']);
        self::assertSame(['max' => ['field' => 'price']], $command->queryParts['aggregations']['price']);
        foreach (['options', 'addOptions'] as $method) {
            try {
                $query->$method(1);
                self::fail('Expected invalid options');
            } catch (\yii\base\InvalidArgumentException $e) {
                self::assertStringContainsString('Array parameter expected', $e->getMessage());
            }
        }
    }

    public function testEmulation(): void
    {
        $query = (new Query())->emulateExecution();
        self::assertSame([], $query->all());
        self::assertFalse($query->one());
        self::assertSame([], $query->delete());
        self::assertNull($query->scalar('a'));
        self::assertSame([], $query->column('a'));
        self::assertSame(0, $query->count());
        $empty = ['hits' => ['total' => 0, 'hits' => []]];
        self::assertSame($empty, $query->search());
        self::assertSame($empty, Customer::find()->emulateExecution()->search());
        self::assertSame([], $this->db->requests);
    }

    public function testSearchFailure(): void
    {
        $query = new Query();
        foreach ([
            fn () => $query->all(),
            fn () => $query->one(),
            fn () => $query->column('name'),
            fn () => $query->batch('1m', $this->db)->rewind(),
            fn () => Customer::find()->search($this->db),
            fn () => Customer::find()->column('_id', $this->db),
        ] as $run) {
            $this->db->responses = [false];
            try {
                $run();
                self::fail('Expected failed search');
            } catch (Exception $e) {
                self::assertSame('Elasticsearch search query failed.', $e->getMessage());
            }
        }
    }

    public function testStoredFieldsAndIndexing(): void
    {
        $row = ['_id' => 7, '_source' => ['name' => 'Jane'], 'fields' => ['age' => [32]]];
        $this->db->responses = array_fill(0, 5, ['hits' => ['hits' => [$row]]]);
        $query = new Query();
        self::assertSame(32, $query->scalar('age'));
        self::assertSame([[32]], $query->column('age'));
        self::assertSame(['Jane' => $row], $query->indexBy('name')->search()['hits']['hits']);
        $query->indexBy(static fn (array $hit): int => $hit['_id']);
        self::assertSame([7 => $row], $query->search()['hits']['hits']);
        self::assertSame([7 => $row], $query->all());
        $this->db->responses = [[], [], []];
        self::assertSame([], $query->column('age'));
        self::assertSame([], Customer::find()->column('_id', $this->db));
        self::assertSame(0, $query->count());
    }

    public function testDeleteByQuery(): void
    {
        $this->db->responses = [['deleted' => 2]];
        $query = (new Query())->from('i', 't')->where(['a' => 1]);
        self::assertSame(['deleted' => 2], $query->delete());
        self::assertSame('i/t/_delete_by_query', $this->db->requests[0][1]);
        $command = $query->createCommand();
        $command->queryParts['filter'] = ['term' => ['b' => 2]];
        $command->deleteByQuery();
        self::assertSame(['term' => ['b' => 2]], json_decode((string) $this->db->requests[1][2], true)['filter']);
    }

    public function testConditions(): void
    {
        $builder = $this->db->getQueryBuilder();
        self::assertSame(
            [['_uid' => 'asc'], ['age' => ['order' => 'desc']]],
            $builder->buildOrderBy(['_id', 'age' => ['order' => 'desc']])
        );
        self::assertSame(['range' => ['_uid' => ['gte' => 2]]], $builder->buildCondition(['>=', '_id', 2]));
        self::assertNull($builder->buildCondition(['or', []]));
        $range = $builder->buildCondition(['not between', 'a', 1, 2]);
        self::assertNotNull($range);
        self::assertArrayHasKey('must_not', $range['bool']);
        $missing = $builder->buildCondition(['in', 'a', [null]]);
        self::assertNotNull($missing);
        self::assertSame(['exists' => ['field' => 'a']], $missing['bool']['must_not']);
        foreach (['_id', 'a'] as $column) {
            $filter = $builder->buildCondition(['in', $column, [[$column => 1], null]]);
            self::assertNotNull($filter);
            self::assertCount(2, $filter['bool']['should']);
        }
    }

    public function testInvalidConditions(): void
    {
        $builder = $this->db->getQueryBuilder();
        foreach (['sql', ['between', '_id', 1, 2], ['in', ['a', 'b'], [[1, 2]]], ['like', 'a', 'b']] as $condition) {
            try {
                $builder->buildCondition($condition);
                self::fail('Unsupported condition accepted');
            } catch (NotSupportedException $e) {
                self::assertStringContainsString('not supported', $e->getMessage());
            }
        }
        foreach (['unknown', 'not', 'between', 'in', '>'] as $operator) {
            try {
                $builder->buildCondition([$operator]);
                self::fail('Invalid condition accepted');
            } catch (\yii\base\InvalidArgumentException $e) {
                self::assertStringContainsString($operator, $e->getMessage());
            }
        }
    }

    public function testInvalidBooleanOperator(): void
    {
        $this->expectException(\yii\base\InvalidArgumentException::class);
        $this->expectExceptionMessage("Operator should be 'or' or 'and'");
        $this->invokeMethod($this->db->getQueryBuilder(), 'buildBoolCondition', ['xor', []]);
    }

    public function testInvalidRangeOperator(): void
    {
        $this->expectException(\yii\base\InvalidArgumentException::class);
        $this->expectExceptionMessage("Operator '=' is not implemented.");
        $this->invokeMethod($this->db->getQueryBuilder(), 'buildHalfBoundedRangeCondition', ['=', ['age', 1]]);
    }

    public function testProvider(): void
    {
        $provider = new ActiveDataProvider(['query' => new Query()]);
        $provider->setQueryResults(['aggregations' => ['price' => [1]], 'suggest' => ['term' => [2]]]);
        self::assertSame([1], $provider->getAggregation('price'));
        self::assertSame([2], $provider->getSuggestion('term'));
        self::assertSame(0, $provider->getTotalCount());
        foreach (['getAggregation', 'getSuggestion'] as $method) {
            try {
                $provider->$method('missing');
                self::fail('Missing result accepted');
            } catch (InvalidCallException $e) {
                self::assertStringContainsString('missing', $e->getMessage());
            }
        }
        foreach (['id', static fn (array $model): int => $model['id']] as $key) {
            $provider = new ActiveDataProvider(['key' => $key]);
            $provider->setModels([['id' => 4]]);
            self::assertSame([4], $provider->getKeys());
        }
    }

    public function testInvalidProvider(): void
    {
        foreach (['getModels', 'getTotalCount'] as $method) {
            try {
                (new ActiveDataProvider())->$method();
                self::fail('Missing query accepted');
            } catch (InvalidConfigException $e) {
                self::assertStringContainsString(Query::class, $e->getMessage());
            }
        }
    }
}
