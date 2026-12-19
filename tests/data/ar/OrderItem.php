<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch\data\ar;

use yii\elasticsearch\Command;

/**
 * Class OrderItem
 *
 * @property integer $order_id
 * @property integer $item_id
 * @property integer $quantity
 * @property int|float $subtotal
 * @property-read Order $order
 * @property-read Item $item
 */
class OrderItem extends ActiveRecord
{
    public mixed $total = null;

    public function attributes()
    {
        return ['order_id', 'item_id', 'quantity', 'subtotal'];
    }

    public function getOrder(): \yii\db\ActiveQueryInterface
    {
        return $this->hasOne(Order::class, ['_id' => 'order_id']);
    }

    public function getItem(): \yii\db\ActiveQueryInterface
    {
        return $this->hasOne(Item::class, ['_id' => 'item_id']);
    }

    /**
     * sets up the index for this record
     * @param Command $command
     */
    public static function setUpMapping($command): void
    {
        $command->setMapping(static::index(), static::type(), [
            'properties' => [
                'order_id' => ['type' => 'integer'],
                'item_id'  => ['type' => 'integer'],
                'quantity' => ['type' => 'integer'],
                'subtotal' => ['type' => 'integer'],
            ]
        ]);
    }
}
