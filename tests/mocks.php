<?php

namespace Kirby\Tests {
	use Exception;

	/**
	 * Guard to ensure that the mocks are only used
	 * within the test environment
	 */
	function ensureTesting(string $function): void
	{
		if (defined('KIRBY_TESTING') !== true || KIRBY_TESTING !== true) {
			throw new Exception(
				'Mock ' . $function . '() function was loaded outside of the test environment. This should never happen.'
			);
		}
	}

	/**
	 * Mock for the PHP error_log() function to ensure reliable testing
	 */
	function error_log(string $message): bool
	{
		ensureTesting('error_log');
		ErrorLog::$log .= $message;

		return true;
	}

	class ErrorLog
	{
		public static string $log = '';
	}

	/**
	 * Mock for the PHP ini_get() function to ensure reliable testing
	 */
	function ini_get(string $option): string|false
	{
		ensureTesting('ini_get');
		return IniStore::$data[$option] ?? \ini_get($option) ?? false;
	}

	class IniStore
	{
		public static array $data = [];
	}

	/**
	 * Mock for the PHP time() function to ensure reliable testing
	 *
	 * @return int A fake timestamp
	 */
	function time(): int
	{
		ensureTesting('time');
		return MockTime::$time;
	}

	class MockTime
	{
		public static int $time = 1337000000;
	}
}

namespace Kirby\Api {
	function ini_get(string $option): string|false
	{
		return \Kirby\Tests\ini_get($option);
	}
}

namespace Kirby\Auth {
	function time(): int
	{
		return \Kirby\Tests\time();
	}

	/**
	 * Mock for the PHP usleep() function to skip over
	 * waiting times while testing
	 */
	function usleep(...$args): void
	{
		\Kirby\Tests\ensureTesting('usleep');
		// do nothing
	}
}

namespace Kirby\Cache {
	function time(): int
	{
		\Kirby\Tests\ensureTesting('time');
		return 1337;
	}
}

namespace Kirby\Cms {
	use Closure;
	use Darkroom\Driver;
	use Darkroom\Drivers\Gd;
	use Darkroom\Format;
	use Darkroom\Plan;
	use Darkroom\Source;

	function error_log(string $message): bool
	{
		return \Kirby\Tests\error_log($message);
	}

	/**
	 * Mock for the PHP password_hash() function to reduce the cost
	 * while testing
	 */
	function password_hash(
		string $password,
		string|int|null $algo,
		array $options = []
	): string|false {
		\Kirby\Tests\ensureTesting('password_hash');
		$options['cost'] ??= 4;
		return \password_hash($password, $algo, $options);
	}

	function time(): int
	{
		return \Kirby\Tests\time();
	}

	/**
	 * Runs a callback before GD makes the thumb,
	 * e.g. to let it fail or to look at the files
	 */
	class CallbackDriver extends Driver
	{
		protected Driver $driver;

		public function __construct(
			protected Closure $callback
		) {
			parent::__construct();
			$this->driver = new Gd();
		}

		protected function animates(Format $format): bool
		{
			return $this->driver->canAnimate($format);
		}

		protected function decodes(Format $format): bool
		{
			return $this->driver->canRead($format);
		}

		protected function encodes(Format $format): bool
		{
			return $this->driver->canWrite($format);
		}

		public function icc(Plan $plan): string|null
		{
			return $this->driver->icc($plan);
		}

		public function isAvailable(): bool
		{
			return $this->driver->isAvailable();
		}

		public function orients(Source $source): bool
		{
			return $this->driver->orients($source);
		}

		public function process(Plan $plan, string $file): void
		{
			($this->callback)($plan, $file);
			$this->driver->process($plan, $file);
		}

		protected function reads(Source $source): bool
		{
			return $this->driver->canRead($source);
		}
	}
}

namespace Kirby\Content {
	function time(): int
	{
		\Kirby\Tests\ensureTesting('time');
		return 1337;
	}
}

namespace Kirby\Data {
	/**
	 * Mock for the PHP json_decode() function to cache the result,
	 * so that each test's app doesn't decode the translations again
	 */
	function json_decode(string $json, bool|null $associative = null): mixed
	{
		\Kirby\Tests\ensureTesting('json_decode');

		// objects would be shared between the callers
		if ($associative !== true) {
			return \json_decode($json, $associative);
		}

		static $cache = [];
		return $cache[$json] ??= \json_decode($json, true);
	}
}

namespace Kirby\Filesystem {
	class Functions
	{
		public static array $mocks = [];
	}

	function mock($method, $args)
	{
		\Kirby\Tests\ensureTesting($method);

		if (isset(Functions::$mocks[$method]) === true) {
			return (Functions::$mocks[$method])(...$args);
		}

		return call_user_func_array('\\' . $method, $args);
	}

	function file_get_contents($file, ...$args)
	{
		return mock('file_get_contents', [$file, ...$args]);
	}

	function file_put_contents($file, $content, ...$args)
	{
		return mock('file_put_contents', [$file, $content, ...$args]);
	}

	function fileowner($file)
	{
		return mock('fileowner', [$file]);
	}

	function rename($old, $new)
	{
		return mock('rename', [$old, $new]);
	}

	function tempnam($directory, $prefix)
	{
		return mock('tempnam', [$directory, $prefix]);
	}

	function copy($old, $new)
	{
		return mock('copy', [$old, $new]);
	}

	function unlink($file)
	{
		return mock('unlink', [$file]);
	}

	function scandir($dir)
	{
		return mock('scandir', [$dir]);
	}
}

namespace Kirby\Http {
	class HeadersSent
	{
		public static bool $value = false;
	}

	/**
	 * Mock for the PHP headers_sent() function (otherwise not available on CLI)
	 */
	function headers_sent(string|null &$file = null, int|null &$line = null): bool
	{
		\Kirby\Tests\ensureTesting('headers_sent');

		if (HeadersSent::$value === true) {
			$file = 'file.php';
			$line = 123;
			return true;
		}

		return false;
	}

	function ini_get(string $option): string|false
	{
		return \Kirby\Tests\ini_get($option);
	}
}

namespace Kirby\Session {
	function time(): int
	{
		return \Kirby\Tests\time();
	}
}

namespace Kirby\Text {
	function error_log(string $message): bool
	{
		return \Kirby\Tests\error_log($message);
	}
}

namespace Kirby\Toolkit {
	function time(): int
	{
		return \Kirby\Tests\time();
	}
}
