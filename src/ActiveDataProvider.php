<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\elasticsearch;

use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\ActiveQueryInterface;

/**
 * ActiveDataProvider is an enhanced version of [[\yii\data\ActiveDataProvider]] specific to the Elasticsearch.
 * It allows to fetch not only rows and total rows count, but full query results including aggregations and so on.
 *
 * Note: this data provider fetches result models and total count using single Elasticsearch query, so results total
 * count will be fetched after pagination limit applying, which eliminates ability to verify if requested page number
 * actually exist. Data provider disables [[yii\data\Pagination::$validatePage]] automatically because of this.
 *
 * @property-read array<mixed> $aggregations All aggregations results.
 * @property array<mixed> $queryResults Full query results.
 * @property-read array<mixed> $suggestions All suggestions results.
 *
 * @author Paul Klimov <klimov.paul@gmail.com>
 * @since 2.0.5
 */
class ActiveDataProvider extends \yii\data\ActiveDataProvider
{
    /**
     * @var array<mixed>|null the full query results.
     */
    private ?array $_queryResults = null;


    /**
     * @param array<mixed> $results full query results
     */
    public function setQueryResults($results): void
    {
        $this->_queryResults = $results;
    }

    /**
     * @return array<mixed> full query results
     */
    public function getQueryResults()
    {
        if (!is_array($this->_queryResults)) {
            $this->prepare();
        }
        return $this->_queryResults ?? [];
    }

    /**
     * @inheritdoc
     */
    #[\Override]
    public function prepare($forcePrepare = false): void
    {
        if ($forcePrepare) {
            $this->refresh();
        }
        parent::prepare($forcePrepare);
    }

    /**
     * @return array<mixed> all aggregations results
     */
    public function getAggregations()
    {
        $results = $this->getQueryResults();
        return isset($results['aggregations']) ? $results['aggregations'] : [];
    }

    /**
     * Returns results of the specified aggregation.
     * @param string $name aggregation name.
     * @return array<mixed> aggregation results.
     * @throws InvalidCallException if query results do not contain the requested aggregation.
     */
    public function getAggregation($name)
    {
        $aggregations = $this->getAggregations();
        if (!isset($aggregations[$name])) {
            throw new InvalidCallException("Aggregation '{$name}' not found.");
        }
        return $aggregations[$name];
    }

    /**
     * @return array<mixed> all suggestions results
     */
    public function getSuggestions()
    {
        $results = $this->getQueryResults();
        return isset($results['suggest']) ? $results['suggest'] : [];
    }

    /**
     * Returns results of the specified suggestion.
     * @param string $name suggestion name.
     * @return array<mixed> suggestion results.
     * @throws InvalidCallException if query results do not contain the requested suggestion.
     */
    public function getSuggestion($name)
    {
        $suggestions = $this->getSuggestions();
        if (!isset($suggestions[$name])) {
            throw new InvalidCallException("Suggestion '{$name}' not found.");
        }
        return $suggestions[$name];
    }

    /**
     * {@inheritdoc}
     * @return array<mixed>
     */
    #[\Override]
    protected function prepareModels()
    {
        if (!$this->query instanceof Query) {
            throw new InvalidConfigException('The "query" property must be an instance "' . Query::class . '" or its subclasses.');
        }

        $query = clone $this->query;
        if (($pagination = $this->getPagination()) !== false) {
            // pagination fails to validate page number, because total count is unknown at this stage
            $pagination->validatePage = false;
            $query->limit($pagination->getLimit())->offset($pagination->getOffset());
        }
        if (($sort = $this->getSort()) instanceof \yii\data\Sort) {
            $query->addOrderBy($sort->getOrders());
        }

        /** @var Connection|null $db */
        $db = $this->db;
        $results = $query->search($db);
        $this->setQueryResults($results);
        if ($pagination !== false) {
            $pagination->totalCount = $this->getTotalCount();
        }
        return $results['hits']['hits'];
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    protected function prepareTotalCount()
    {
        if (!$this->query instanceof Query) {
            throw new InvalidConfigException('The "query" property must be an instance "' . Query::class . '" or its subclasses.');
        }

        $results = $this->getQueryResults();
        if (isset($results['hits']['total'])) {
            return is_array($results['hits']['total']) ? (int) $results['hits']['total']['value'] : (int) $results['hits']['total'];
        }
        return 0;
    }

    /**
     * {@inheritdoc}
     * @param array<mixed> $models
     * @return array<mixed>
     */
    #[\Override]
    protected function prepareKeys($models)
    {
        $keys = [];
        if ($this->key !== null) {
            foreach ($models as $model) {
                if (is_string($this->key)) {
                    $keys[] = $model[$this->key];
                } else {
                    $keys[] = call_user_func($this->key, $model);
                }
            }

            return $keys;
        } elseif ($this->query instanceof ActiveQueryInterface) {
            foreach ($models as $model) {
                $keys[] = $model->primaryKey;
            }
            return $keys;
        } else {
            return array_keys($models);
        }
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function refresh(): void
    {
        parent::refresh();
        $this->_queryResults = null;
    }
}
