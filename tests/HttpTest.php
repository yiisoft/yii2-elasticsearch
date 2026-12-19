<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use yii\base\InvalidConfigException;
use yii\elasticsearch\Connection;
use yii\elasticsearch\Exception;
use yiiunit\extensions\elasticsearch\helpers\RecordingConnection;

final class HttpTest extends TestCase
{
    public function testNodeConfiguration(): void
    {
        foreach ([[], [[]], [['http_address' => 'host', 'protocol' => 'ftp']]] as $nodes) {
            try {
                (new Connection(['nodes' => $nodes]))->open();
                self::fail('Expected invalid node configuration');
            } catch (InvalidConfigException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testDiscovery(): void
    {
        $db = new RecordingConnection();
        $db->responses = [['nodes' => [[], ['http' => ['publish_address' => 'host:9200']]]]];
        $db->open();
        self::assertSame('http://127.0.0.1:9200/_nodes/_all/http', $db->requests[0][1]);
        self::assertSame(['host:9200'], array_column($db->nodes, 'http_address'));
        $db->close();
        $this->expectExceptionMessage('Cluster autodetection did not find any active node');
        $db->open();
    }

    public function testConnectionLifecycle(): void
    {
        $db = $this->getConnection(false);
        $db->close();
        self::assertSame('elasticsearch', $db->getDriverName());
        $address = $db->nodes[0]['http_address'];
        if (!str_starts_with($address, 'inet[')) {
            $db->nodes[0]['http_address'] = "inet[/$address]";
        }
        $db->curlOptions = [CURLOPT_NOPROXY => '*'];
        $db->connectionTimeout = 5;
        $db->dataTimeout = 10;
        $db->auth = ['username' => 'test', 'password' => 'test'];
        $db->open();
        self::assertTrue($db->getIsActive());
        self::assertArrayHasKey('version', $db->getNodeInfo());
        self::assertArrayHasKey('nodes', $db->getClusterState());
        self::assertNotEmpty($db->get('_cat/health', ['v' => 'true']));
        serialize($db);
        self::assertFalse($db->getIsActive());
    }

    public function testInvalidAuth(): void
    {
        $db = $this->getConnection();
        foreach (['Username' => ['password' => 'p'], 'Password' => ['username' => 'u']] as $name => $auth) {
            $db->auth = $auth;
            try {
                $db->getNodeInfo();
                self::fail('Incomplete credentials accepted');
            } catch (InvalidConfigException $e) {
                self::assertStringStartsWith($name, $e->getMessage());
            }
        }
    }

    public function testTransportFailure(): void
    {
        $db = new Connection(['autodetectCluster' => false, 'nodes' => [['http_address' => '127.0.0.1:65536']]]);
        $db->open();
        try {
            $db->getNodeInfo();
            self::fail('Invalid port accepted');
        } catch (Exception $e) {
            self::assertSame('Elasticsearch Database Exception', $e->getName());
            self::assertIsArray($e->errorInfo);
            self::assertSame('GET', $e->errorInfo['requestMethod']);
            self::assertSame('http://127.0.0.1:65536/', $e->errorInfo['requestUrl']);
        }
    }

    public function testInvalidResponses(): void
    {
        $db = new Connection();
        foreach ([
            [200, ['content-length' => '5'], 'abc', 'Incomplete data', 'abc'],
            [200, [], 'abc', 'Unsupported data received from Elasticsearch: unknown', 'abc'],
            [200, ['content-type' => 'text/html'], '<p>', 'Unsupported data', '<p>'],
            [500, [], '{"error":"ParseException[x]"}', 'Elasticsearch request failed', ['error' => "<span style=\"color: red;\">ParseException[</span>\n               x]"]],
        ] as [$status, $headers, $body, $message, $expected]) {
            try {
                $this->invokeMethod($db, 'parseResponse', ['GET', '/test', null, $status, $headers, $body, false]);
                self::fail('Invalid response accepted');
            } catch (Exception $e) {
                self::assertStringStartsWith($message, $e->getMessage());
                self::assertIsArray($e->errorInfo);
                self::assertSame($status, $e->errorInfo['responseCode']);
                self::assertSame($expected, $e->errorInfo['responseBody']);
            }
        }
    }
}
