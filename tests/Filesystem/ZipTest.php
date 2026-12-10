<?php

namespace Kirby\Filesystem;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use ZipArchive;

#[CoversClass(Zip::class)]
class ZipTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Filesystem.Zip';

	protected function setUp(): void
	{
		$this->setUpTmp();
	}

	protected function tearDown(): void
	{
		$this->tearDownTmp();
	}

	public function testAdd(): void
	{
		F::write($file = static::TMP . '/a.txt', 'a');
		F::write(static::TMP . '/folder/b.txt', 'b');

		$zip = new Zip($to = static::TMP . '/a.zip');

		$this->assertSame($zip, $zip->add($file));
		$this->assertSame($zip, $zip->add(static::TMP . '/folder', 'docs/'));
		$this->assertTrue($zip->save());

		$this->assertSame([
			'a.txt'      => 'a',
			'docs/'      => '',
			'docs/b.txt' => 'b'
		], $this->unzipped($to));
	}

	public function testAddDuplicateEntry(): void
	{
		F::write($a = static::TMP . '/a/x.txt', 'a');
		F::write($b = static::TMP . '/b/x.txt', 'b');

		$zip = (new Zip(static::TMP . '/x.zip'))->add($a);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "x.txt" is invalid or used twice');

		$zip->add($b);
	}

	public function testAddDuplicateEntryInFolder(): void
	{
		F::write($file = static::TMP . '/x.txt', 'x');
		F::write(static::TMP . '/folder/x.txt', 'other x');
		F::write(static::TMP . '/folder/y.txt', 'y');

		$zip = (new Zip($to = static::TMP . '/x.zip'))->add($file);

		try {
			$zip->add(static::TMP . '/folder', '');
			$this->fail('Expected an exception');
		} catch (InvalidArgumentException) {
			// none of the folder's entries were added
		}

		$this->assertTrue($zip->save());
		$this->assertSame(['x.txt' => 'x'], $this->unzipped($to));
	}

	public function testAddFolder(): void
	{
		F::write(static::TMP . '/folder/a.txt', 'a');
		F::write(static::TMP . '/folder/sub/b.txt', 'b');
		F::write(static::TMP . '/folder/.DS_Store', 'ignored');
		F::write(static::TMP . '/outside.txt', 'outside');
		Dir::make(static::TMP . '/folder/empty');

		// symlinks inside the folder are skipped
		symlink(static::TMP . '/outside.txt', static::TMP . '/folder/file-link.txt');
		symlink(static::TMP . '/folder/sub', static::TMP . '/folder/dir-link');

		$zip = new Zip($to = static::TMP . '/folder.zip');
		$zip->add(static::TMP . '/folder');

		$this->assertTrue($zip->save());
		$this->assertSame([
			'folder/'          => '',
			'folder/a.txt'     => 'a',
			'folder/empty/'    => '',
			'folder/sub/'      => '',
			'folder/sub/b.txt' => 'b'
		], $this->unzipped($to));
	}

	public function testAddFolderAtRoot(): void
	{
		F::write(static::TMP . '/folder/a.txt', 'a');

		$zip = new Zip($to = static::TMP . '/folder.zip');
		$zip->add(static::TMP . '/folder', '');

		$this->assertTrue($zip->save());
		$this->assertSame(['a.txt' => 'a'], $this->unzipped($to));
	}

	public function testAddInvalidEntry(): void
	{
		F::write($file = static::TMP . '/a.txt', 'a');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "../a.txt" is invalid or used twice');

		(new Zip(static::TMP . '/a.zip'))->add($file, '../a.txt');
	}

	public function testAddMissingPath(): void
	{
		$path = static::TMP . '/missing.txt';

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The file or folder "' . $path . '" does not exist');

		(new Zip(static::TMP . '/a.zip'))->add($path);
	}

	public function testAddSymlink(): void
	{
		F::write(static::TMP . '/IMG_0001.jpg', 'image');
		F::write(static::TMP . '/folder/a.txt', 'a');

		// named after the link, not its target
		symlink(static::TMP . '/IMG_0001.jpg', $file = static::TMP . '/photo.jpg');
		symlink(static::TMP . '/folder', $folder = static::TMP . '/docs');

		$zip = new Zip($to = static::TMP . '/a.zip');
		$zip->add($file)->add($folder);

		$this->assertTrue($zip->save());
		$this->assertSame([
			'docs/'      => '',
			'docs/a.txt' => 'a',
			'photo.jpg'  => 'image'
		], $this->unzipped($to));
	}

	public function testAddTarget(): void
	{
		F::write(static::TMP . '/folder/a.txt', 'a');
		F::write($to = static::TMP . '/folder/folder.zip', 'old');

		// an older version of the archive is skipped
		$zip = new Zip($to);
		$zip->add(static::TMP . '/folder');
		$zip->add($to);

		$this->assertTrue($zip->save(overwrite: true));
		$this->assertSame([
			'folder/'      => '',
			'folder/a.txt' => 'a'
		], $this->unzipped($to));
	}

	public function testExtract(): void
	{
		F::write(static::TMP . '/folder/a.txt', 'a');
		F::write(static::TMP . '/folder/sub/b.txt', 'b');

		$zip = new Zip(static::TMP . '/folder.zip');
		$zip->add(static::TMP . '/folder')->save();

		$this->assertTrue($zip->extract($to = static::TMP . '/extracted'));
		$this->assertSame('a', F::read($to . '/folder/a.txt'));
		$this->assertSame('b', F::read($to . '/folder/sub/b.txt'));
	}

	public function testExtractInvalidArchive(): void
	{
		F::write($file = static::TMP . '/a.zip', 'not a zip');

		$zip = new Zip($file);

		$this->assertFalse($zip->extract(static::TMP . '/extracted'));
	}

	public function testExtractUnwritableTarget(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test an unwritable folder as root');
		}

		F::write($file = static::TMP . '/a.txt', 'a');
		Dir::make($to = static::TMP . '/locked');
		chmod($to, 0o555);

		$zip = new Zip(static::TMP . '/a.zip');
		$zip->add($file)->save();

		try {
			$this->assertFalse($zip->extract($to));
			$this->assertFileDoesNotExist($to . '/a.txt');
		} finally {
			chmod($to, 0o755);
		}
	}

	public function testSave(): void
	{
		F::write($file = static::TMP . '/a.txt', 'a');

		$zip = new Zip($to = static::TMP . '/archives/a.zip');
		$zip->add($file);

		$this->assertTrue($zip->save());
		$this->assertSame(['a.txt' => 'a'], $this->unzipped($to));
	}

	public function testSaveCompress(): void
	{
		F::write($file = static::TMP . '/a.txt', str_repeat('a', 1000));

		(new Zip($a = static::TMP . '/a.zip'))->add($file)->save();
		(new Zip($b = static::TMP . '/b.zip'))->add($file)->save(compress: false);

		$this->assertLessThan(1000, filesize($a));
		$this->assertGreaterThan(1000, filesize($b));
		$this->assertSame($this->unzipped($a), $this->unzipped($b));
	}

	public function testSaveEmpty(): void
	{
		$zip = new Zip($to = static::TMP . '/a.zip');

		$this->assertFalse($zip->save());
		$this->assertFileDoesNotExist($to);
	}

	public function testSaveExistingTarget(): void
	{
		F::write($file = static::TMP . '/a.txt', 'new');
		F::write($to = static::TMP . '/a.zip', 'old');

		$zip = (new Zip($to))->add($file);

		$this->assertFalse($zip->save());
		$this->assertSame('old', F::read($to));

		$this->assertTrue($zip->save(overwrite: true));
		$this->assertSame(['a.txt' => 'new'], $this->unzipped($to));
	}

	public function testSaveUnreadableFile(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test an unreadable file as root');
		}

		F::write($file = static::TMP . '/a.txt', 'a');
		chmod($file, 0o000);

		$zip = (new Zip($to = static::TMP . '/a.zip'))->add($file);

		try {
			$this->assertFalse($zip->save());
			$this->assertFileDoesNotExist($to);
		} finally {
			chmod($file, 0o644);
		}
	}

	/**
	 * Reads all entries of an archive, sorted by name
	 */
	protected function unzipped(string $file): array
	{
		$zip     = new ZipArchive();
		$entries = [];

		$this->assertTrue($zip->open($file));

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$entries[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
		}

		$zip->close();
		ksort($entries);

		return $entries;
	}
}
