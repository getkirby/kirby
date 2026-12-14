<?php

namespace Kirby\Filesystem;

use Exception;
use Kirby\TestCase;
use Kirby\Toolkit\Str;
use PHPUnit\Framework\Attributes\CoversClass;

class DirFlakyRemoveRecursive extends Dir
{
	public static int $failCount = 0;

	protected static function removeRecursive(string $dir): void
	{
		if (static::$failCount > 0) {
			static::$failCount--;
			return;
		}
		parent::removeRecursive($dir);
	}
}

class DirRemoveRecursiveThrows extends Dir
{
	protected static function removeRecursive(string $dir): void
	{
		throw new Exception('test: cleanup failure');
	}
}

#[CoversClass(Dir::class)]
class DirTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/dir';
	public const string TMP      = KIRBY_TMP_DIR . '/Filesystem.Dir';

	protected array $ignore;

	protected function setUp(): void
	{
		$this->ignore = Dir::$ignore;
	}

	protected function tearDown(): void
	{
		Dir::remove(static::TMP);
		Dir::$ignore = $this->ignore;
	}

	public function testCopy(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::TMP . '/copy';

		$result = Dir::copy($src, $target);

		$this->assertTrue($result);

		$this->assertFileExists($target . '/a.txt');
		$this->assertFileExists($target . '/subfolder/b.txt');
		$this->assertFileDoesNotExist($target . '/subfolder/.gitignore');
	}

	public function testCopyExistingTarget(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::FIXTURES . '/copy';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The target directory "' . $target . '" exists');

		Dir::copy($src, $target);
	}

	public function testCopyIgnore(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::TMP . '/copy';

		$result = Dir::copy($src, $target, true, [$src . '/subfolder/b.txt']);

		$this->assertTrue($result);

		$this->assertFileExists($target . '/a.txt');
		$this->assertDirectoryExists($target . '/subfolder');
		$this->assertFileDoesNotExist($target . '/subfolder/b.txt');
		$this->assertFileDoesNotExist($target . '/subfolder/.gitignore');
	}

	public function testCopyInvalidTarget(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = '';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The target directory "' . $target . '" could not be created');

		Dir::copy($src, $target);
	}

	public function testCopyMissingSource(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The directory "/does-not-exist" does not exist');

		$src    = '/does-not-exist';
		$target = static::TMP . '/copy';

		Dir::copy($src, $target);
	}

	public function testCopyNoIgnore(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::TMP . '/copy';

		$result = Dir::copy($src, $target, true, false);

		$this->assertTrue($result);

		$this->assertFileExists($target . '/a.txt');
		$this->assertDirectoryExists($target . '/subfolder');
		$this->assertFileExists($target . '/subfolder/b.txt');
		$this->assertFileExists($target . '/subfolder/.gitignore');
	}

	public function testCopyNonRecursive(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::TMP . '/copy';

		$result = Dir::copy($src, $target, false);

		$this->assertTrue($result);

		$this->assertFileExists($target . '/a.txt');
		$this->assertFileDoesNotExist($target . '/subfolder/b.txt');
		$this->assertFileDoesNotExist($target . '/subfolder/.gitignore');
	}

	public function testExists(): void
	{
		$this->assertFalse(Dir::exists(static::TMP));
		Dir::make(static::TMP);
		$this->assertTrue(Dir::exists(static::TMP));
	}

	public function testExistsIn(): void
	{
		$test = static::TMP . '/test';

		$this->assertFalse(Dir::exists($test, static::TMP));
		Dir::make($test);
		$this->assertTrue(Dir::exists($test, static::TMP));
		$this->assertTrue(Dir::exists(static::TMP . '/../Filesystem.Dir/test', static::TMP));
		$this->assertTrue(Dir::exists($test, dirname(static::TMP)));
		$this->assertFalse(Dir::exists($test, static::FIXTURES));
	}

	public function testIndex(): void
	{
		Dir::make($dir = static::TMP);
		Dir::make(static::TMP . '/sub');

		F::write(static::TMP . '/a.txt', 'test');
		F::write(static::TMP . '/b.txt', 'test');

		$expected = [
			'a.txt',
			'b.txt',
			'sub',
		];

		$this->assertSame($expected, Dir::index($dir));
	}

	public function testIndexIgnore(): void
	{
		Dir::$ignore = ['z.txt'];

		Dir::make($dir = static::TMP);
		Dir::make(static::TMP . '/sub');
		Dir::make(static::TMP . '/sub/sub');

		F::write(static::TMP . '/a.txt', 'test');
		F::write(static::TMP . '/d.txt', 'test');
		F::write(static::TMP . '/z.txt', 'test');
		F::write(static::TMP . '/sub/a.txt', 'test');
		F::write(static::TMP . '/sub/b.txt', 'test');
		F::write(static::TMP . '/sub/sub/a.txt', 'test');
		F::write(static::TMP . '/sub/sub/c.txt', 'test');

		// only global static $ignore
		$this->assertSame([
			'a.txt',
			'd.txt',
			'sub',
			'sub/a.txt',
			'sub/b.txt',
			'sub/sub',
			'sub/sub/a.txt',
			'sub/sub/c.txt'
		], Dir::index($dir, true));

		// disabling global static $ignore
		$this->assertSame([
			'a.txt',
			'd.txt',
			'sub',
			'sub/a.txt',
			'sub/b.txt',
			'sub/sub',
			'sub/sub/a.txt',
			'sub/sub/c.txt',
			'z.txt',
		], Dir::index($dir, true, false));

		// passing $ignore values
		$this->assertSame([
			'd.txt',
			'sub',
			'sub/b.txt',
			'sub/sub',
			'sub/sub/c.txt'
		], Dir::index($dir, true, [
			static::TMP . '/a.txt',
			static::TMP . '/sub/a.txt',
			static::TMP . '/sub/sub/a.txt'
		]));
	}

	public function testIndexRecursive(): void
	{
		Dir::make($dir = static::TMP);
		Dir::make(static::TMP . '/sub');
		Dir::make(static::TMP . '/sub/sub');

		F::write(static::TMP . '/a.txt', 'test');
		F::write(static::TMP . '/sub/b.txt', 'test');
		F::write(static::TMP . '/sub/sub/c.txt', 'test');

		$expected = [
			'a.txt',
			'sub',
			'sub/b.txt',
			'sub/sub',
			'sub/sub/c.txt'
		];

		$this->assertSame($expected, Dir::index($dir, true));
	}

	public function testIsReadable(): void
	{
		Dir::make(static::TMP);

		$this->assertSame(is_readable(static::TMP), Dir::isReadable(static::TMP));
	}

	public function testIsWritable(): void
	{
		Dir::make(static::TMP);

		$this->assertSame(is_writable(static::TMP), Dir::isWritable(static::TMP));
	}

	public function testLink(): void
	{
		$source = static::TMP . '/source';
		$link   = static::TMP . '/link';

		Dir::make($source);

		$this->assertTrue(Dir::link($source, $link));
		$this->assertTrue(is_link($link));
	}

	public function testLinkExistingLink(): void
	{
		$source = static::TMP . '/source';
		$link   = static::TMP . '/link';

		Dir::make($source);
		Dir::link($source, $link);

		$this->assertTrue(Dir::link($source, $link));
	}

	public function testLinkWithoutSource(): void
	{
		$source = static::TMP . '/source';
		$link   = static::TMP . '/link';

		$this->expectExceptionMessage('Expection');
		$this->expectExceptionMessage('The directory "' . $source . '" does not exist and cannot be linked');

		Dir::link($source, $link);
	}

	public function testMake(): void
	{
		$this->assertTrue(Dir::make(static::TMP));
		$this->assertFalse(Dir::make(''));
	}

	public function testMakeFileExists(): void
	{
		$test = static::TMP . '/test';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A file with the name "' . $test . '" already exists');

		F::write($test, '');
		Dir::make($test);
	}

	public function testMakeLinkDangling(): void
	{
		Dir::make(static::TMP);
		symlink(static::TMP . '/missing', $link = static::TMP . '/link');

		$this->assertFalse(@Dir::make($link));
		$this->assertDirectoryDoesNotExist($link);
	}

	public function testModified(): void
	{
		Dir::make(static::TMP);

		$this->assertIsInt(Dir::modified(static::TMP));
	}

	public function testModifiedSubfolder(): void
	{
		Dir::make(static::TMP . '/sub');
		touch(static::TMP . '/sub/a.txt', $time = time() + 60);

		$this->assertSame($time, Dir::modified(static::TMP));
	}

	public function testModifiedVanishedEntry(): void
	{
		Dir::make(static::TMP);
		touch(static::TMP . '/a.txt', $time = time() + 60);

		// another process removes an entry
		// right after it was listed
		Functions::$mocks['scandir'] = fn (string $dir): array => [...\scandir($dir), 'vanished.txt'];

		try {
			$this->assertSame($time, Dir::modified(static::TMP));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testMove(): void
	{
		Dir::make(static::TMP . '/1');

		$this->assertTrue(Dir::move(static::TMP . '/1', static::TMP . '/2'));
	}

	public function testMoveNonExisting(): void
	{
		$this->assertFalse(Dir::move('/does-not-exist', static::TMP . '/2'));
	}

	public function testRead(): void
	{
		Dir::make(static::TMP);

		touch(static::TMP . '/a.jpg');
		touch(static::TMP . '/b.jpg');
		touch(static::TMP . '/c.jpg');

		// relative
		$files    = Dir::read(static::TMP);
		$expected = [
			'a.jpg',
			'b.jpg',
			'c.jpg'
		];

		$this->assertSame($expected, $files);

		// absolute
		$files    = Dir::read(static::TMP, null, true);
		$expected = [
			static::TMP . '/a.jpg',
			static::TMP . '/b.jpg',
			static::TMP . '/c.jpg'
		];

		$this->assertSame($expected, $files);

		// ignore
		$files    = Dir::read(static::TMP, ['a.jpg']);
		$expected = [
			'b.jpg',
			'c.jpg'
		];

		$this->assertSame($expected, $files);
	}

	public function testReadDirsAndFiles(): void
	{
		Dir::make(static::TMP);
		Dir::make(static::TMP . '/a');
		Dir::make(static::TMP . '/b');
		Dir::make(static::TMP . '/c');

		touch(static::TMP . '/a.txt');
		touch(static::TMP . '/b.jpg');
		touch(static::TMP . '/c.doc');

		$any = Dir::read(static::TMP);
		$expected = ['a', 'a.txt', 'b', 'b.jpg', 'c', 'c.doc'];

		$this->assertSame($any, $expected);

		// relative dirs
		$dirs = Dir::dirs(static::TMP);
		$expected = ['a', 'b', 'c'];

		$this->assertSame($expected, $dirs);

		// absolute dirs
		$dirs = Dir::dirs(static::TMP, null, true);
		$expected = [
			static::TMP . '/a',
			static::TMP . '/b',
			static::TMP . '/c'
		];

		$this->assertSame($expected, $dirs);

		// relative files
		$files = Dir::files(static::TMP);
		$expected = ['a.txt', 'b.jpg', 'c.doc'];

		$this->assertSame($expected, $files);

		// absolute files
		$files = Dir::files(static::TMP, null, true);
		$expected = [
			static::TMP . '/a.txt',
			static::TMP . '/b.jpg',
			static::TMP . '/c.doc'
		];

		$this->assertSame($expected, $files);
	}

	public function testReadVanished(): void
	{
		Dir::make($dir = static::TMP . '/vanished');

		// another process removes the directory
		// right after it was found
		Functions::$mocks['scandir'] = function (string $dir): array|false {
			rmdir($dir);
			return \scandir($dir);
		};

		try {
			$this->assertSame([], Dir::read($dir));
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testRealpath(): void
	{
		$path = Dir::realpath(__DIR__ . '/../Filesystem');
		$this->assertSame(__DIR__, $path);
	}

	public function testRealpathToInvalidParent(): void
	{
		$parent = __DIR__ . '/../Cms';
		$dir    = __DIR__ . '/../Filesystem';

		$this->expectException('Exception');
		$this->expectExceptionMessage('The directory is not within the parent directory');

		Dir::realpath($dir, $parent);
	}

	public function testRealpathToItself(): void
	{
		// the parent directory itself is not considered
		// to be *within* the parent directory
		Dir::make($dir = static::TMP . '/site');

		$this->expectException('Exception');
		$this->expectExceptionMessage('The directory is not within the parent directory');

		Dir::realpath($dir, $dir);
	}

	public function testRealpathToMissingFile(): void
	{
		$path = __DIR__ . '/../does-not-exist';

		$this->expectException('Exception');
		$this->expectExceptionMessage('The directory does not exist at the given path: "' . $path . '"');

		Dir::realpath($path);
	}

	public function testRealpathToNonExistingParent(): void
	{
		$parent = __DIR__ . '/../does-not-exist';
		$dir    = __DIR__ . '/../Filesystem';

		$this->expectException('Exception');
		$this->expectExceptionMessage('The parent directory does not exist: "' . $parent . '"');

		Dir::realpath($dir, $parent);
	}

	public function testRealpathToParent(): void
	{
		$parent = __DIR__ . '/..';
		$dir    = $parent . '/Filesystem';
		$path   = Dir::realpath($dir, $parent);

		$this->assertSame(__DIR__, $path);
	}

	public function testRealpathToSiblingWithSharedPrefix(): void
	{
		// a sibling directory whose name starts with
		// the parent's name (`site2` vs `site`) must not
		// pass the containment check
		Dir::make(static::TMP . '/site');
		Dir::make($dir = static::TMP . '/site2');

		$this->expectException('Exception');
		$this->expectExceptionMessage('The directory is not within the parent directory');

		Dir::realpath($dir, static::TMP . '/site');
	}

	public function testRemove(): void
	{
		Dir::make(static::TMP);

		$this->assertDirectoryExists(static::TMP);
		$this->assertTrue(Dir::remove(static::TMP));
		$this->assertDirectoryDoesNotExist(static::TMP);
	}

	public function testRemoveCatchesCleanupError(): void
	{
		Dir::make(static::TMP);

		// DirRemoveRecursiveThrows always throws from removeRecursive;
		// remove() must catch it and still return true because the
		// original path was already atomically renamed away before cleanup ran.
		$this->assertTrue(DirRemoveRecursiveThrows::remove(static::TMP));
		$this->assertDirectoryDoesNotExist(static::TMP);
	}

	public function testRemoveFallbackSucceedsOnFirstAttempt(): void
	{
		Dir::make(static::TMP . '/sub');
		F::write(static::TMP . '/file.txt', 'test');

		// Blocking rename forces the in-place fallback; the first removeRecursive
		// call should clear all content and delete the directory.
		Functions::$mocks['rename'] = fn () => false;

		try {
			$this->assertTrue(Dir::remove(static::TMP));
			$this->assertDirectoryDoesNotExist(static::TMP);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testRemoveFallbackSucceedsOnRetry(): void
	{
		$dir = static::TMP . '/target';

		Dir::make($dir . '/inner');

		// Blocking rename forces the fallback; DirFlakyRemoveRecursive is a
		// no-op for the first two calls so the retry loop must eventually
		// succeed and return true from inside the loop.
		Functions::$mocks['rename']         = fn () => false;
		DirFlakyRemoveRecursive::$failCount = 2;

		try {
			$this->assertTrue(DirFlakyRemoveRecursive::remove($dir));
			$this->assertDirectoryDoesNotExist($dir);
		} finally {
			Functions::$mocks                   = [];
			DirFlakyRemoveRecursive::$failCount = 0;
		}
	}

	public function testRemoveLeavesNoTmpSiblings(): void
	{
		Dir::make(static::TMP);
		$parent = dirname(static::TMP);

		Dir::remove(static::TMP);

		// no .remove-* tmp dirs should be left in the parent
		$leftovers = glob($parent . '/.remove-*');
		$this->assertSame([], $leftovers);
	}

	public function testRemoveNonExistent(): void
	{
		$this->assertTrue(Dir::remove(static::TMP . '/does-not-exist'));
	}

	public function testRemoveSymlink(): void
	{
		$source = static::TMP . '/source';
		$link   = static::TMP . '/link';

		Dir::make($source);
		F::write($source . '/file.txt', 'test');
		symlink($source, $link);

		// only the link is removed, not its target
		$this->assertTrue(Dir::remove($link));
		$this->assertFalse(is_link($link));
		$this->assertFileExists($source . '/file.txt');
	}

	public function testRemoveThrowsAfterRetryExhausted(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test permission-restricted removal as root');
		}

		$parent = static::TMP . '/locked-parent';
		$dir    = $parent . '/locked';

		Dir::make($dir . '/inner');

		// Read-only parent prevents rename() from removing $dir's directory entry.
		// Read-only $dir prevents removeRecursive() from deleting the inner subdirectory.
		chmod($parent, 0555);
		chmod($dir, 0555);

		try {
			$this->expectException(Exception::class);
			$this->expectExceptionMessage('The directory could not be deleted');
			Dir::remove($dir);
		} finally {
			// Dir::remove() is expected to throw (fail), so $dir still exists;
			// restore permissions so tearDown's Dir::remove(static::TMP) can clean up.
			chmod($dir, 0755);
			chmod($parent, 0755);
		}
	}

	public function testRemoveVanishedBeforeRename(): void
	{
		Dir::make($dir = static::TMP . '/vanished');

		// another process removes the directory right before
		// the rename, which then fails like with a blocked one
		Functions::$mocks['rename'] = function (string $old): bool {
			if (is_dir($old) === true) {
				rmdir($old);
			}

			return false;
		};

		try {
			$this->assertTrue(Dir::remove($dir));
			$this->assertDirectoryDoesNotExist($dir);
		} finally {
			Functions::$mocks = [];
		}
	}

	public function testRemoveWithContents(): void
	{
		Dir::make(static::TMP . '/sub');
		F::write(static::TMP . '/file.txt', 'test');
		F::write(static::TMP . '/sub/nested.txt', 'test');

		$this->assertTrue(Dir::remove(static::TMP));
		$this->assertDirectoryDoesNotExist(static::TMP);
	}

	public function testRemoveWithDeeplyNested(): void
	{
		Dir::make(static::TMP . '/a');
		Dir::make(static::TMP . '/a/b');
		Dir::make(static::TMP . '/a/b/c');
		F::write(static::TMP . '/a/file.txt', 'test');
		F::write(static::TMP . '/a/b/file.txt', 'test');
		F::write(static::TMP . '/a/b/c/file.txt', 'test');

		$this->assertTrue(Dir::remove(static::TMP));
		$this->assertDirectoryDoesNotExist(static::TMP);
	}

	public function testRemoveWithSymlinkChild(): void
	{
		$source = static::TMP . '/source';
		$dir    = static::TMP . '/dir';

		Dir::make($source);
		Dir::make($dir);
		symlink($source, $dir . '/link');

		$this->assertTrue(Dir::remove($dir));
		$this->assertDirectoryDoesNotExist($dir);
		$this->assertDirectoryExists($source);
	}

	public function testSize(): void
	{
		Dir::make(static::TMP);

		F::write(static::TMP . '/testfile-1.txt', Str::random(5));
		F::write(static::TMP . '/testfile-2.txt', Str::random(5));
		F::write(static::TMP . '/testfile-3.txt', Str::random(5));

		$this->assertSame(15, Dir::size(static::TMP));
		$this->assertSame(15, Dir::size(static::TMP, false));
		$this->assertSame('15 B', Dir::niceSize(static::TMP));

		Dir::remove(static::TMP);
	}

	public function testSizeOfNonExistingDir(): void
	{
		$this->assertFalse(Dir::size('/does-not-exist'));
	}

	public function testSizeWithNestedFolders(): void
	{
		Dir::make(static::TMP);
		Dir::make(static::TMP . '/sub');
		Dir::make(static::TMP . '/sub/sub');

		F::write(static::TMP . '/testfile-1.txt', Str::random(5));
		F::write(static::TMP . '/sub/testfile-2.txt', Str::random(5));
		F::write(static::TMP . '/sub/sub/testfile-3.txt', Str::random(5));

		$this->assertSame(15, Dir::size(static::TMP));
		$this->assertSame(5, Dir::size(static::TMP, false));
		$this->assertSame('15 B', Dir::niceSize(static::TMP));

		Dir::remove(static::TMP);
	}

	public function testWasModifiedAfter(): void
	{
		$time = time();

		Dir::make(static::TMP);
		Dir::make(static::TMP . '/sub');
		F::write(static::TMP . '/sub/test.txt', 'foo');

		// the modification time of the folder is already later
		// than the given time
		$this->assertTrue(Dir::wasModifiedAfter(static::TMP, $time - 10));

		// ensure that the modified times are consistent
		// to make the test more reliable
		touch(static::TMP, $time);
		touch(static::TMP . '/sub', $time);
		touch(static::TMP . '/sub/test.txt', $time);

		$this->assertFalse(Dir::wasModifiedAfter(static::TMP, $time));

		touch(static::TMP . '/sub/test.txt', $time + 1);

		$this->assertTrue(Dir::wasModifiedAfter(static::TMP, $time));

		touch(static::TMP . '/sub', $time + 1);
		touch(static::TMP . '/sub/test.txt', $time);

		$this->assertTrue(Dir::wasModifiedAfter(static::TMP, $time));

		// sanity check
		touch(static::TMP . '/sub', $time);

		$this->assertFalse(Dir::wasModifiedAfter(static::TMP, $time));
	}

	public function testWasModifiedAfterVanishedEntry(): void
	{
		Dir::make(static::TMP);
		touch(static::TMP, $time = time());

		// another process removes an entry
		// right after it was listed
		Functions::$mocks['scandir'] = fn (string $dir): array => [...\scandir($dir), 'vanished.txt'];

		try {
			$this->assertFalse(Dir::wasModifiedAfter(static::TMP, $time));
		} finally {
			Functions::$mocks = [];
		}
	}
}
