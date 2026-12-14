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

	public function testCopy(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::tmp() . '/copy';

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
		$target = static::tmp() . '/copy';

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
		$target = static::tmp() . '/copy';

		Dir::copy($src, $target);
	}

	public function testCopyNoIgnore(): void
	{
		$src    = static::FIXTURES . '/copy';
		$target = static::tmp() . '/copy';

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
		$target = static::tmp() . '/copy';

		$result = Dir::copy($src, $target, false);

		$this->assertTrue($result);

		$this->assertFileExists($target . '/a.txt');
		$this->assertFileDoesNotExist($target . '/subfolder/b.txt');
		$this->assertFileDoesNotExist($target . '/subfolder/.gitignore');
	}

	public function testEmpty(): void
	{
		Dir::make(static::tmp() . '/sub');
		F::write(static::tmp() . '/.gitignore', '*');
		F::write(static::tmp() . '/file.txt', 'test');
		F::write(static::tmp() . '/sub/nested.txt', 'test');

		$this->assertTrue(Dir::empty(static::tmp()));
		$this->assertDirectoryExists(static::tmp());
		$this->assertSame([], Dir::read(static::tmp(), []));
	}

	public function testEmptyNonExistent(): void
	{
		$this->assertTrue(Dir::empty(static::tmp() . '/does-not-exist'));
		$this->assertDirectoryDoesNotExist(static::tmp() . '/does-not-exist');
	}

	public function testEmptySymlink(): void
	{
		$source = static::tmp() . '/source';
		$link   = static::tmp() . '/link';

		Dir::make($source);
		F::write($source . '/file.txt', 'test');
		symlink($source, $link);

		// the link stays in place, only its target is emptied
		$this->assertTrue(Dir::empty($link));
		$this->assertTrue(is_link($link));
		$this->assertSame([], Dir::read($source, []));
	}

	public function testEmptyWithSymlinkChildren(): void
	{
		$source = static::tmp() . '/source';
		$dir    = static::tmp() . '/dir';

		Dir::make($source);
		Dir::make($dir);
		F::write($source . '/file.txt', 'test');
		symlink($source, $dir . '/dir-link');
		symlink($source . '/file.txt', $dir . '/file-link');

		// only the links are removed, not their targets
		$this->assertTrue(Dir::empty($dir));
		$this->assertSame([], Dir::read($dir, []));
		$this->assertFileExists($source . '/file.txt');
	}

	public function testExists(): void
	{
		$this->assertFalse(Dir::exists(static::tmp()));
		Dir::make(static::tmp());
		$this->assertTrue(Dir::exists(static::tmp()));
	}

	public function testExistsIn(): void
	{
		$test = static::tmp() . '/test';

		$this->assertFalse(Dir::exists($test, static::tmp()));
		Dir::make($test);
		$this->assertTrue(Dir::exists($test, static::tmp()));
		$this->assertTrue(Dir::exists(static::tmp() . '/../' . basename(static::tmp()) . '/test', static::tmp()));
		$this->assertTrue(Dir::exists($test, dirname(static::tmp())));
		$this->assertFalse(Dir::exists($test, static::FIXTURES));
	}

	public function testIndex(): void
	{
		Dir::make($dir = static::tmp());
		Dir::make(static::tmp() . '/sub');

		F::write(static::tmp() . '/a.txt', 'test');
		F::write(static::tmp() . '/b.txt', 'test');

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

		Dir::make($dir = static::tmp());
		Dir::make(static::tmp() . '/sub');
		Dir::make(static::tmp() . '/sub/sub');

		F::write(static::tmp() . '/a.txt', 'test');
		F::write(static::tmp() . '/d.txt', 'test');
		F::write(static::tmp() . '/z.txt', 'test');
		F::write(static::tmp() . '/sub/a.txt', 'test');
		F::write(static::tmp() . '/sub/b.txt', 'test');
		F::write(static::tmp() . '/sub/sub/a.txt', 'test');
		F::write(static::tmp() . '/sub/sub/c.txt', 'test');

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
			static::tmp() . '/a.txt',
			static::tmp() . '/sub/a.txt',
			static::tmp() . '/sub/sub/a.txt'
		]));
	}

	public function testIndexRecursive(): void
	{
		Dir::make($dir = static::tmp());
		Dir::make(static::tmp() . '/sub');
		Dir::make(static::tmp() . '/sub/sub');

		F::write(static::tmp() . '/a.txt', 'test');
		F::write(static::tmp() . '/sub/b.txt', 'test');
		F::write(static::tmp() . '/sub/sub/c.txt', 'test');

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
		Dir::make(static::tmp());

		$this->assertSame(is_readable(static::tmp()), Dir::isReadable(static::tmp()));
	}

	public function testIsWritable(): void
	{
		Dir::make(static::tmp());

		$this->assertSame(is_writable(static::tmp()), Dir::isWritable(static::tmp()));
	}

	public function testLink(): void
	{
		$source = static::tmp() . '/source';
		$link   = static::tmp() . '/link';

		Dir::make($source);

		$this->assertTrue(Dir::link($source, $link));
		$this->assertTrue(is_link($link));
	}

	public function testLinkExistingLink(): void
	{
		$source = static::tmp() . '/source';
		$link   = static::tmp() . '/link';

		Dir::make($source);
		Dir::link($source, $link);

		$this->assertTrue(Dir::link($source, $link));
	}

	public function testLinkWithoutSource(): void
	{
		$source = static::tmp() . '/source';
		$link   = static::tmp() . '/link';

		$this->expectExceptionMessage('Expection');
		$this->expectExceptionMessage('The directory "' . $source . '" does not exist and cannot be linked');

		Dir::link($source, $link);
	}

	public function testMake(): void
	{
		$this->assertTrue(Dir::make(static::tmp()));
		$this->assertFalse(Dir::make(''));
	}

	public function testMakeFileExists(): void
	{
		$test = static::tmp() . '/test';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A file with the name "' . $test . '" already exists');

		F::write($test, '');
		Dir::make($test);
	}

	public function testMakeLinkDangling(): void
	{
		Dir::make(static::tmp());
		symlink(static::tmp() . '/missing', $link = static::tmp() . '/link');

		$this->assertFalse(@Dir::make($link));
		$this->assertDirectoryDoesNotExist($link);
	}

	public function testModified(): void
	{
		Dir::make(static::tmp());

		$this->assertIsInt(Dir::modified(static::tmp()));
	}

	public function testModifiedSubfolder(): void
	{
		Dir::make(static::tmp() . '/sub');
		touch(static::tmp() . '/sub/a.txt', $time = time() + 60);

		$this->assertSame($time, Dir::modified(static::tmp()));
	}

	public function testModifiedVanishedEntry(): void
	{
		Dir::make(static::tmp());
		touch(static::tmp() . '/a.txt', $time = time() + 60);

		// another process removes an entry
		// right after it was listed
		Functions::$mocks['scandir'] = fn (string $dir): array => [...\scandir($dir), 'vanished.txt'];

		$this->assertSame($time, Dir::modified(static::tmp()));
	}

	public function testMove(): void
	{
		Dir::make(static::tmp() . '/1');

		$this->assertTrue(Dir::move(static::tmp() . '/1', static::tmp() . '/2'));
	}

	public function testMoveNonExisting(): void
	{
		$this->assertFalse(Dir::move('/does-not-exist', static::tmp() . '/2'));
	}

	public function testRead(): void
	{
		Dir::make(static::tmp());

		touch(static::tmp() . '/a.jpg');
		touch(static::tmp() . '/b.jpg');
		touch(static::tmp() . '/c.jpg');

		// relative
		$files    = Dir::read(static::tmp());
		$expected = [
			'a.jpg',
			'b.jpg',
			'c.jpg'
		];

		$this->assertSame($expected, $files);

		// absolute
		$files    = Dir::read(static::tmp(), null, true);
		$expected = [
			static::tmp() . '/a.jpg',
			static::tmp() . '/b.jpg',
			static::tmp() . '/c.jpg'
		];

		$this->assertSame($expected, $files);

		// ignore
		$files    = Dir::read(static::tmp(), ['a.jpg']);
		$expected = [
			'b.jpg',
			'c.jpg'
		];

		$this->assertSame($expected, $files);
	}

	public function testReadDirsAndFiles(): void
	{
		Dir::make(static::tmp());
		Dir::make(static::tmp() . '/a');
		Dir::make(static::tmp() . '/b');
		Dir::make(static::tmp() . '/c');

		touch(static::tmp() . '/a.txt');
		touch(static::tmp() . '/b.jpg');
		touch(static::tmp() . '/c.doc');

		$any = Dir::read(static::tmp());
		$expected = ['a', 'a.txt', 'b', 'b.jpg', 'c', 'c.doc'];

		$this->assertSame($any, $expected);

		// relative dirs
		$dirs = Dir::dirs(static::tmp());
		$expected = ['a', 'b', 'c'];

		$this->assertSame($expected, $dirs);

		// absolute dirs
		$dirs = Dir::dirs(static::tmp(), null, true);
		$expected = [
			static::tmp() . '/a',
			static::tmp() . '/b',
			static::tmp() . '/c'
		];

		$this->assertSame($expected, $dirs);

		// relative files
		$files = Dir::files(static::tmp());
		$expected = ['a.txt', 'b.jpg', 'c.doc'];

		$this->assertSame($expected, $files);

		// absolute files
		$files = Dir::files(static::tmp(), null, true);
		$expected = [
			static::tmp() . '/a.txt',
			static::tmp() . '/b.jpg',
			static::tmp() . '/c.doc'
		];

		$this->assertSame($expected, $files);
	}

	public function testReadVanished(): void
	{
		Dir::make($dir = static::tmp() . '/vanished');

		// another process removes the directory
		// right after it was found
		Functions::$mocks['scandir'] = function (string $dir): array|false {
			rmdir($dir);
			return \scandir($dir);
		};

		$this->assertSame([], Dir::read($dir));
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
		Dir::make($dir = static::tmp() . '/site');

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
		Dir::make(static::tmp() . '/site');
		Dir::make($dir = static::tmp() . '/site2');

		$this->expectException('Exception');
		$this->expectExceptionMessage('The directory is not within the parent directory');

		Dir::realpath($dir, static::tmp() . '/site');
	}

	public function testRemove(): void
	{
		Dir::make(static::tmp());

		$this->assertDirectoryExists(static::tmp());
		$this->assertTrue(Dir::remove(static::tmp()));
		$this->assertDirectoryDoesNotExist(static::tmp());
	}

	public function testRemoveCatchesCleanupError(): void
	{
		Dir::make(static::tmp());

		// DirRemoveRecursiveThrows always throws from removeRecursive;
		// remove() must catch it and still return true because the
		// original path was already atomically renamed away before cleanup ran.
		$this->assertTrue(DirRemoveRecursiveThrows::remove(static::tmp()));
		$this->assertDirectoryDoesNotExist(static::tmp());
	}

	public function testRemoveFallbackSucceedsOnFirstAttempt(): void
	{
		Dir::make(static::tmp() . '/sub');
		F::write(static::tmp() . '/file.txt', 'test');

		// Blocking rename forces the in-place fallback; the first removeRecursive
		// call should clear all content and delete the directory.
		Functions::$mocks['rename'] = fn () => false;

		$this->assertTrue(Dir::remove(static::tmp()));
		$this->assertDirectoryDoesNotExist(static::tmp());
	}

	public function testRemoveFallbackSucceedsOnRetry(): void
	{
		$dir = static::tmp() . '/target';

		Dir::make($dir . '/inner');

		// Blocking rename forces the fallback; DirFlakyRemoveRecursive is a
		// no-op for the first two calls so the retry loop must eventually
		// succeed and return true from inside the loop.
		Functions::$mocks['rename']         = fn () => false;
		DirFlakyRemoveRecursive::$failCount = 2;

		$this->assertTrue(DirFlakyRemoveRecursive::remove($dir));
		$this->assertDirectoryDoesNotExist($dir);
	}

	public function testRemoveLeavesNoTmpSiblings(): void
	{
		Dir::make(static::tmp());
		$parent = dirname(static::tmp());

		Dir::remove(static::tmp());

		// no .remove-* tmp dirs should be left in the parent
		$leftovers = glob($parent . '/.remove-*');
		$this->assertSame([], $leftovers);
	}

	public function testRemoveNonExistent(): void
	{
		$this->assertTrue(Dir::remove(static::tmp() . '/does-not-exist'));
	}

	public function testRemoveSymlink(): void
	{
		$source = static::tmp() . '/source';
		$link   = static::tmp() . '/link';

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

		$parent = static::tmp() . '/locked-parent';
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
			// restore permissions so tearDown's Dir::remove(static::tmp()) can clean up.
			chmod($dir, 0755);
			chmod($parent, 0755);
		}
	}

	public function testRemoveVanishedBeforeRename(): void
	{
		Dir::make($dir = static::tmp() . '/vanished');

		// another process removes the directory right before
		// the rename, which then fails like with a blocked one
		Functions::$mocks['rename'] = function (string $old): bool {
			if (is_dir($old) === true) {
				rmdir($old);
			}

			return false;
		};

		$this->assertTrue(Dir::remove($dir));
		$this->assertDirectoryDoesNotExist($dir);
	}

	public function testRemoveWithContents(): void
	{
		Dir::make(static::tmp() . '/sub');
		F::write(static::tmp() . '/file.txt', 'test');
		F::write(static::tmp() . '/sub/nested.txt', 'test');

		$this->assertTrue(Dir::remove(static::tmp()));
		$this->assertDirectoryDoesNotExist(static::tmp());
	}

	public function testRemoveWithDeeplyNested(): void
	{
		Dir::make(static::tmp() . '/a');
		Dir::make(static::tmp() . '/a/b');
		Dir::make(static::tmp() . '/a/b/c');
		F::write(static::tmp() . '/a/file.txt', 'test');
		F::write(static::tmp() . '/a/b/file.txt', 'test');
		F::write(static::tmp() . '/a/b/c/file.txt', 'test');

		$this->assertTrue(Dir::remove(static::tmp()));
		$this->assertDirectoryDoesNotExist(static::tmp());
	}

	public function testRemoveWithSymlinkChild(): void
	{
		$source = static::tmp() . '/source';
		$dir    = static::tmp() . '/dir';

		Dir::make($source);
		Dir::make($dir);
		symlink($source, $dir . '/link');

		$this->assertTrue(Dir::remove($dir));
		$this->assertDirectoryDoesNotExist($dir);
		$this->assertDirectoryExists($source);
	}

	public function testSize(): void
	{
		Dir::make(static::tmp());

		F::write(static::tmp() . '/testfile-1.txt', Str::random(5));
		F::write(static::tmp() . '/testfile-2.txt', Str::random(5));
		F::write(static::tmp() . '/testfile-3.txt', Str::random(5));

		$this->assertSame(15, Dir::size(static::tmp()));
		$this->assertSame(15, Dir::size(static::tmp(), false));
		$this->assertSame('15 B', Dir::niceSize(static::tmp()));

		Dir::remove(static::tmp());
	}

	public function testSizeOfNonExistingDir(): void
	{
		$this->assertFalse(Dir::size('/does-not-exist'));
	}

	public function testSizeWithNestedFolders(): void
	{
		Dir::make(static::tmp());
		Dir::make(static::tmp() . '/sub');
		Dir::make(static::tmp() . '/sub/sub');

		F::write(static::tmp() . '/testfile-1.txt', Str::random(5));
		F::write(static::tmp() . '/sub/testfile-2.txt', Str::random(5));
		F::write(static::tmp() . '/sub/sub/testfile-3.txt', Str::random(5));

		$this->assertSame(15, Dir::size(static::tmp()));
		$this->assertSame(5, Dir::size(static::tmp(), false));
		$this->assertSame('15 B', Dir::niceSize(static::tmp()));

		Dir::remove(static::tmp());
	}

	public function testWasModifiedAfter(): void
	{
		$time = time();

		Dir::make(static::tmp());
		Dir::make(static::tmp() . '/sub');
		F::write(static::tmp() . '/sub/test.txt', 'foo');

		// the modification time of the folder is already later
		// than the given time
		$this->assertTrue(Dir::wasModifiedAfter(static::tmp(), $time - 10));

		// ensure that the modified times are consistent
		// to make the test more reliable
		touch(static::tmp(), $time);
		touch(static::tmp() . '/sub', $time);
		touch(static::tmp() . '/sub/test.txt', $time);

		$this->assertFalse(Dir::wasModifiedAfter(static::tmp(), $time));

		touch(static::tmp() . '/sub/test.txt', $time + 1);

		$this->assertTrue(Dir::wasModifiedAfter(static::tmp(), $time));

		touch(static::tmp() . '/sub', $time + 1);
		touch(static::tmp() . '/sub/test.txt', $time);

		$this->assertTrue(Dir::wasModifiedAfter(static::tmp(), $time));

		// sanity check
		touch(static::tmp() . '/sub', $time);

		$this->assertFalse(Dir::wasModifiedAfter(static::tmp(), $time));
	}

	public function testWasModifiedAfterVanishedEntry(): void
	{
		Dir::make(static::tmp());
		touch(static::tmp(), $time = time());

		// another process removes an entry
		// right after it was listed
		Functions::$mocks['scandir'] = fn (string $dir): array => [...\scandir($dir), 'vanished.txt'];

		$this->assertFalse(Dir::wasModifiedAfter(static::tmp(), $time));
	}
}
