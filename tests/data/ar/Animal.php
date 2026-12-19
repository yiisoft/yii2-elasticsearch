<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch\data\ar;

/**
 * @property string $species
 *
 * @author Jose Lorente <jose.lorente.martin@gmail.com>
 * @since 2.0
 */
class Animal extends ActiveRecord
{
    public mixed $does = null;

    public static function index()
    {
        return 'animals';
    }

    public static function type()
    {
        return 'animal';
    }

    #[\Override]
    public function attributes()
    {
        return ['species'];
    }

    /**
     * sets up the index for this record
     * @param \yii\elasticsearch\Command $command
     */
    public static function setUpMapping($command): void
    {
        $command->setMapping(static::index(), static::type(), [
            'properties' => [
                'species' => ['type' => 'keyword']
            ]
        ]);
    }

    #[\Override]
    public function init(): void
    {
        parent::init();
        $this->species = get_called_class();
    }

    public function getDoes(): mixed
    {
        return $this->does;
    }

    /**
     *
     * @param array{_source: array{species: class-string<Animal>}} $row
     * @return Animal
     */
    #[\Override]
    public static function instantiate($row)
    {
        $class = $row['_source']['species'];
        return new $class();
    }
}
