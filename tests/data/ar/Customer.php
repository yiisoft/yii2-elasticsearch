<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch\data\ar;

use yii\elasticsearch\Command;
use yiiunit\extensions\elasticsearch\ActiveRecordTest;

/**
 * Class Customer
 *
 * @property integer $id
 * @property string|null $name
 * @property string|null $email
 * @property string|null $address
 * @property integer|null $status
 * @property bool $is_active
 * @property-read Order[] $orders
 * @property-read Order[] $expensiveOrders
 * @property-read Order[] $ordersWithItems
 */
class Customer extends ActiveRecord
{
    public const int STATUS_ACTIVE = 1;
    public const int STATUS_INACTIVE = 2;

    #[\Override]
    public function attributes()
    {
        return ['name', 'email', 'address', 'status', 'is_active'];
    }

    public function getOrders(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Order::class, ['customer_id' => '_id'])->orderBy('created_at');
    }

    public function getExpensiveOrders(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Order::class, ['customer_id' => '_id'])
            ->where([ 'gte', 'total', 50 ])
            ->orderBy('_id');
    }

    public function getOrdersWithItems(): \yii\db\ActiveQueryInterface
    {
        /** @var \yii\elasticsearch\ActiveQuery $query */
        $query = $this->hasMany(Order::class, ['customer_id' => '_id']);
        return $query->with('orderItems');
    }

    /**
     * @param array<mixed> $changedAttributes
     */
    #[\Override]
    public function afterSave($insert, $changedAttributes): void
    {
        ActiveRecordTest::$afterSaveInsert = $insert;
        ActiveRecordTest::$afterSaveNewRecord = $this->isNewRecord;
        parent::afterSave($insert, $changedAttributes);
    }

    /**
     * sets up the index for this record
     * @param Command $command
     */
    public static function setUpMapping($command): void
    {
        $command->setMapping(static::index(), static::type(), [
            'properties' => [
                'name' => ['type' => 'keyword',  'store' => true],
                'email' => ['type' => 'keyword', 'store' => true],
                'address' => ['type' => 'text'],
                'status' => ['type' => 'integer', 'store' => true],
                'is_active' => ['type' => 'boolean', 'store' => true],
            ]
        ]);
    }

    /**
     * @inheritdoc
     * @return CustomerQuery
     */
    #[\Override]
    public static function find()
    {
        return new CustomerQuery(get_called_class());
    }
}
