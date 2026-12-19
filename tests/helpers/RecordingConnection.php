<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch\helpers;

use yii\elasticsearch\Connection;

final class RecordingConnection extends Connection
{
    /** @var list<array{string, string, ?string, bool}> */
    public array $requests = [];
    /** @var list<mixed> */
    public array $responses = [];

    #[\Override]
    protected function httpRequest($method, $url, $requestBody = null, $raw = false)
    {
        $path = is_array($url) ? $url[2] : $url;
        $this->requests[] = [$method, $path, $requestBody, $raw];
        $response = array_shift($this->responses);
        if ($response instanceof \Throwable) {
            throw $response;
        }
        return $response;
    }
}
