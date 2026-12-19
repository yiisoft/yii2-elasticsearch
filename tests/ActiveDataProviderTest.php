<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use yii\elasticsearch\ActiveDataProvider;
use yii\elasticsearch\Connection;
use yii\elasticsearch\Query;
use yiiunit\extensions\elasticsearch\data\ar\ActiveRecord;
use yiiunit\extensions\elasticsearch\data\ar\Customer;

class ActiveDataProviderTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        /* @var $db Connection */
        $db = ActiveRecord::$db = $this->getConnection();

        // delete index
        if ($db->createCommand()->indexExists(Customer::index())) {
            $db->createCommand()->deleteIndex(Customer::index());
        }
        $db->createCommand()->createIndex(Customer::index());

        $command = $db->createCommand();
        Customer::setUpMapping($command);

        $db->createCommand()->refreshIndex(Customer::index());

        $customer = new Customer();
        $customer->_id = 1;
        $customer->setAttributes(['email' => 'user1@example.com', 'name' => 'user1', 'address' => 'address1', 'status' => 1], false);
        $customer->save(false);
        $customer = new Customer();
        $customer->_id = 2;
        $customer->setAttributes(['email' => 'user2@example.com', 'name' => 'user2', 'address' => 'address2', 'status' => 1], false);
        $customer->save(false);
        $customer = new Customer();
        $customer->_id = 3;
        $customer->setAttributes(['email' => 'user3@example.com', 'name' => 'user3', 'address' => 'address3', 'status' => 2], false);
        $customer->save(false);

        $db->createCommand()->refreshIndex(Customer::index());
    }

    // Tests :

    public function testQuery(): void
    {
        $query = new Query();
        $query->from(Customer::index(), 'customer');

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
        ]);
        $models = $provider->getModels();
        $this->assertCount(3, $models);

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
            'pagination' => [
                'pageSize' => 1,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertCount(1, $models);
    }

    public function testGetAggregations(): void
    {
        $provider = new ActiveDataProvider([
            'query' => Customer::find()->addAggregate('agg_status', [
                'terms' => [
                    'field' => 'status'
                ]
            ]),
        ]);
        $models = $provider->getModels();
        $this->assertCount(3, $models);

        $aggregations = $provider->getAggregations();
        $buckets = $aggregations['agg_status']['buckets'];
        $this->assertCount(2, $buckets);
        $status_1 = $buckets[array_search(1, array_column($buckets, 'key'))];
        $status_2 = $buckets[array_search(2, array_column($buckets, 'key'))];

        $this->assertEquals(2, $status_1['doc_count']);
        $this->assertEquals(1, $status_2['doc_count']);
    }

    public function testActiveQuery(): void
    {
        $provider = new ActiveDataProvider([
            'query' => Customer::find(),
        ]);
        $models = $provider->getModels();
        $this->assertCount(3, $models);
        $this->assertInstanceOf(Customer::class, $models[0]);
        $this->assertInstanceOf(Customer::class, $models[1]);

        $provider = new ActiveDataProvider([
            'query' => Customer::find(),
            'pagination' => [
                'pageSize' => 1,
            ]
        ]);
        $models = $provider->getModels();
        $this->assertCount(1, $models);
    }

    public function testNonexistentIndex(): void
    {
        $query = new Query();
        $query->from('nonexistent', 'nonexistent');

        $provider = new ActiveDataProvider([
            'query' => $query,
            'db' => $this->getConnection(),
        ]);

        // as of ES 2.0 querying a non-existent index returns a 404
        $this->expectException('\yii\elasticsearch\Exception');
        $models = $provider->getModels();
    }

    public function testRefresh(): void
    {
        $dataProvider = new ActiveDataProvider([
            'query' => Customer::find(),
        ]);
        $this->assertEquals(3, $dataProvider->getTotalCount());

        // Create new query and set to the same dataprovider
        $dataProvider->query = Customer::find()->where(['name' => 'user2']);
        $dataProvider->refresh();
        $this->assertEquals(1, $dataProvider->getTotalCount());
    }

    public function testTotalCountAfterSearch(): void
    {
        $query = Customer::find();
        $provider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 2,
            ],
        ]);

        $pagination = $provider->getPagination();
        $this->assertNotFalse($pagination);
        $this->assertEquals(0, $pagination->getPageCount());
        $this->assertCount(2, $provider->getModels());
        $this->assertEquals(2, $pagination->getPageCount());
        $this->assertEquals(3, $provider->getTotalCount());

        $query->andWhere(['name' => 'user2']);
        $provider->prepare(true);
        $this->assertCount(1, $provider->getModels());
        $this->assertEquals(1, $pagination->getPageCount());
        $this->assertEquals(1, $provider->getTotalCount());
    }
}
