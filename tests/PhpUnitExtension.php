<?php

namespace Kirby;

use Kirby\Cms\App;
use Kirby\Cms\Core;
use Kirby\Filesystem\Dir;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use ReflectionFunction;

/**
 * PHPUnit extension to bootstrap the tests and
 * manage the temporary directory during testing
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
final class PhpUnitExtension implements Extension
{
	public function bootstrap(
		Configuration $configuration,
		Facade $facade,
		ParameterCollection $parameters
	): void {
		// ensure the temp directory is there
		Dir::make(KIRBY_TMP_DIR);

		// delete the temp directory again after the tests
		$facade->registerSubscriber(new class () implements ExecutionFinishedSubscriber {
			public function notify(ExecutionFinished $event): void
			{
				Dir::remove(KIRBY_TMP_DIR);

				// ParaTest's main process never finishes an execution,
				// so the last worker removes the shared parent directory
				if (getenv('UNIQUE_TEST_TOKEN') !== false) {
					@rmdir(dirname(KIRBY_TMP_DIR));
				}
			}
		});
	}

	public static function init(): void
	{
		define('KIRBY_DIR', dirname(__DIR__));

		// determine a unique path to a temporary directory per checkout outside
		// of the repo, so that file watchers and search indexes ignore it
		$tmpDir = realpath(sys_get_temp_dir()) . '/kirby-tests-' . hash('xxh3', KIRBY_DIR);

		// when running via ParaTest, use a separate directory for each process
		if (getenv('UNIQUE_TEST_TOKEN') !== false) {
			$tmpDir .= '/' . getenv('UNIQUE_TEST_TOKEN');
		}

		define('KIRBY_TMP_DIR', $tmpDir);
		define('KIRBY_TESTING', true);

		// disable Whoops for all tests that don't need it
		// to reduce the impact of memory leaks
		App::$enableWhoops = false;

		// prevent PHPUnit tests from accessing files outside the repo;
		// `Kirby\TestCase` points it to the test's tmp folder for each test
		Core::$indexRoot = '/dev/null';

		// check if the `dump()` helper was overridden, e.g. by Herd
		$dump = new ReflectionFunction('dump');
		define('KIRBY_DUMP_OVERRIDDEN', str_starts_with($dump->getFileName(), KIRBY_DIR) === false);
	}
}
