<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch\data\ar;

use yii\elasticsearch\ActiveQuery;
use yii\elasticsearch\Command;

/**
 * Class Order
 *
 * @property integer $id
 * @property int|null $customer_id
 * @property integer $created_at
 * @property float|int $total
 * @property int[]|null $itemsArray
 *
 * @property-read Item[] $expensiveItemsUsingViaWithCallable
 * @property-read Item[] $cheapItemsUsingViaWithCallable
 * @property-read Item[] $itemsByArrayValue
 * @property-read Customer|null $customer
 * @property-read OrderItem[] $orderItems
 * @property-read Item[] $items
 * @property-read Item[] $itemsIndexed
 * @property-read Item[] $itemsInOrder1
 * @property-read Item[] $itemsInOrder2
 * @property-read Item[] $books
 */
class Order extends ActiveRecord
{
    public function attributes()
    {
        return ['customer_id', 'created_at', 'total', 'itemsArray'];
    }

    public function getCustomer(): \yii\db\ActiveQueryInterface
    {
        return $this->hasOne(Customer::class, ['_id' => 'customer_id']);
    }

    public function getOrderItems(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(OrderItem::class, ['order_id' => '_id']);
    }

    /**
     * A relation to Item defined via array valued attribute
     */
    public function getItemsByArrayValue(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'itemsArray'])->indexBy('_id');
    }

    public function getItems(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems')->orderBy('_id');
    }

    public function getExpensiveItemsUsingViaWithCallable(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems', function (ActiveQuery $q) {
                $q->where(['>=', 'subtotal', 10]);
            });
    }

    public function getCheapItemsUsingViaWithCallable(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems', function (ActiveQuery $q) {
                $q->where(['<', 'subtotal', 10]);
            });
    }

    public function getItemsIndexed(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems')->indexBy('_id');
    }

    public function getItemsInOrder1(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems', function ($q) {
                $q->orderBy(['subtotal' => SORT_ASC]);
            })->orderBy('name');
    }

    public function getItemsInOrder2(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems', function ($q) {
                $q->orderBy(['subtotal' => SORT_DESC]);
            })->orderBy('name');
    }

    public function getBooks(): \yii\db\ActiveQueryInterface
    {
        return $this->hasMany(Item::class, ['_id' => 'item_id'])
            ->via('orderItems')
            ->where(['category_id' => 1]);
    }

    /**
     * sets up the index for this record
     * @param Command $command
     */
    public static function setUpMapping($command): void
    {
        $command->setMapping(static::index(), static::type(), [
            'properties' => [
                'customer_id' => ['type' => 'integer'],
                'total' => ['type' => 'integer'],
            ]
        ]);
    }
}
