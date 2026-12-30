<?php

namespace Kirby\Cms;

use Kirby\Exception\Exception;
use Kirby\Filesystem\F;
use Kirby\Tests\ErrorLog;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use WeakReference;
use Whoops\Handler\CallbackHandler;
use Whoops\Handler\PlainTextHandler;

#[CoversClass(App::class)]
class AppErrorsTest extends TestCase
{
	protected App|null $originalApp;

	protected function setUp(): void
	{
		parent::setUp();

		// Whoops is normally enabled by default, but disabled in CI
		// to reduce memory leaks; in this test class we need it!
		$this->originalApp = $this->app;
		$this->app = $this->originalApp->clone([
			'options' => [
				'whoops' => true
			]
		]);
	}

	protected function tearDown(): void
	{
		$unsetMethod = new ReflectionMethod(App::class, 'unsetWhoopsHandler');

		$app = App::instance();
		$unsetMethod->invoke($app);
		$unsetMethod->invoke($this->app);
		$unsetMethod->invoke($this->originalApp);

		parent::tearDown();
		$this->originalApp = null;
	}

	/**
	 * Convert output to returned variable
	 */
	protected function captureOutput(string|CallbackHandler $path): false|string
	{
		ob_start();

		if ($path instanceof CallbackHandler) {
			$path->handle();
		} else {
			F::load($path);
		}

		$response = ob_get_clean();

		return $response;
	}

	public function testDisguiseFilePath(): void
	{
		$app = new App([
			'roots' => [
				'index' => '/var/www',
				'kirby' => '/var/www/kirby'
			]
		]);

		$this->assertSame('{kirby}/src/Cms/App.php', $app->disguiseFilePath('/var/www/kirby/src/Cms/App.php'));
		$this->assertSame('{site}/config/config.php', $app->disguiseFilePath('/var/www/site/config/config.php'));
		$this->assertSame('{index}/index.php', $app->disguiseFilePath('/var/www/index.php'));
		$this->assertSame('/var/log/php.log', $app->disguiseFilePath('/var/log/php.log'));
	}

	public function testExceptionHook(): void
	{
		$result = null;

		$app = $this->app->clone([
			'hooks' => [
				'system.exception' => function ($exception) use (&$result): void {
					$result = $exception->getMessage();
				}
			]
		]);

		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');

		$whoops  = $whoopsMethod->invoke($app);
		$handler = $whoops->getHandlers()[1];

		// test CallbackHandler with \Exception class
		$exception = new \Exception('Some error message');
		$handler->setException($exception);

		// handle the exception
		$this->captureOutput($handler);

		$this->assertSame('Some error message', $result);
		$this->assertStringContainsString('Exception: Some error message in', ErrorLog::$log);
	}

	public function testExceptionHookDisableLogging(): void
	{
		$result = null;

		$app = $this->app->clone([
			'hooks' => [
				'system.exception' => function ($exception) use (&$result) {
					$result = $exception->getMessage();
					return false;
				}
			]
		]);

		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');

		$whoops  = $whoopsMethod->invoke($app);
		$handler = $whoops->getHandlers()[1];

		// test CallbackHandler with \Exception class
		$exception = new \Exception('Some error message');
		$handler->setException($exception);

		// handle the exception
		$this->captureOutput($handler);

		$this->assertSame('Some error message', $result);
		$this->assertSame('', ErrorLog::$log);
	}

	public function testHandleCliErrors(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$testMethod   = new ReflectionMethod(App::class, 'handleCliErrors');

		$app    = App::instance();
		$whoops = $whoopsMethod->invoke($app);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\PlainTextHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);
	}

	public function testHandleErrors1(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$testMethod   = new ReflectionMethod(App::class, 'handleErrors');

		$app = $this->app->clone([
			'cli' => true
		]);

		$whoops = $whoopsMethod->invoke($app);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\PlainTextHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);
	}

	public function testHandleErrors2(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$testMethod   = new ReflectionMethod(App::class, 'handleErrors');

		$app = $this->app->clone([
			'cli' => false,
			'server' => [
				'HTTP_ACCEPT' => 'application/json'
			]
		]);

		$whoops = $whoopsMethod->invoke($app);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);
	}

	public function testHandleErrors3(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$testMethod   = new ReflectionMethod(App::class, 'handleErrors');

		$app = $this->app->clone([
			'cli' => false,
			'server' => [
				'HTTP_ACCEPT' => 'text/html'
			],
			'roots' => [
				'index' => '/dev/null'
			],
			'options' => [
				'debug' => true
			]
		]);
		$whoops = $whoopsMethod->invoke($app);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\PrettyPageHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);
	}

	public function testHandleErrorsDoesNotRetainReplacedApp(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$testMethod   = new ReflectionMethod(App::class, 'handleErrors');

		$app       = new App(['options' => ['whoops' => true]]);
		$reference = WeakReference::create($app);

		// keep the `Run` instance around, exactly like the shutdown
		// function does in production, and install the handlers
		$whoops = $whoopsMethod->invoke($app);
		$testMethod->invoke($app);
		unset($app);

		// replacing the app is what a long-running server, the Kirby CLI
		// and this test suite do over and over again; it also releases the
		// static closures from `AppTranslations::i18n()`, which always keep
		// the most recent app alive on purpose
		$next = new App(['options' => ['whoops' => true]]);
		$testMethod->invoke($next);

		gc_collect_cycles();

		// Whoops registers every `Run` instance via `register_shutdown_function()`
		// and never releases it again, not even on `unregister()`. A handler that
		// referenced its app strongly would therefore keep it – and its entire
		// page tree – alive for the rest of the process.
		$this->assertNull($reference->get());

		// the handlers had to stay installed for the assertion above,
		// so unregister them now to not leak them into other tests
		$whoops->unregister();
	}

	public function testHandleErrorsGlobalSetting(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$testMethod   = new ReflectionMethod(App::class, 'handleErrors');

		$whoopsEnabled  = $whoopsMethod->invoke($this->app);
		$whoopsDisabled = $whoopsMethod->invoke($this->originalApp);

		$testMethod->invoke($this->app);
		$handlers = $whoopsEnabled->getHandlers();
		$this->assertCount(2, $handlers);

		$testMethod->invoke($this->originalApp);
		$handlers = $whoopsDisabled->getHandlers();
		$this->assertCount(0, $handlers);

		App::$enableWhoops = true;

		$testMethod->invoke($this->app);
		$handlers = $whoopsEnabled->getHandlers();
		$this->assertCount(2, $handlers);

		$testMethod->invoke($this->originalApp);
		$handlers = $whoopsDisabled->getHandlers();
		$this->assertCount(2, $handlers);
	}

	public function testHandleHtmlErrors(): void
	{
		$whoopsMethod  = new ReflectionMethod(App::class, 'whoops');
		$optionsMethod = new ReflectionMethod(App::class, 'optionsFromProps');
		$testMethod    = new ReflectionMethod(App::class, 'handleHtmlErrors');

		$app    = App::instance();
		$whoops = $whoopsMethod->invoke($app);

		// without options
		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);
		$this->assertSame($this->captureOutput($app->root('kirby') . '/views/fatal.php'), $this->captureOutput($handlers[0]));
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		// without fatal closure
		$optionsMethod->invoke($app, ['fatal' => fn () => 'Fatal Error Test!']);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);
		$this->assertSame('Fatal Error Test!', $this->captureOutput($handlers[0]));
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		// disabling Whoops without debugging doesn't matter
		$optionsMethod->invoke($app, ['debug' => false, 'whoops' => false]);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		// with debugging enabled
		$optionsMethod->invoke($app, ['debug' => true, 'whoops' => true]);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\PrettyPageHandler', $handlers[0]);
		$this->assertSame('Kirby CMS Debugger', $handlers[0]->getPageTitle());
		$this->assertSame(dirname(__DIR__, 3) . '/assets', $handlers[0]->getResourcePaths()[0]);
		$this->assertFalse($handlers[0]->getEditorHref('test', 1));
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		// with debugging enabled and editor
		$optionsMethod->invoke($app, ['debug' => true, 'whoops' => true, 'editor' => 'vscode']);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);

		$this->assertInstanceOf('Whoops\Handler\PrettyPageHandler', $handlers[0]);
		$this->assertSame('Kirby CMS Debugger', $handlers[0]->getPageTitle());
		$this->assertSame(dirname(__DIR__, 3) . '/assets', $handlers[0]->getResourcePaths()[0]);
		$this->assertSame('vscode://file/test:1', $handlers[0]->getEditorHref('test', 1));
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		// with debugging enabled, but without Whoops
		$optionsMethod->invoke($app, ['debug' => true, 'whoops' => false]);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(0, $handlers);
	}

	public function testHandleJsonErrors(): void
	{
		$whoopsMethod  = new ReflectionMethod(App::class, 'whoops');
		$optionsMethod = new ReflectionMethod(App::class, 'optionsFromProps');
		$testMethod    = new ReflectionMethod(App::class, 'handleJsonErrors');

		$app    = App::instance();
		$whoops = $whoopsMethod->invoke($app);

		$testMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		// test CallbackHandler with default
		$this->assertSame(json_encode([
			'status' => 'error',
			'code' => 500,
			'details' => null,
			'message' => 'An unexpected error occurred! Enable debug mode for more info: https://getkirby.com/docs/reference/system/options/debug'
		]), $this->captureOutput($handlers[0]));

		// test CallbackHandler with \Exception class
		$exception = new \Exception('Some error message', 30);
		$handlers[0]->setException($exception);

		$this->assertSame(json_encode([
			'status' => 'error',
			'code' => 30,
			'details' => null,
			'message' => 'An unexpected error occurred! Enable debug mode for more info: https://getkirby.com/docs/reference/system/options/debug'
		]), $this->captureOutput($handlers[0]));

		// test CallbackHandler with \Kirby\Exception\Exception class
		$exception = new Exception(
			data: [],
			details: ['Some error message']
		);
		$handlers[0]->setException($exception);

		$this->assertSame(json_encode([
			'status' => 'error',
			'code' => 'error.general',
			'details' => [
				'Some error message'
			],
			'message' => 'An unexpected error occurred! Enable debug mode for more info: https://getkirby.com/docs/reference/system/options/debug'
		]), $this->captureOutput($handlers[0]));

		// with debugging enabled
		$optionsMethod->invoke($app, ['debug' => true, 'whoops' => true]);

		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);

		// expose the trace method to make it testable in the output below
		$tracer = new class () extends App {
			public function publicTrace(Exception $exception, string|false $editor): array
			{
				return $this->trace($exception, $editor);
			}
		};

		$this->assertSame(json_encode([
			'status'    => 'error',
			'exception' => Exception::class,
			'code'      => 'error.general',
			'message'   => 'An error occurred',
			'details'   => [
				'Some error message'
			],
			'file'   => '{kirby}/tests/Cms/App/AppErrorsTest.php',
			'line'   => $exception->getLine(),
			'editor' => null,
			'trace'  => $tracer->publicTrace($exception, false),
		]), $this->captureOutput($handlers[0]));
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);
	}

	public function testHandleJsonErrorsWithInvalidUtf8(): void
	{
		$whoopsMethod  = new ReflectionMethod(App::class, 'whoops');
		$optionsMethod = new ReflectionMethod(App::class, 'optionsFromProps');
		$testMethod    = new ReflectionMethod(App::class, 'handleJsonErrors');

		$app    = App::instance();
		$whoops = $whoopsMethod->invoke($app);

		$testMethod->invoke($app);
		$handler = $whoops->getHandlers()[0];
		$handler->setException(new Exception(
			message: "Message \xC3\x28",
			details: ["Detail \xC3\x28"]
		));

		$json = json_decode($this->captureOutput($handler), true);
		$this->assertSame(["Detail \u{FFFD}("], $json['details']);

		// with debugging enabled
		$optionsMethod->invoke($app, ['debug' => true, 'whoops' => true]);
		$handler = $whoops->getHandlers()[0];

		$json = json_decode($this->captureOutput($handler), true);
		$this->assertSame("Message \u{FFFD}(", $json['message']);
		$this->assertSame(["Detail \u{FFFD}("], $json['details']);
	}

	public function testSetUnsetWhoopsHandler(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');
		$setMethod    = new ReflectionMethod(App::class, 'setWhoopsHandler');
		$unsetMethod  = new ReflectionMethod(App::class, 'unsetWhoopsHandler');

		$app    = App::instance();
		$whoops = $whoopsMethod->invoke($app);

		$setMethod->invoke($app, new PlainTextHandler());
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\PlaintextHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		$setMethod->invoke($app, function (): void {
			// empty callback
		});
		$handlers = $whoops->getHandlers();
		$this->assertCount(2, $handlers);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[0]);
		$this->assertInstanceOf('Whoops\Handler\CallbackHandler', $handlers[1]);

		$unsetMethod->invoke($app);
		$handlers = $whoops->getHandlers();
		$this->assertCount(0, $handlers);
	}

	public function testWhoops(): void
	{
		$whoopsMethod = new ReflectionMethod(App::class, 'whoops');

		$app = App::instance();

		$whoops1 = $whoopsMethod->invoke($app);
		$this->assertInstanceOf('Whoops\Run', $whoops1);

		$whoops2 = $whoopsMethod->invoke($app);
		$this->assertInstanceOf('Whoops\Run', $whoops2);
		$this->assertSame($whoops1, $whoops2);
	}
}
