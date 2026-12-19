<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use yii\base\InvalidArgumentException;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;
use yii\db\StaleObjectException;
use yii\elasticsearch\ActiveQuery;
use yii\elasticsearch\Connection;
use yii\elasticsearch\Exception;
use yiiunit\extensions\elasticsearch\data\ar\ActiveRecord;
use yiiunit\extensions\elasticsearch\data\ar\Customer;
use yiiunit\extensions\elasticsearch\data\ar\Order;
use yiiunit\extensions\elasticsearch\helpers\RecordingConnection;

final class RecordBehaviorTest extends TestCase
{
    private RecordingConnection $db;
    private ?Connection $previous;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = ActiveRecord::$db ?? null;
        $this->db = new RecordingConnection(['autodetectCluster' => false, 'dslVersion' => 8]);
        ActiveRecord::$db = $this->db;
    }

    protected function tearDown(): void
    {
        ActiveRecord::$db = $this->previous ?? $this->getConnection(false);
        parent::tearDown();
    }

    public function testFindAll(): void
    {
        $row = ['_id' => '42', '_source' => ['name' => 'Jane'], 'found' => true,
            '_score' => 1.5, 'highlight' => ['name' => ['Jane']], '_explanation' => ['value' => 1.5]];
        $this->db->responses = [['docs' => [$row]], ['hits' => ['hits' => [$row]]]];
        self::assertNull(Customer::get(null));
        $model = Customer::findAll([42, 43])[0];
        self::assertSame(1.5, $model->getScore());
        self::assertSame($row['highlight'], $model->getHighlight());
        self::assertSame($row['_explanation'], $model->getExplanation());
        self::assertNull($model->optimisticLock());
        self::assertSame('42', Customer::findAll(['name' => 'Jane'])[0]->getPrimaryKey());
        $this->expectException(InvalidArgumentException::class);
        Customer::findAll(['name' => [['Jane']]]);
    }

    public function testRelations(): void
    {
        $order = new Order(['customer_id' => 42]);
        $this->db->responses = [
            ['hits' => ['hits' => [['_id' => '42', '_source' => ['name' => 'Jane']]]]],
            ['hits' => ['hits' => [['_id' => '42', '_source' => ['name' => 'Jane']]]]],
            ['hits' => ['hits' => []]],
        ];
        $query = new ActiveQuery(Order::class, ['primaryModel' => $order, 'link' => ['customer_id' => '_id']]);
        $query->via('customer')->createCommand();
        $customer = $order->customer;
        self::assertNotNull($customer);
        self::assertSame('42', $customer->getPrimaryKey());
        $result = Customer::find()->with('orders')->search();
        self::assertSame([], $result['hits']['hits'][0]->getRelatedRecords()['orders']);
    }

    public function testPrimaryKeyLinks(): void
    {
        $new = new Customer();
        $saved = new Customer();
        $saved->setPrimaryKey(42);
        $saved->setOldAttributes([]);
        $relation = new ActiveQuery(Customer::class, ['link' => ['_id' => '_id']]);
        $this->invokeMethod($new, 'validateViaRelationLink', [$saved, $relation]);
        $this->invokeMethod($saved, 'validateViaRelationLink', [$new, $relation]);
        self::assertSame(42, $saved->getPrimaryKey());
        $this->expectException(InvalidCallException::class);
        $saved->set_id(43);
    }

    public function testMissingAttributes(): void
    {
        $this->expectException(InvalidConfigException::class);
        (new ActiveRecord())->attributes();
    }

    public function testCancelledWrites(): void
    {
        $cancel = static function (ModelEvent $event): void {
            $event->isValid = false;
        };
        $model = new Customer();
        $model->on(Customer::EVENT_BEFORE_VALIDATE, $cancel);
        self::assertFalse($model->insert());
        self::assertFalse($model->update());
        $model->on(Customer::EVENT_BEFORE_INSERT, $cancel);
        $model->on(Customer::EVENT_BEFORE_UPDATE, $cancel);
        $model->on(Customer::EVENT_BEFORE_DELETE, $cancel);
        self::assertFalse($model->insert(false));
        self::assertFalse($model->update(false));
        self::assertFalse($model->delete());
        self::assertSame([], $this->db->requests);
    }

    public function testMissingDocument(): void
    {
        $this->db->responses = [false, false, false];
        $model = new Customer(['name' => 'Jane']);
        self::assertFalse($model->insert());
        $model->setPrimaryKey(1);
        $model->setOldAttributes([]);
        self::assertSame(0, $model->update(false));
        self::assertSame(0, $model->delete());
    }

    public function testOptimisticLocking(): void
    {
        foreach (['update', 'delete'] as $method) {
            $model = new Customer();
            $options = ['optimistic_locking' => true];
            $write = static fn () => $method === 'update' ? $model->update(false, null, $options) : $model->delete($options);
            $model->name = 'Jane';
            try {
                $write();
                self::fail('Missing version accepted');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('no version', $e->getMessage());
            }
            Customer::populateRecord($model, ['_id' => '7', '_version' => 5, '_source' => ['name' => 'Alice']]);
            $model->name = 'Jane';
            foreach ([409, 500] as $status) {
                $failure = new Exception('write failed', ['responseCode' => $status]);
                $this->db->responses = [$failure];
                try {
                    $write();
                    self::fail('Write failure ignored');
                } catch (StaleObjectException $e) {
                    self::assertSame(409, $status);
                    self::assertSame($failure, $e->getPrevious());
                } catch (Exception $e) {
                    self::assertSame(500, $status);
                    self::assertSame($failure, $e);
                }
                $request = array_pop($this->db->requests);
                self::assertNotNull($request);
                self::assertStringEndsWith('?version=5', $request[1]);
            }
        }
    }

    public function testBulkResponses(): void
    {
        $condition = ['_id' => [1]];
        self::assertSame(0, Customer::updateAllCounters([], $condition));
        $this->db->responses = [['items' => [['delete' => ['status' => 200, 'found' => true]]]]];
        self::assertSame(1, Customer::deleteAll($condition));
        foreach (['updateAll', 'updateAllCounters', 'deleteAll'] as $method) {
            $operation = $method === 'deleteAll' ? 'delete' : 'update';
            $error = ['status' => 400, 'error' => 'invalid'];
            $this->db->responses = [['items' => [[$operation => $error]]]];
            try {
                if ($method === 'deleteAll') {
                    Customer::deleteAll($condition);
                } else {
                    Customer::$method(['status' => 1], $condition);
                }
                self::fail('Bulk failure ignored');
            } catch (Exception $e) {
                self::assertSame([$error], $e->errorInfo);
            }
        }
    }
}
