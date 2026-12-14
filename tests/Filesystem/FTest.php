<?php

namespace Kirby\Filesystem;

use Exception;
use Kirby\Exception\LogicException;
use Kirby\Http\HeadersSent;
use Kirby\TestCase;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

#[CoversClass(F::class)]
class FTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/f';

	protected bool $hasErrorHandler = false;
	protected string $sample;
	protected string $test;

	protected function setUp(): void
	{
		$this->sample = static::FIXTURES . '/test.txt';
		$this->test   = static::tmp() . '/moved.txt';

		Dir::remove(static::tmp());
		Dir::make(static::tmp());
	}

	protected function tearDown(): void
	{
		if ($this->hasErrorHandler === true) {
			restore_error_handler();
			$this->hasErrorHandler = false;
		}

		HeadersSent::$value = false;
		F::$loadCache = [];
	}

	public function testAppend(): void
	{
		F::copy($this->sample, $this->test);
		$this->assertTrue(F::append($this->test, ' is awesome'));
	}

	public function testAppendWritesInPlace(): void
	{
		F::write($this->test, 'test');
		$inode = fileinode($this->test);

		F::append($this->test, ' is awesome');

		$this->assertSame($inode, fileinode($this->test));
		$this->assertSame('test is awesome', F::read($this->test));
	}

	public function testBase64(): void
	{
		F::write($this->test, 'test');
		$expected = base64_encode('test');

		$this->assertSame($expected, F::base64($this->test));
	}

	public function testCopy(): void
	{
		$origin = static::tmp() . '/a.txt';
		F::write($origin, 'test');

		$this->assertFileDoesNotExist($this->test);
		$this->assertTrue(F::copy($origin, $this->test));
		$this->assertFileExists($this->test);
	}

	public function testDirname(): void
	{
		$this->assertSame(dirname($this->test), F::dirname($this->test));
	}

	public function testExists(): void
	{
		$this->assertFalse(F::exists($this->test));
		touch($this->test);
		$this->assertTrue(F::exists($this->test));
	}

	public function testExistsIn(): void
	{
		$this->assertFalse(F::exists($this->test, static::tmp()));
		touch($this->test);
		$this->assertTrue(F::exists($this->test, static::tmp()));
		$this->assertTrue(F::exists(static::tmp() . '/../' . basename(static::tmp()) . '/moved.txt', static::tmp()));
		$this->assertTrue(F::exists($this->test, dirname(static::tmp())));
		$this->assertFalse(F::exists($this->test, static::FIXTURES));
	}

	public function testExtension(): void
	{
		$this->assertSame('php', F::extension(__FILE__));
		$this->assertSame('test.jpg', F::extension($this->sample, 'jpg'));
	}

	public function testExtensions(): void
	{
		$this->assertSame(array_keys(Mime::types()), F::extensions());
		$this->assertSame(F::$types['image'], F::extensions('image'));
		$this->assertSame([], F::extensions('unknown-type'));
	}

	public function testExtensionToType(): void
	{
		$this->assertSame('image', F::extensionToType('jpg'));
		$this->assertFalse(F::extensionToType('something'));
	}

	public function testExtensionWithoutFile(): void
	{
		$this->assertSame('', F::extension());
		$this->assertSame('.jpg', F::extension(null, 'jpg'));
	}

	public function testFilename(): void
	{
		$this->assertSame('test.txt', F::filename($this->sample));
	}

	public function testIs(): void
	{
		F::write($this->test, 'test');

		$this->assertTrue(F::is($this->test, 'txt'));
		$this->assertTrue(F::is($this->test, 'text/plain'));
		$this->assertFalse(F::is($this->test, 'something/weird'));
		$this->assertFalse(F::is($this->test, 'no-clue'));
	}

	public function testIsReadable(): void
	{
		F::write($this->test, 'test');
		$this->assertSame(is_readable($this->test), F::isReadable($this->test));
	}

	public function testIsWritable(): void
	{
		F::write($this->test, 'test');
		$this->assertSame(is_writable($this->test), F::isWritable($this->test));
	}

	public function testLink(): void
	{
		$src  = static::tmp() . '/a.txt';
		$link = static::tmp() . '/b.txt';

		F::write($src, 'test');

		$this->assertTrue(F::link($src, $link));
		$this->assertFileExists($link);
	}

	public function testLinkExistingLink(): void
	{
		$src  = static::tmp() . '/a.txt';
		$link = static::tmp() . '/b.txt';

		F::write($src, 'test');
		F::link($src, $link);

		$this->assertTrue(F::link($src, $link));
	}

	public function testLinkSymlink(): void
	{
		$src  = static::tmp() . '/a.txt';
		$link = static::tmp() . '/b.txt';

		F::write($src, 'test');

		$this->assertTrue(F::link($src, $link, 'symlink'));
		$this->assertTrue(is_link($link));
	}

	public function testLinkWithMissingSource(): void
	{
		$src  = static::tmp() . '/a.txt';
		$link = static::tmp() . '/b.txt';

		$this->expectExceptionMessage('Expection');
		$this->expectExceptionMessage('The file "' . $src . '" does not exist and cannot be linked');

		F::link($src, $link);
	}

	public function testLoad(): void
	{
		// basic behavior
		F::write($file = static::tmp() . '/test.php', '<?php return "foo";');
		$this->assertSame('foo', F::load($file));

		// non-existing file
		$this->assertSame('foo', F::load('does-not-exist.php', 'foo'));

		// type mismatch
		F::write($file = static::tmp() . '/test.php', '<?php return "foo";');
		$expected = ['a' => 'b'];
		$this->assertSame($expected, F::load($file, $expected));

		// type mismatch with overwritten $fallback
		F::write($file = static::tmp() . '/test.php', '<?php $fallback = "test"; return "foo";');
		$expected = ['a' => 'b'];
		$this->assertSame($expected, F::load($file, $expected));

		// with data
		F::write($file = static::tmp() . '/test.php', '<?php return $variable;');
		$this->assertSame('foobar', F::load($file, null, ['variable' => 'foobar']));

		// with overwritten $data
		$this->assertSame('foobar', F::load($file, null, ['variable' => 'foobar', 'data' => []]));

		// with overwritten $file
		$this->assertSame('foobar', F::load($file, null, ['variable' => 'foobar', 'file' => null]));

		// protection against accidental output (without output)
		F::write($file = static::tmp() . '/test.php', '<?php return "foo";');
		$this->assertSame('foo', F::load($file, allowOutput: false));

		// no protection against accidental output (with output)
		F::write($file = static::tmp() . '/test.php', '<?php Kirby\Http\HeadersSent::$value = true; return "foo";');
		$this->assertSame('foo', F::load($file));
	}

	public function testLoadAccidentalOutput(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Disallowed output from file file.php:123, possible accidental whitespace?');

		F::write($file = static::tmp() . '/test.php', '<?php Kirby\Http\HeadersSent::$value = true; return "foo";');

		F::load($file, allowOutput: false);
	}

	public function testLoadAccidentalWhitespace(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Disallowed output, possible accidental whitespace?');
		$this->expectOutputString(' ');

		F::write($file = static::tmp() . '/test.php', ' <?php return "foo";');

		F::load($file, allowOutput: false);
	}

	public function testLoadCache(): void
	{
		// create a file that uses require_once internally
		// (simulating a config file that splits config into multiple files)
		F::write(
			static::tmp() . '/included.php',
			'<?php return ["foo" => "bar"];'
		);
		F::write(
			$file = static::tmp() . '/config.php',
			'<?php return require_once __DIR__ . "/included.php";'
		);

		// first load returns the array
		$result = F::load($file, [], cache: true);
		$this->assertSame(['foo' => 'bar'], $result);

		// second load with cache returns cached result
		// (not `true` from require_once)
		$result = F::load($file, [], cache: true);
		$this->assertSame(['foo' => 'bar'], $result);

		// without cache, require_once returns true on second load
		F::$loadCache = [];
		F::load($file);
		$result = F::load($file);
		$this->assertSame(true, $result);
	}

	public function testLoadClasses(): void
	{
		F::loadClasses([
			'ftest\\a' => static::FIXTURES . '/load/a/a.php',
			'ftest\\output' => static::FIXTURES . '/load/output.php'
		]);

		F::loadClasses([
			'FTest\\B' => 'B.php',
		], static::FIXTURES . '/load/B');

		$this->assertTrue(class_exists('FTest\\A'));
		$this->assertTrue(class_exists('FTest\\B'));
		$this->assertFalse(class_exists('FTest\\C'));

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Disallowed output from file file.php:123, possible accidental whitespace?');
		class_exists('FTest\\Output');
	}

	public function testLoadOnce(): void
	{
		// basic behavior
		F::write($file = static::tmp() . '/test1.php', '<?php return "foo";');
		$this->assertTrue(F::loadOnce($file));

		// non-existing file
		$this->assertFalse(F::loadOnce('does-not-exist.php'));

		// protection against accidental output (without output)
		F::write($file = static::tmp() . '/test2.php', '<?php return "foo";');
		$this->assertTrue(F::loadOnce($file, allowOutput: false));

		// no protection against accidental output (with output)
		F::write($file = static::tmp() . '/test3.php', '<?php Kirby\Http\HeadersSent::$value = true; return "foo";');
		$this->assertTrue(F::loadOnce($file));
	}

	public function testLoadOnceAccidentalOutput(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Disallowed output from file file.php:123, possible accidental whitespace?');

		F::write($file = static::tmp() . '/test4.php', '<?php Kirby\Http\HeadersSent::$value = true; return "foo";');

		F::loadOnce($file, allowOutput: false);
	}

	public function testMime(): void
	{
		F::write($this->test, 'test');
		$this->assertSame('text/plain', F::mime($this->test));
	}

	public function testMimeToExtension(): void
	{
		$this->assertSame('jpg', F::mimeToExtension('image/jpeg'));
		$this->assertFalse(F::mimeToExtension('image/something'));
	}

	public function testMimeToType(): void
	{
		$this->assertSame('image', F::mimeToType('image/jpeg'));
		$this->assertSame('audio', F::mimeToType('audio/ogg'));
		$this->assertSame('audio', F::mimeToType('audio/webm'));
		$this->assertFalse(F::mimeToType('image/something'));
	}

	public function testModified(): void
	{
		F::write($this->test, 'test');
		$this->assertSame(filemtime($this->test), F::modified($this->test));
	}

	public function testMove(): void
	{
		F::write($origin = static::tmp() . '/a.txt', 'test');

		// simply move file
		$this->assertFileDoesNotExist($this->test);
		$this->assertFileExists($origin);

		$this->assertTrue(F::move($origin, $this->test));

		$this->assertFileExists($this->test);
		$this->assertFileDoesNotExist($origin);
		$this->assertSame('test', file_get_contents($this->test));

		// replace file via moving
		F::copy($this->test, $origin);

		$this->assertFileExists($origin);
		$this->assertFileExists($this->test);

		$this->assertFalse(F::move($this->test, $origin));
		$this->assertTrue(F::move($this->test, $origin, true));

		$this->assertFileDoesNotExist($this->test);
		$this->assertFileExists($origin);
		$this->assertSame('test', file_get_contents($origin));
	}

	public function testMoveAcrossDevices(): void
	{
		// try to find a suitable path on a different device (filesystem)
		if (is_dir('/dev/shm') === true) {
			// use tmpfs mount point on GitHub Actions
			$tmpDir = '/dev/shm';
		} else {
			// no luck, try the system temp dir,
			// which often also uses tmpfs
			$tmpDir = sys_get_temp_dir();
		}

		if (stat(static::tmp())['dev'] === stat($tmpDir)['dev']) {
			$this->markTestSkipped('Temporary directory "' . $tmpDir . '" is on the same filesystem');
			return;
		}

		F::write($origin = static::tmp() . '/a.txt', 'test');
		$this->test = $tmpDir . '/kirby-test-' . uniqid();

		// simply move file
		$this->assertFileDoesNotExist($this->test);
		$this->assertFileExists($origin);

		$this->assertTrue(F::move($origin, $this->test));

		$this->assertFileExists($this->test);
		$this->assertFileDoesNotExist($origin);
		$this->assertSame('test', file_get_contents($this->test));

		// replace file via moving
		F::copy($this->test, $origin);

		$this->assertFileExists($origin);
		$this->assertFileExists($this->test);

		$this->assertFalse(F::move($this->test, $origin));
		$this->assertTrue(F::move($this->test, $origin, true));

		$this->assertFileDoesNotExist($this->test);
		$this->assertFileExists($origin);
		$this->assertSame('test', file_get_contents($origin));
	}

	public function testName(): void
	{
		$this->assertSame('test', F::name($this->sample));
	}

	public function testNiceSize(): void
	{
		$locale = I18n::$locale;

		F::write($a = static::tmp() . '/a.txt', 'test');
		F::write($b = static::tmp() . '/b.txt', 'test');

		// for file path
		$this->assertSame('4 B', F::niceSize($a));

		// for array of file paths
		$this->assertSame('8 B', F::niceSize([$a, $b]));

		// for int
		$this->assertSame('4 B', F::niceSize(4));
		$this->assertSame('4 KB', F::niceSize(4096));
		$this->assertSame('4 KB', F::niceSize(4100));
		$this->assertSame('4.1 KB', F::niceSize(4200));
		$this->assertSame('4 MB', F::niceSize(4194304));
		$this->assertSame('4.29 MB', F::niceSize(4500000));
		$this->assertSame('4 GB', F::niceSize(4294967296));

		// default locale
		I18n::$locale = 'de';
		$this->assertSame('4,29 MB', F::niceSize(4500000));

		// custom locale
		$this->assertSame('4.29 MB', F::niceSize(4500000, 'en_US'));
		$this->assertSame('4,29 MB', F::niceSize(4500000, 'fr_FR'));

		// disable locale formatting
		$this->assertSame('4.29 MB', F::niceSize(4500000, false));

		// reset locale
		I18n::$locale = $locale;
	}

	public function testRange(): void
	{
		file_put_contents($this->test, 'my content is awesome');

		// read from offset 3 to end
		$this->assertSame('content is awesome', F::range($this->test, offset: 3));

		// read from offset 11
		$this->assertSame('is awesome', F::range($this->test, offset: 11));

		// read first 10 bytes
		$this->assertSame('my content', F::range($this->test, length: 10));

		// read first 2 bytes
		$this->assertSame('my', F::range($this->test, length: 2));

		// read 7 bytes starting from offset 3
		$this->assertSame('content', F::range($this->test, offset: 3, length: 7));

		// read 2 bytes starting from offset 11
		$this->assertSame('is', F::range($this->test, offset: 11, length: 2));

		// read 6 bytes starting from offset 14 (edge case - reads to end)
		$this->assertSame('awesome', F::range($this->test, offset: 14, length: 7));

		// remote path
		$this->assertFalse(F::range('https://example.com/file.txt'));

		// empty path
		$this->assertFalse(F::range(''));
	}

	public function testRangeWithoutContent(): void
	{
		file_put_contents($this->test, '');
		$this->assertSame('', F::range($this->test));

		file_put_contents($this->test, 'my content');
		$this->assertSame('', F::range($this->test, offset: 10));
		$this->assertSame('', F::range($this->test, offset: 20));
		$this->assertSame('', F::range($this->test, length: 0));
		$this->assertSame('', F::range($this->test, length: -1));
	}

	public function testRead(): void
	{
		file_put_contents($this->test, $content = 'my content is awesome');

		$this->assertSame($content, F::read($this->test));
	}

	public function testReadDoesNotRetryOtherErrors(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test an unreadable file as root');
		}

		F::write($this->test, 'content');

		// e.g. a permission problem does not go away by waiting
		chmod($this->test, 0o000);

		$calls = 0;
		Functions::$mocks['file_get_contents'] = function ($file) use (&$calls) {
			$calls++;
			return \file_get_contents($file);
		};

		$warnings = [];
		set_error_handler(function (int $errno, string $errstr) use (&$warnings): bool {
			$warnings[] = $errstr;
			return true;
		});

		try {
			$this->assertFalse(F::read($this->test));
			$this->assertSame(1, $calls);
			$this->assertCount(1, $warnings);
			$this->assertStringContainsString('Permission denied', $warnings[0]);
		} finally {
			restore_error_handler();
			chmod($this->test, 0o644);
			Functions::$mocks = [];
		}
	}

	public function testReadInvalidFile(): void
	{
		$this->assertFalse(F::read('invalid file'));
	}

	public function testReadRemoteFile(): void
	{
		$this->assertFalse(F::read('https://example.com/some-file.jpg'));
	}

	public function testReadRetriesWhenFileCannotBeOpened(): void
	{
		F::write($this->test, 'content');

		// e.g. a file that was just replaced via `rename()` on a Docker
		// Desktop bind mount: the first attempts fail, the file stays listed
		$calls = 0;
		Functions::$mocks['file_get_contents'] = function ($file) use (&$calls) {
			if (++$calls < 3) {
				trigger_error('file_get_contents(' . $file . '): Failed to open stream: No such file or directory', E_USER_WARNING);
				return false;
			}

			return \file_get_contents($file);
		};

		try {
			$this->assertSame('content', F::read($this->test));
			$this->assertSame(3, $calls);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testReadReturnsFalseWhenRetriesAreExhausted(): void
	{
		F::write($this->test, 'content');

		$calls = 0;
		Functions::$mocks['file_get_contents'] = function ($file) use (&$calls) {
			$calls++;
			trigger_error('file_get_contents(' . $file . '): Failed to open stream: No such file or directory', E_USER_WARNING);
			return false;
		};

		try {
			$this->assertFalse(F::read($this->test));
			$this->assertSame(15, $calls);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testReadStopsRetryingWhenFileIsGone(): void
	{
		F::write($this->test, 'content');

		// a parallel request removed the file after it was found
		$calls = 0;
		Functions::$mocks['file_get_contents'] = function ($file) use (&$calls) {
			$calls++;
			\unlink($file);
			trigger_error('file_get_contents(' . $file . '): Failed to open stream: No such file or directory', E_USER_WARNING);
			return false;
		};

		try {
			$this->assertFalse(F::read($this->test));
			$this->assertSame(1, $calls);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testRealpath(): void
	{
		$path = F::realpath(__DIR__ . '/../Filesystem/FTest.php');
		$this->assertSame(__FILE__, $path);
	}

	public function testRealpathToInvalidParent(): void
	{
		$parent = __DIR__ . '/../Cms';
		$file   = __DIR__ . '/../Filesystem/FTest.php';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The file is not within the parent directory');

		F::realpath($file, $parent);
	}

	public function testRealpathToMissingFile(): void
	{
		$path = __DIR__ . '/../does-not-exist.php';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The file does not exist at the given path: "' . $path . '"');

		F::realpath($path);
	}

	public function testRealpathToNonExistingParent(): void
	{
		$parent = __DIR__ . '/../does-not-exist';
		$file   = __DIR__ . '/../Filesystem/FTest.php';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The parent directory does not exist: "' . $parent . '"');

		F::realpath($file, $parent);
	}

	public function testRealpathToParent(): void
	{
		$parent = __DIR__ . '/..';
		$file   = $parent . '/Filesystem/FTest.php';
		$path   = F::realpath($file, $parent);

		$this->assertSame(__FILE__, $path);
	}

	public function testRealpathToSiblingWithSharedPrefix(): void
	{
		// a sibling directory whose name starts with
		// the parent's name (`site2` vs `site`) must not
		// pass the containment check
		Dir::make(static::tmp() . '/site');
		F::write($file = static::tmp() . '/site2/secret.txt', 'secret');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The file is not within the parent directory');

		F::realpath($file, static::tmp() . '/site');
	}

	public function testRelativePath(): void
	{
		$path = F::relativepath(__FILE__, __DIR__);
		$this->assertSame('/' . basename(__FILE__), $path);

		$path = F::relativepath(__FILE__, __DIR__ . '/');
		$this->assertSame('/' . basename(__FILE__), $path);
	}

	public function testRelativePathOnWindows(): void
	{
		$file = 'C:\xampp\htdocs\index.php';
		$in   = 'C:/xampp/htdocs';

		$path = F::relativepath($file, $in);
		$this->assertSame('/index.php', $path);
	}

	public function testRelativePathWithEmptyBase(): void
	{
		$path = F::relativepath(__FILE__, '');
		$this->assertSame(basename(__FILE__), $path);

		$path = F::relativepath(__FILE__, null);
		$this->assertSame(basename(__FILE__), $path);
	}

	public function testRelativePathWithUnrelatedBase(): void
	{
		$path = F::relativepath(__DIR__ . '/fruits/apples/fuji.txt', __DIR__ . '/fruits/pineapples');
		$this->assertSame('../apples/fuji.txt', $path);

		$path = F::relativepath(__DIR__ . '/fruits/apples/gala.txt', __DIR__ . '/vegetables');
		$this->assertSame('../fruits/apples/gala.txt', $path);

		$path = F::relativepath(__DIR__ . '/fruits/apples/granny-smith.txt', __DIR__ . '/vegetables/');
		$this->assertSame('../fruits/apples/granny-smith.txt', $path);

		$path = F::relativepath(__DIR__ . '/fruits/apples/', __DIR__ . '/vegetables/');
		$this->assertSame('../fruits/apples', $path);

		$path = F::relativepath(__DIR__ . '/fruits/oranges/', __DIR__ . '/vegetables');
		$this->assertSame('../fruits/oranges', $path);

		$path = F::relativepath(__DIR__ . '/fruits/apples/honeycrisp.txt', __DIR__ . '/vegetables/squash');
		$this->assertSame('../../fruits/apples/honeycrisp.txt', $path);

		$path = F::relativepath(__DIR__ . '/test.txt', __DIR__ . '/foo/bar/baz');
		$this->assertSame('../../../test.txt', $path);

		$path = F::relativepath('foo/path-extra/file.txt', 'foo/path');
		$this->assertSame('../path-extra/file.txt', $path);

		// the base only counts at the start of the path
		$path = F::relativepath('/backup/site/file.txt', '/site');
		$this->assertSame('../backup/site/file.txt', $path);
	}

	public function testRemove(): void
	{
		F::write($a = static::tmp() . '/a.jpg', '');

		$this->assertFileExists($a);

		$this->assertTrue(F::remove($a));

		$this->assertFileDoesNotExist($a);
	}

	public function testRemoveAlreadyRemoved(): void
	{
		$this->assertFileDoesNotExist($a = static::tmp() . '/a.jpg');

		$this->assertTrue(F::remove($a));

		$this->assertFileDoesNotExist($a);
	}

	public function testRemoveDirectory(): void
	{
		Dir::make($a = static::tmp() . '/a');

		$this->assertDirectoryExists($a);

		$this->assertFalse(@F::remove($a));

		$this->assertDirectoryExists($a);
	}

	public function testRemoveGlob(): void
	{
		F::write($a = static::tmp() . '/a.jpg', '');
		F::write($b = static::tmp() . '/a.1234.jpg', '');
		F::write($c = static::tmp() . '/a.3456.jpg', '');

		$this->assertFileExists($a);
		$this->assertFileExists($b);
		$this->assertFileExists($c);

		F::remove(static::tmp() . '/a*.jpg');

		$this->assertFileDoesNotExist($a);
		$this->assertFileDoesNotExist($b);
		$this->assertFileDoesNotExist($c);
	}

	public function testRemoveLink(): void
	{
		F::write($a = static::tmp() . '/a.jpg', '');
		symlink($a, $b = static::tmp() . '/b.jpg');

		$this->assertFileExists($a);
		$this->assertTrue(is_link($b));

		$this->assertTrue(F::remove($b));

		$this->assertFileExists($a);
		$this->assertFalse(is_link($b));
	}

	public function testRemoveLinkDangling(): void
	{
		symlink(static::tmp() . '/missing.jpg', $a = static::tmp() . '/a.jpg');

		$this->assertTrue(F::remove($a));

		$this->assertFalse(is_link($a));
	}

	public function testRemoveLiteralAsterisk(): void
	{
		F::write($a = static::tmp() . '/a*.jpg', '');
		F::write($b = static::tmp() . '/a (1).jpg', '');
		F::write($c = static::tmp() . '/a.jpg', '');

		$this->assertTrue(F::remove($a));

		$this->assertFileDoesNotExist($a);
		$this->assertFileExists($b);
		$this->assertFileExists($c);
	}

	public function testRemoveLiteralAsteriskLink(): void
	{
		symlink(static::tmp() . '/missing.jpg', $a = static::tmp() . '/a*.jpg');
		F::write($b = static::tmp() . '/a (1).jpg', '');

		$this->assertTrue(F::remove($a));

		$this->assertFalse(is_link($a));
		$this->assertFileExists($b);
	}

	public function testRename(): void
	{
		F::write($origin = static::tmp() . '/a.txt', 'test');

		// simply rename file
		$this->assertFileDoesNotExist($this->test);
		$this->assertFileExists($origin);

		$this->assertSame($this->test, F::rename($origin, 'moved'));

		$this->assertFileExists($this->test);
		$this->assertFileDoesNotExist($origin);

		// rename file with same name

		$this->assertFileExists($this->test);
		$this->assertFileDoesNotExist($origin);

		$this->assertSame($this->test, F::rename($this->test, 'moved'));
		$this->assertSame($this->test, F::rename($this->test, 'moved', true));

		$this->assertFileExists($this->test);
		$this->assertFileDoesNotExist($origin);

		// replace file via renaming
		F::copy($this->test, $origin);

		$this->assertFileExists($this->test);
		$this->assertFileExists($origin);

		$this->assertFalse(F::rename($this->test, 'a'));
		$this->assertSame($origin, F::rename($this->test, 'a', true));

		$this->assertFileDoesNotExist($this->test);
		$this->assertFileExists($origin);
	}

	public function testSafeBasename(): void
	{
		// make sure no language rules are still set
		Str::$language = [];

		// with extension
		$this->assertSame('uber-genious', F::safeBasename('über genious.txt'));

		// without extension
		$this->assertSame('uber-genious', F::safeBasename('über genious'));
		$this->assertSame('uber', F::safeBasename('über.genious'));
		$this->assertSame('uber.genious', F::safeBasename('über.genious', false));

		// with leading dash
		$this->assertSame('super', F::safeBasename('-super.jpg'));
	}

	public function testSafeExtension(): void
	{
		// make sure no language rules are still set
		Str::$language = [];

		$this->assertSame('txt', F::safeExtension('über genious.txt'));
		$this->assertSame('taxt', F::safeExtension('über genious.täxt'));
		$this->assertSame('taxt', F::safeExtension('täxt', false));
		$this->assertSame('', F::safeExtension('über genious'));
		$this->assertSame('jpg', F::safeExtension('-super.jpg'));
	}

	public function testSafeName(): void
	{
		// make sure no language rules are still set
		Str::$language = [];

		// with extension
		$this->assertSame('uber-genious.txt', F::safeName('über genious.txt'));

		// with unsafe extension
		$this->assertSame('uber-genious.taxt', F::safeName('über genious.täxt'));

		// without extension
		$this->assertSame('uber-genious', F::safeName('über genious'));

		// with leading and trailing dash
		$this->assertSame('super.jpg', F::safeName('-super.jpg-'));

		// with leading and trailing underscore
		$this->assertSame('super.jpg', F::safeName('_super.jpg_'));

		// with leading and trailing dot
		$this->assertSame('super.jpg', F::safeName('.super.jpg.'));

		// leave allowed characters untouched
		$this->assertSame('file.a@b_c-d.jpg', F::safeName('file.a@b_c-d.jpg'));
	}

	public function testSimilar(): void
	{
		F::write($a = static::tmp() . '/a.jpg', '');
		F::write($b = static::tmp() . '/a.1234.jpg', '');
		F::write($c = static::tmp() . '/a.3456.jpg', '');

		$expected = [
			$b,
			$c,
			$a
		];

		$this->assertSame($expected, F::similar($a));
	}

	public function testSize(): void
	{
		F::write($a = static::tmp() . '/a.txt', 'test');
		F::write($b = static::tmp() . '/b.txt', 'test');

		$this->assertSame(4, F::size($a));
		$this->assertSame(4, F::size($b));
		$this->assertSame(8, F::size([$a, $b]));
	}

	public function testType(): void
	{
		$this->assertSame('image', F::type('jpg'));
		$this->assertSame('document', F::type('pdf'));
		$this->assertSame('archive', F::type('zip'));
		$this->assertSame('code', F::type('css'));
		$this->assertSame('code', F::type('content.php'));
		$this->assertSame('code', F::type('py'));
		$this->assertSame('code', F::type('java'));
		$this->assertSame('document', F::type('mdown'));
		$this->assertSame('image', F::type('JPG'));
		$this->assertSame('audio', F::type('oga'));
		$this->assertSame('audio', F::type('weba'));
		$this->assertNull(F::type('foo'));
		$this->assertNull(F::type('tmp'));
	}

	public function testTypeToExtensions(): void
	{
		$this->assertSame(F::$types['audio'], F::typeToExtensions('audio'));
		$this->assertSame(F::$types['document'], F::typeToExtensions('document'));
		$this->assertNull(F::typeToExtensions('invalid'));
	}

	public function testTypeWithoutExtension(): void
	{
		F::write($file = static::tmp() . '/test', '<?php echo "foo"; ?>');

		$this->assertSame('text/x-php', F::mime($file));
		$this->assertSame('code', F::type($file));
	}

	public function testTypeWithShortFilename(): void
	{
		$this->assertSame('code', F::type('a.js'));
		$this->assertSame('document', F::type('a.md'));
	}

	public function testTypeWithTmpExtension(): void
	{
		F::write($file = static::tmp() . '/test.tmp', '<?php echo "foo"; ?>');

		$this->assertSame('text/x-php', F::mime($file));
		$this->assertSame('code', F::type($file));

		F::write($file = static::tmp() . '/test.TMP', '<?php echo "foo"; ?>');

		$this->assertSame('code', F::type($file));
	}

	public function testUnlink(): void
	{
		touch(static::tmp() . '/file');
		symlink(static::tmp() . '/file', static::tmp() . '/link-exists');
		symlink(static::tmp() . '/invalid', static::tmp() . '/link-invalid');

		$this->assertTrue(F::unlink(static::tmp() . '/file'));
		$this->assertTrue(F::unlink(static::tmp() . '/link-exists'));
		$this->assertTrue(F::unlink(static::tmp() . '/link-invalid'));

		$this->assertFileDoesNotExist(static::tmp() . '/file');
		$this->assertFalse(is_link(static::tmp() . '/link-exists'));
		$this->assertFalse(is_link(static::tmp() . '/link-invalid'));
	}

	public function testUnlinkAlredyDeleted(): void
	{
		$this->assertTrue(F::unlink(static::tmp() . '/does-not-exist'));
	}

	public function testUnlinkFolder(): void
	{
		$this->hasErrorHandler = true;

		$called = false;
		set_error_handler(function (int $errno, string $errstr) use (&$called) {
			$called = true;

			$this->assertSame(E_WARNING, $errno);

			// PHP 8.6+ omits the arguments unless `error_include_args` is on
			$path = preg_quote(static::tmp() . '/folder', '/');
			$this->assertMatchesRegularExpression(
				'/^unlink\((' . $path . ')?\): (Is a directory|Operation not permitted)$/',
				$errstr
			);
		});

		mkdir(static::tmp() . '/folder');

		$this->assertFalse(F::unlink(static::tmp() . '/folder'));

		$this->assertTrue($called);
	}

	public function testUnzip(): void
	{
		F::write($file = static::tmp() . '/a.txt', 'a');
		(new Zip($zip = static::tmp() . '/a.zip'))->add($file)->save();

		$this->assertTrue(F::unzip($zip, static::tmp() . '/extracted'));
		$this->assertSame('a', F::read(static::tmp() . '/extracted/a.txt'));
	}

	public function testUpdateAbortsWhenModifierReturnsNonString(): void
	{
		F::write($this->test, 'untouched');

		// only a string is written; any other return value
		// (here an int) aborts the write like `null` does
		$result = F::update($this->test, fn () => 123);

		$this->assertFalse($result);
		$this->assertSame('untouched', file_get_contents($this->test));
	}

	public function testUpdateAbortsWhenModifierReturnsNull(): void
	{
		F::write($this->test, 'untouched');

		$result = F::update($this->test, fn () => null);

		$this->assertFalse($result);
		$this->assertSame('untouched', file_get_contents($this->test));
	}

	public function testUpdateCreatesFileAndParentDir(): void
	{
		$target = static::tmp() . '/nested/dir/new.txt';
		$this->assertFileDoesNotExist($target);

		$received = null;
		$result = F::update($target, function (string $contents) use (&$received): string {
			$received = $contents;
			return 'fresh';
		});

		$this->assertTrue($result);
		$this->assertSame('', $received);
		$this->assertSame('fresh', file_get_contents($target));
	}

	public function testUpdateExistingFileTruncatesToNewContents(): void
	{
		F::write($this->test, 'a long original content');

		$result = F::update(
			$this->test,
			fn (string $contents) => strtoupper($contents) . '!'
		);

		$this->assertTrue($result);
		$this->assertSame('A LONG ORIGINAL CONTENT!', file_get_contents($this->test));
	}

	public function testUpdatePropagatesModifierException(): void
	{
		F::write($this->test, 'before');

		try {
			F::update($this->test, function (): string {
				throw new Exception('boom');
			});
			$this->fail('Expected exception was not thrown');

		} catch (Exception $e) {
			$this->assertSame('boom', $e->getMessage());
		}

		// file should remain unchanged
		$this->assertSame('before', file_get_contents($this->test));

		// lock must have been released, a new modify succeeds
		$this->assertTrue(F::update($this->test, fn () => 'after'));
		$this->assertSame('after', file_get_contents($this->test));
	}

	public function testUpdateReturnsFalseWhenFileCannotBeOpened(): void
	{
		// a directory cannot be opened with `fopen()` in `c+` mode,
		// so `modify()` returns false without invoking the modifier
		Dir::make($dir = static::tmp() . '/a-directory');

		$called = false;
		$result = F::update($dir, function () use (&$called) {
			$called = true;
			return 'nope';
		});

		$this->assertFalse($result);
		$this->assertFalse($called);
	}

	public function testUpdateSerializesSequentialReadModifyWrites(): void
	{
		F::write($this->test, '0');

		for ($i = 0; $i < 50; $i++) {
			F::update(
				$this->test,
				fn ($content): string => (string)((int)$content + 1)
			);
		}

		$this->assertSame('50', file_get_contents($this->test));
	}

	public function testUpdateShorterReplacementIsNotPaddedFromOldContents(): void
	{
		F::write($this->test, 'the original is much longer than the replacement');

		F::update($this->test, fn () => 'short');

		// must not contain trailing bytes from the original
		$this->assertSame('short', file_get_contents($this->test));
	}

	public function testURI(): void
	{
		F::write($this->test, 'test');

		$expected = 'dGVzdA==';
		$this->assertSame($expected, F::base64($this->test));

		$expected = 'data:text/plain;base64,dGVzdA==';
		$this->assertSame($expected, F::uri($this->test));
	}

	public function testUriOfNonExistingFile(): void
	{
		$this->assertFalse(F::uri('/does-not-exist'));
	}

	public function testWrite(): void
	{
		$this->assertTrue(F::write($this->test, 'my content'));
	}

	public function testWriteArray(): void
	{
		$input = ['a' => 'a'];

		F::write($this->test, $input);

		$result = unserialize(F::read($this->test));
		$this->assertSame($input, $result);
	}

	public function testWriteCreatesParentDirectory(): void
	{
		$file = static::tmp() . '/a/b/test.txt';

		$this->assertTrue(F::write($file, 'my content'));
		$this->assertSame('my content', F::read($file));
	}

	public function testWriteDoesNotRecreateVanishedDirectory(): void
	{
		$dir  = static::tmp() . '/page';
		$file = $dir . '/test.txt';

		F::write($file, 'old content');

		// a parallel request moves the directory (e.g. a sorting change)
		// after the temporary file was written and before the rename
		Functions::$mocks['rename'] = function ($from, $to) use ($dir) {
			\rename($dir, $dir . '-moved');
			return \rename($from, $to);
		};

		try {
			$this->assertFalse(F::write($file, 'new content'));
			$this->assertDirectoryDoesNotExist($dir);
			$this->assertSame('old content', F::read($dir . '-moved/test.txt'));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteFailsOnShortWrite(): void
	{
		F::write($this->test, 'old content');

		// e.g. a full disk: PHP returns `false` after a short write
		Functions::$mocks['file_put_contents'] = function ($file, $content) {
			\file_put_contents($file, substr($content, 0, 3));
			return false;
		};

		try {
			$this->assertFalse(F::write($this->test, 'new content'));
			$this->assertSame('old content', F::read($this->test));
			$this->assertSame(['moved.txt'], array_values(array_diff(scandir(static::tmp()), ['.', '..'])));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteFailsWhenContentCannotBeWritten(): void
	{
		Functions::$mocks['file_put_contents'] = fn () => false;

		try {
			$this->assertFalse(F::write($this->test, 'my content'));
			$this->assertFileDoesNotExist($this->test);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteFallsBackWhenOwnerDiffers(): void
	{
		F::write($this->test, 'old content');

		$inode = fileinode($this->test);

		// another user owns the file, e.g. after a deployment
		Functions::$mocks['fileowner'] = fn ($file) => str_contains($file, '.kirby-') ? 1 : 2;

		try {
			$this->assertTrue(F::write($this->test, 'new content'));
			$this->assertSame('new content', F::read($this->test));
			$this->assertSame($inode, fileinode($this->test));

			// the temporary file must not stay behind
			$this->assertSame(['moved.txt'], array_values(array_diff(scandir(static::tmp()), ['.', '..'])));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteFallsBackWhenRenameFails(): void
	{
		Functions::$mocks['rename'] = fn () => false;

		try {
			$this->assertTrue(F::write($this->test, 'my content'));
			$this->assertSame('my content', F::read($this->test));

			// the temporary file must not stay behind
			$this->assertSame(['moved.txt'], array_values(array_diff(scandir(static::tmp()), ['.', '..'])));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteFallsBackWhenTemporaryFileFails(): void
	{
		F::write($this->test, 'old content');

		Functions::$mocks['tempnam'] = fn () => false;

		try {
			$this->assertTrue(F::write($this->test, 'new content'));
			$this->assertSame('new content', F::read($this->test));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteFallsBackWhenTemporaryFileIsElsewhere(): void
	{
		F::write($this->test, 'old content');

		$inode = fileinode($this->test);
		$other = static::tmp() . '-elsewhere';

		Dir::make($other);

		// `tempnam()` creates the file in the system temp directory
		// when it cannot create it in the given directory
		Functions::$mocks['tempnam'] = fn ($directory, $prefix) => \tempnam($other, $prefix);

		try {
			$this->assertTrue(F::write($this->test, 'new content'));
			$this->assertSame('new content', F::read($this->test));
			$this->assertSame($inode, fileinode($this->test));

			// the temporary file must not stay behind
			$this->assertSame([], array_values(array_diff(scandir($other), ['.', '..'])));
		} finally {
			Functions::$mocks = [];
			Dir::remove($other);
		}
	}

	public function testWriteKeepsFileMode(): void
	{
		F::write($this->test, 'old content');
		chmod($this->test, 0o640);

		F::write($this->test, 'new content');

		$this->assertSame(0o640, fileperms($this->test) & 0o777);
	}

	public function testWriteLeavesNoTemporaryFile(): void
	{
		F::write($this->test, 'first');
		F::write($this->test, 'second');

		$this->assertSame(['moved.txt'], array_values(array_diff(scandir(static::tmp()), ['.', '..'])));
	}

	public function testWriteNewFileGetsDefaultMode(): void
	{
		$umask = umask(0o027);

		try {
			F::write($this->test, 'content');
			$this->assertSame(0o640, fileperms($this->test) & 0o777);
		} finally {
			umask($umask);
		}
	}

	public function testWriteObject(): void
	{
		$input = new stdClass([
			'a' => 'b'
		]);

		F::write($this->test, $input);

		$result = unserialize(F::read($this->test));
		$this->assertEquals($input, $result); // cannot use strict assertion (serialization)
	}

	public function testWriteReplacesFileInOneStep(): void
	{
		F::write($this->test, 'old content');

		// a reader that opened the file before the write
		// keeps seeing the complete old content
		$handle = fopen($this->test, 'r');

		F::write($this->test, 'new content');

		$this->assertSame('old content', stream_get_contents($handle));
		$this->assertSame('new content', F::read($this->test));

		fclose($handle);
	}

	public function testWriteReplacesSymlinkTarget(): void
	{
		$target = static::tmp() . '/target.txt';
		$link   = static::tmp() . '/link.txt';

		F::write($target, 'old content');
		symlink($target, $link);

		$this->assertTrue(F::write($link, 'new content'));
		$this->assertTrue(is_link($link));
		$this->assertSame('new content', F::read($target));
	}

	public function testWriteTemporaryFileIsPrivate(): void
	{
		F::write($this->test, 'old content');
		chmod($this->test, 0o644);

		// the content must not be readable by others before the final mode is set
		$mode = null;
		Functions::$mocks['file_put_contents'] = function ($file, $content, ...$args) use (&$mode) {
			if (str_contains(basename($file), '.kirby-') === true) {
				$mode = fileperms($file) & 0o777;
			}

			return \file_put_contents($file, $content, ...$args);
		};

		try {
			$this->assertTrue(F::write($this->test, 'new content'));
			$this->assertSame(0o600, $mode);
			$this->assertSame(0o644, fileperms($this->test) & 0o777);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteWhenFileVanishes(): void
	{
		// another process deletes the file right before
		// its owner or its group is read
		$mocks = [
			'owner' => function (string $file): int|false {
				@\unlink($this->test);
				return \fileowner($file);
			},
			'group' => function (string $file): int|false {
				$owner = \fileowner($file);

				if ($file === $this->test) {
					\unlink($file);
				}

				return $owner;
			}
		];

		try {
			foreach ($mocks as $mock) {
				F::write($this->test, 'old content');

				Functions::$mocks['fileowner'] = $mock;

				// must not trigger a warning for the missing file
				$this->assertTrue(F::write($this->test, 'new content'));
				$this->assertSame('new content', F::read($this->test));

				Functions::$mocks = [];
			}
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testWriteWithDanglingSymlink(): void
	{
		$target = static::tmp() . '/missing.txt';
		$link   = static::tmp() . '/link.txt';

		symlink($target, $link);

		// falls back to the in-place write, which creates the target
		$this->assertTrue(F::write($link, 'new content'));
		$this->assertSame('new content', F::read($target));
	}

	public function testWriteWithEmptyPath(): void
	{
		$this->assertFalse(F::write('', 'my content'));
	}

	public function testWriteWithReadOnlyDirectory(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test a read-only directory as root');
		}

		$dir  = static::tmp() . '/readonly';
		$file = $dir . '/test.txt';

		F::write($file, 'old content');
		chmod($dir, 0o555);

		try {
			// no temporary file can be created: falls back to the in-place write
			$this->assertTrue(F::write($file, 'new content'));
			$this->assertSame('new content', F::read($file));
		} finally {
			chmod($dir, 0o755);
		}
	}

	public function testWriteWithReadOnlyFile(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test a read-only file as root');
		}

		F::write($this->test, 'old content');
		chmod($this->test, 0o444);

		try {
			F::write($this->test, 'new content');
			$this->fail('Expected an exception');
		} catch (Exception $e) {
			$this->assertSame('The file "' . $this->test . '" is not writable', $e->getMessage());
		} finally {
			chmod($this->test, 0o644);
		}

		$this->assertSame('old content', F::read($this->test));
	}

	public function testWriteWithStream(): void
	{
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'stream content');
		rewind($stream);

		$this->assertTrue(F::write($this->test, $stream));
		$this->assertSame('stream content', F::read($this->test));

		fclose($stream);
	}

	public function testZip(): void
	{
		F::write($a = static::tmp() . '/a.txt', 'a');
		F::write($b = static::tmp() . '/b.txt', 'b');

		$this->assertTrue(F::zip($a, $to = static::tmp() . '/a.zip'));
		$this->assertTrue(F::zip([$a, 'second.txt' => $b], $to, overwrite: true, compress: false));

		$this->assertTrue(F::unzip($to, $dir = static::tmp() . '/extracted'));
		$this->assertSame('a', F::read($dir . '/a.txt'));
		$this->assertSame('b', F::read($dir . '/second.txt'));
	}
}
