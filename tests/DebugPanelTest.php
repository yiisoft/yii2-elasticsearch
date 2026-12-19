<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\elasticsearch;

use Yii;
use yii\base\NotSupportedException;
use yii\debug\controllers\DefaultController;
use yii\debug\LogTarget;
use yii\debug\Module;
use yii\elasticsearch\DebugAction;
use yii\elasticsearch\DebugPanel;
use yii\log\Logger;
use yii\web\Application;
use yii\web\HttpException;
use yii\web\Response;
use yiiunit\extensions\elasticsearch\helpers\RecordingConnection;

final class DebugPanelTest extends TestCase
{
    private DebugPanel $panel;
    private DefaultController $controller;
    private RecordingConnection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mockWebApplication(['components' => ['assetManager' => ['bundles' => false]]]);
        $this->db = new RecordingConnection(['autodetectCluster' => false]);
        $this->db->open();
        $app = Yii::$app;
        self::assertInstanceOf(Application::class, $app);
        $app->set('elasticsearch', $this->db);
        $module = new Module('debug', $app);
        $module->logTarget = new LogTarget($module);
        $this->controller = new class('default', $module) extends DefaultController {
            public function loadData($tag, $maxRetry = 0): void
            {
                $this->summary = ['tag' => $tag];
            }
        };
        $app->controller = $this->controller;
        $this->panel = new DebugPanel(['module' => $module, 'tag' => 'abc', 'id' => 'es']);
    }

    public function testProfile(): void
    {
        $category = 'yii\elasticsearch\Connection::httpRequest';
        $target = $this->controller->module->logTarget;
        self::assertInstanceOf(LogTarget::class, $target);
        $target->messages = [
            ['GET index', Logger::LEVEL_PROFILE_BEGIN, $category, 1, []],
            ['POST index#{}', Logger::LEVEL_PROFILE_BEGIN, $category, 1.1, [['file' => 'test.php', 'line' => 3]]],
            ['POST index#{}', Logger::LEVEL_PROFILE_END, $category, 1.2, []],
            ['GET index', Logger::LEVEL_PROFILE_END, $category, 1.5, []],
            ['ignored', Logger::LEVEL_INFO, $category, 2, []],
        ];
        $this->panel->load($this->panel->save());
        self::assertSame('Elasticsearch', $this->panel->getName());
        self::assertStringContainsString('2 Elasticsearch queries which took 600 ms', $this->panel->getSummary());
        self::assertSame(1, $this->panel->calculateTimings()[1][0]);
        $html = $this->panel->getDetail();
        self::assertStringContainsString('test.php(3)', $html);
        self::assertStringContainsString('<p>{}</p>', $html);
        self::assertStringContainsString('GET index', $html);
    }

    private function action(string $message): DebugAction
    {
        $this->panel->load(['messages' => [[$message, Logger::LEVEL_PROFILE_BEGIN, 'test', microtime(true), []]]]);
        return new DebugAction('elasticsearch-query', $this->controller, [
            'panel' => $this->panel,
            'db' => $this->panel->actions['elasticsearch-query']['db'],
        ]);
    }

    /** @return iterable<string, array{string, ?string, bool|string, string}> */
    public static function requests(): iterable
    {
        yield 'read' => ['GET', null, '{}', '{}'];
        yield 'create' => ['POST', '{"x":1}', 'created', 'created'];
        yield 'replace' => ['PUT', '{}', 'updated', 'updated'];
        yield 'delete' => ['DELETE', null, 'deleted', 'deleted'];
        yield 'exists' => ['HEAD', null, true, 'label-success'];
        yield 'missing' => ['HEAD', null, false, 'label-danger'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('requests')]
    public function testReplay(string $method, ?string $body, bool|string $response, string $expected): void
    {
        $this->db->responses = [$response];
        $action = $this->action("$method path" . ($body === null ? '' : "#$body"));
        $result = $action->run(0, 'abc');
        self::assertSame(['tag' => 'abc'], $this->controller->summary);
        self::assertSame([[$method, 'path?pretty=true', $body, $method !== 'HEAD']], $this->db->requests);
        self::assertStringContainsString($expected, $result['result']);
        $app = Yii::$app;
        self::assertInstanceOf(Application::class, $app);
        self::assertSame(Response::FORMAT_JSON, $app->response->format);
    }

    public function testInvalidLog(): void
    {
        $action = $this->action('invalid');
        foreach ([1 => 404, 0 => 400] as $id => $status) {
            try {
                $action->run($id, 'abc');
                self::fail('Invalid log accepted');
            } catch (HttpException $e) {
                self::assertSame($status, $e->statusCode);
            }
        }
        self::assertSame([], $this->db->requests);
    }

    public function testUnsupportedMethod(): void
    {
        $this->expectException(NotSupportedException::class);
        $this->action('PATCH path')->run(0, 'abc');
    }
}
