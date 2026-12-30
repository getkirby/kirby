<?php

namespace Kirby\Session;

use Kirby\Exception\Exception;
use Kirby\Exception\LogicException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use ReflectionProperty;

#[CoversClass(FileStore::class)]
class FileStoreTest extends TestCase
{
	protected Store $store;
	protected ReflectionProperty $storeHandles;
	protected ReflectionProperty $storeIsLocked;

	protected function setUp(): void
	{
		$this->store = new FileStore(static::tmp());
		$this->assertDirectoryExists(static::tmp());

		// make internal data accessible
		$reflector = new ReflectionClass(FileStore::class);
		$this->storeHandles = $reflector->getProperty('handles');
		$this->storeIsLocked = $reflector->getProperty('isLocked');

		// demo files
		F::write(static::tmp() . '/.gitignore', "*\n!.gitignore");
		F::write(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess', '1234567890');
		F::write(static::tmp() . '/1357913579.abcdefghijabcdefghij.sess', '1357913579');
		F::write(static::tmp() . '/7777777777.abcdefghijabcdefghij.sess', '7777777777');
		F::write(static::tmp() . '/8888888888.abcdefghijabcdefghij.sess', '');
		F::write(static::tmp() . '/9999999999.abcdefghijabcdefghij.sess', '9999999999');
	}

	protected function tearDown(): void
	{
		// let the store __destruct() itself
		unset($this->store);

		// make sure the directory and in files are writable before trying to delete
		chmod(static::tmp(), 0o777);

		$files = array_diff(scandir(static::tmp()) ?? [], ['.', '..']);
		foreach ($files as $file) {
			chmod(static::tmp() . '/' . $file, 0o777);
		}

		Dir::remove(static::tmp());
		$this->assertDirectoryDoesNotExist(static::tmp());
	}

	/**
	 * Asserts that the given session currently has an open handle
	 *
	 * @param $name Combined name
	 */
	protected function assertHandleExists(string $name): void
	{
		$handles = $this->storeHandles->getValue($this->store);
		$this->assertTrue(isset($handles[$name]));
	}

	/**
	 * Asserts that the given session currently has no open handle
	 *
	 * @param $name Combined name
	 */
	protected function assertHandleNotExists(string $name): void
	{
		$handles = $this->storeHandles->getValue($this->store);
		$this->assertFalse(isset($handles[$name]));
	}

	/**
	 * Asserts that the given session is currently locked
	 *
	 * @param $name Combined name
	 */
	protected function assertLocked(string $name): void
	{
		$isLocked = $this->storeIsLocked->getValue($this->store);
		$this->assertTrue(isset($isLocked[$name]));

		// try locking the file again, which should fail
		$path = static::tmp() . '/' . $name . '.sess';
		if (is_file($path)) {
			$handle = fopen($path, 'r+');
			$this->assertFalse(flock($handle, LOCK_EX | LOCK_NB));
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	/**
	 * Asserts that the given session is currently not locked
	 *
	 * @param $name Combined name
	 */
	protected function assertNotLocked(string $name): void
	{
		$isLocked = $this->storeIsLocked->getValue($this->store);
		$this->assertFalse(isset($isLocked[$name]));

		// try locking the file, which should work if the file is not currently locked
		$path = static::tmp() . '/' . $name . '.sess';
		if (is_file($path)) {
			$handle = fopen($path, 'r+');
			$this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	public function testAccessAfterDestroy(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.filestore.notFound');

		// make sure we get a handle
		$this->assertSame('1234567890', $this->store->get(1234567890, 'abcdefghijabcdefghij'));
		$this->store->lock(1234567890, 'abcdefghijabcdefghij');
		$this->assertHandleExists('1234567890.abcdefghijabcdefghij');

		// simulate that another thread deleted the file
		unlink(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');

		// now it should throw even if there is already a handle
		$this->store->set(1234567890, 'abcdefghijabcdefghij', 'something else');
	}

	public function testCollectGarbage(): void
	{
		$this->assertFileExists(static::tmp() . '/.gitignore');
		$this->assertFileExists(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/1357913579.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/7777777777.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/8888888888.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/9999999999.abcdefghijabcdefghij.sess');

		$this->store->collectGarbage();

		$this->assertFileExists(static::tmp() . '/.gitignore');
		$this->assertFileDoesNotExist(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/1357913579.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/7777777777.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/8888888888.abcdefghijabcdefghij.sess');
		$this->assertFileExists(static::tmp() . '/9999999999.abcdefghijabcdefghij.sess');
	}

	public function testConstructorNotWritable(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionCode('error.session.filestore.dirNotWritable');

		Dir::make(static::tmp(), true);
		chmod(static::tmp(), 0o555);

		new FileStore(static::tmp());
	}

	public function testConstructorUnresolvablePath(): void
	{
		// `realpath()` does not support stream paths
		$path = 'file://' . static::tmp();

		try {
			new FileStore($path);
			$this->fail('Expected exception was not thrown');
		} catch (Exception $e) {
			$this->assertSame('error.session.filestore.dirNotWritable', $e->getKey());
			$this->assertSame(['path' => $path], $e->getData());
		}
	}

	public function testCreateId(): void
	{
		$id = $this->store->createId(1234567890);

		$this->assertStringMatchesFormat('%x', $id);
		$this->assertSame(20, strlen($id));
		$this->assertFileExists(static::tmp() . '/1234567890.' . $id . '.sess');
		$this->assertHandleExists('1234567890.' . $id);
		$this->assertLocked('1234567890.' . $id);
	}

	public function testDestroy(): void
	{
		$this->assertFileExists(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');
		$this->assertNotLocked('1234567890.abcdefghijabcdefghij');
		$this->assertHandleNotExists('1234567890.abcdefghijabcdefghij');

		$this->store->destroy(1234567890, 'abcdefghijabcdefghij');

		$this->assertFileDoesNotExist(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');
		$this->assertNotLocked('1234567890.abcdefghijabcdefghij');
		$this->assertHandleNotExists('1234567890.abcdefghijabcdefghij');
	}

	public function testDestroyAlreadyDestroyed(): void
	{
		// make sure we get a handle
		$this->assertSame('1234567890', $this->store->get(1234567890, 'abcdefghijabcdefghij'));
		$this->assertHandleExists('1234567890.abcdefghijabcdefghij');

		// simulate that another thread deleted the file
		unlink(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');

		// shouldn't throw an Exception
		$this->store->destroy(1234567890, 'abcdefghijabcdefghij');
	}

	public function testDestroyLocked(): void
	{
		$store = new class (static::tmp()) extends FileStore {
			public array $existedOnUnlock = [];

			public function unlock(int $expiryTime, string $id): void
			{
				$this->existedOnUnlock[] = $this->exists($expiryTime, $id);
				parent::unlock($expiryTime, $id);
			}
		};

		$store->lock(1234567890, 'abcdefghijabcdefghij');
		$store->destroy(1234567890, 'abcdefghijabcdefghij');

		// requests waiting for the lock must not get
		// to read the session before it is deleted
		$this->assertSame([false], $store->existedOnUnlock);
		$this->assertFileDoesNotExist(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess');
	}

	public function testExists(): void
	{
		$this->assertTrue($this->store->exists(1234567890, 'abcdefghijabcdefghij'));
		$this->assertTrue($this->store->exists(1357913579, 'abcdefghijabcdefghij'));
		$this->assertTrue($this->store->exists(7777777777, 'abcdefghijabcdefghij'));
		$this->assertTrue($this->store->exists(8888888888, 'abcdefghijabcdefghij'));
		$this->assertTrue($this->store->exists(9999999999, 'abcdefghijabcdefghij'));
		$this->assertFalse($this->store->exists(1234567890, 'someotherid'));

		$this->assertHandleNotExists('1234567890.abcdefghijabcdefghij');
		$this->assertHandleNotExists('1357913579.abcdefghijabcdefghij');
		$this->assertHandleNotExists('7777777777.abcdefghijabcdefghij');
		$this->assertHandleNotExists('8888888888.abcdefghijabcdefghij');
		$this->assertHandleNotExists('9999999999.abcdefghijabcdefghij');
	}

	public function testGet(): void
	{
		$this->assertSame('1234567890', $this->store->get(1234567890, 'abcdefghijabcdefghij'));
		$this->assertHandleExists('1234567890.abcdefghijabcdefghij');

		$this->assertSame('', $this->store->get(8888888888, 'abcdefghijabcdefghij'));
	}

	public function testGetDestroyed(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.filestore.notFound');

		$store = new class (static::tmp()) extends FileStore {
			protected function handle(string $name)
			{
				$handle = parent::handle($name);

				// another request destroys the session
				// while this one waits for the read lock
				F::remove($this->path($name));

				return $handle;
			}
		};

		$store->get(1234567890, 'abcdefghijabcdefghij');
	}

	public function testGetNonExistingFile(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.filestore.notFound');

		$this->store->get(1234567890, 'someotherid');
	}

	public function testGetUnreadableFile(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionCode('error.session.filestore.notOpened');

		// session files need to have read and write permissions even for reading
		chmod(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess', 0o444);
		$this->store->get(1234567890, 'abcdefghijabcdefghij');
	}

	public function testLock(): void
	{
		$this->store->lock(1234567890, 'abcdefghijabcdefghij');
		$this->assertLocked('1234567890.abcdefghijabcdefghij');
		$this->assertHandleExists('1234567890.abcdefghijabcdefghij');

		// lock an already locked file
		$this->store->lock(1234567890, 'abcdefghijabcdefghij');
		$this->assertLocked('1234567890.abcdefghijabcdefghij');
		$this->assertHandleExists('1234567890.abcdefghijabcdefghij');
	}

	public function testLockNonExistingFile(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.filestore.notFound');

		$this->store->lock(1234567890, 'someotherid');
	}

	public function testSet(): void
	{
		$this->assertSame('1234567890', $this->store->get(1234567890, 'abcdefghijabcdefghij'));

		$this->store->lock(1234567890, 'abcdefghijabcdefghij');
		$this->store->set(1234567890, 'abcdefghijabcdefghij', 'some other data');

		$this->assertLocked('1234567890.abcdefghijabcdefghij');
		$this->assertHandleExists('1234567890.abcdefghijabcdefghij');
		$this->assertSame('some other data', F::read(static::tmp() . '/1234567890.abcdefghijabcdefghij.sess'));
		$this->assertSame('some other data', $this->store->get(1234567890, 'abcdefghijabcdefghij'));
	}

	public function testSetNonExistingFile(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.filestore.notFound');

		$this->store->set(1234567890, 'someotherid', 'some other data');
	}

	public function testSetWithoutLock(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.filestore.notLocked');

		$this->assertSame('1234567890', $this->store->get(1234567890, 'abcdefghijabcdefghij'));

		$this->store->set(1234567890, 'abcdefghijabcdefghij', 'some other data');
	}

	public function testUnlock(): void
	{
		// unlock an unlocked file
		$this->assertNotLocked('1234567890.abcdefghijabcdefghij');
		$this->store->unlock(1234567890, 'abcdefghijabcdefghij');
		$this->assertNotLocked('1234567890.abcdefghijabcdefghij');
		$this->assertHandleNotExists('1234567890.abcdefghijabcdefghij');

		// lock and then unlock again
		$this->store->lock(1357913579, 'abcdefghijabcdefghij');
		$this->assertLocked('1357913579.abcdefghijabcdefghij');
		$this->store->unlock(1357913579, 'abcdefghijabcdefghij');
		$this->assertNotLocked('1357913579.abcdefghijabcdefghij');

		// non-existing file: *not* supposed to throw an Exception
		$this->store->unlock(1234567890, 'someotherid');

		// locked file that doesn't exist anymore
		$this->store->lock(1357913579, 'abcdefghijabcdefghij');
		$this->assertLocked('1357913579.abcdefghijabcdefghij');
		unlink(static::tmp() . '/1357913579.abcdefghijabcdefghij.sess');
		$this->store->unlock(1357913579, 'abcdefghijabcdefghij');
		$this->assertNotLocked('1357913579.abcdefghijabcdefghij');
	}
}
