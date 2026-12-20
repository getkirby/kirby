<?php

namespace Kirby\Filesystem;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

#[CoversClass(Zip::class)]
class ZipTest extends TestCase
{
	public function testAdd(): void
	{
		F::write($file = static::tmp() . '/a.txt', 'a');
		F::write(static::tmp() . '/folder/b.txt', 'b');

		$zip = new Zip($to = static::tmp() . '/a.zip');

		$this->assertSame($zip, $zip->add($file));
		$this->assertSame($zip, $zip->add(static::tmp() . '/folder', 'docs/'));
		$this->assertTrue($zip->save());

		$this->assertSame([
			'a.txt'      => 'a',
			'docs/'      => '',
			'docs/b.txt' => 'b'
		], $this->unzipped($to));
	}

	public function testAddContent(): void
	{
		$zip = new Zip($to = static::tmp() . '/a.zip');

		$this->assertSame($zip, $zip->addContent('a.txt', 'a'));
		$this->assertSame($zip, $zip->addContent('/docs/b.txt', 'b'));
		$this->assertTrue($zip->save());

		$this->assertSame([
			'a.txt'      => 'a',
			'docs/b.txt' => 'b'
		], $this->unzipped($to));
	}

	public function testAddContentDuplicateEntry(): void
	{
		F::write(static::tmp() . '/folder/x.txt', 'x');

		$zip = (new Zip(static::tmp() . '/x.zip'))->add(static::tmp() . '/folder');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "folder/x.txt" is invalid or used twice');

		$zip->addContent('folder/x.txt', 'other x');
	}

	public static function invalidEntryProvider(): array
	{
		return [
			['../a.txt'],
			['..\\a.txt'],
			['a\\b.txt'],
			['C:/a.txt'],
			['c:a.txt'],
			["a.txt\0x"],
			['a/./b.txt'],
			['a//b.txt'],
			['.'],
		];
	}

	#[DataProvider('invalidEntryProvider')]
	public function testAddContentInvalidEntry(string $entry): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "' . $entry . '" is invalid or used twice');

		(new Zip(static::tmp() . '/a.zip'))->addContent($entry, 'a');
	}

	public function testAddDuplicateContent(): void
	{
		F::write($file = static::tmp() . '/x.txt', 'x');

		$zip = (new Zip(static::tmp() . '/x.zip'))->addContent('x.txt', 'other x');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "x.txt" is invalid or used twice');

		$zip->add($file);
	}

	public function testAddDuplicateEntry(): void
	{
		F::write($a = static::tmp() . '/a/x.txt', 'a');
		F::write($b = static::tmp() . '/b/x.txt', 'b');

		$zip = (new Zip(static::tmp() . '/x.zip'))->add($a);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "x.txt" is invalid or used twice');

		$zip->add($b);
	}

	public function testAddDuplicateEntryInFolder(): void
	{
		F::write($file = static::tmp() . '/x.txt', 'x');
		F::write(static::tmp() . '/folder/x.txt', 'other x');
		F::write(static::tmp() . '/folder/y.txt', 'y');

		$zip = (new Zip($to = static::tmp() . '/x.zip'))->add($file);

		try {
			$zip->add(static::tmp() . '/folder', '');
			$this->fail('Expected an exception');
		} catch (InvalidArgumentException) {
			// none of the folder's entries were added
		}

		$this->assertTrue($zip->save());
		$this->assertSame(['x.txt' => 'x'], $this->unzipped($to));
	}

	public function testAddFolder(): void
	{
		F::write(static::tmp() . '/folder/a.txt', 'a');
		F::write(static::tmp() . '/folder/sub/b.txt', 'b');
		F::write(static::tmp() . '/folder/.DS_Store', 'ignored');
		F::write(static::tmp() . '/outside.txt', 'outside');
		Dir::make(static::tmp() . '/folder/empty');

		// symlinks inside the folder are skipped
		symlink(static::tmp() . '/outside.txt', static::tmp() . '/folder/file-link.txt');
		symlink(static::tmp() . '/folder/sub', static::tmp() . '/folder/dir-link');

		$zip = new Zip($to = static::tmp() . '/folder.zip');
		$zip->add(static::tmp() . '/folder');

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
		F::write(static::tmp() . '/folder/a.txt', 'a');

		$zip = new Zip($to = static::tmp() . '/folder.zip');
		$zip->add(static::tmp() . '/folder', '');

		$this->assertTrue($zip->save());
		$this->assertSame(['a.txt' => 'a'], $this->unzipped($to));
	}

	#[DataProvider('invalidEntryProvider')]
	public function testAddInvalidEntry(string $entry): void
	{
		F::write($file = static::tmp() . '/a.txt', 'a');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The archive entry "' . $entry . '" is invalid or used twice');

		(new Zip(static::tmp() . '/a.zip'))->add($file, $entry);
	}

	public function testAddMissingPath(): void
	{
		$path = static::tmp() . '/missing.txt';

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The file or folder "' . $path . '" does not exist');

		(new Zip(static::tmp() . '/a.zip'))->add($path);
	}

	public function testAddSymlink(): void
	{
		F::write(static::tmp() . '/IMG_0001.jpg', 'image');
		F::write(static::tmp() . '/folder/a.txt', 'a');

		// named after the link, not its target
		symlink(static::tmp() . '/IMG_0001.jpg', $file = static::tmp() . '/photo.jpg');
		symlink(static::tmp() . '/folder', $folder = static::tmp() . '/docs');

		$zip = new Zip($to = static::tmp() . '/a.zip');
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
		F::write(static::tmp() . '/folder/a.txt', 'a');
		F::write($to = static::tmp() . '/folder/folder.zip', 'old');

		// an older version of the archive is skipped
		$zip = new Zip($to);
		$zip->add(static::tmp() . '/folder');
		$zip->add($to);

		$this->assertTrue($zip->save(overwrite: true));
		$this->assertSame([
			'folder/'      => '',
			'folder/a.txt' => 'a'
		], $this->unzipped($to));
	}

	public function testExtract(): void
	{
		F::write(static::tmp() . '/folder/a.txt', 'a');
		F::write(static::tmp() . '/folder/sub/b.txt', 'b');

		$zip = new Zip(static::tmp() . '/folder.zip');
		$zip->add(static::tmp() . '/folder')->save();

		$this->assertTrue($zip->extract($to = static::tmp() . '/extracted'));
		$this->assertSame('a', F::read($to . '/folder/a.txt'));
		$this->assertSame('b', F::read($to . '/folder/sub/b.txt'));
	}

	public function testExtractInvalidArchive(): void
	{
		F::write($file = static::tmp() . '/a.zip', 'not a zip');

		$zip = new Zip($file);

		$this->assertFalse($zip->extract(static::tmp() . '/extracted'));
	}

	public function testExtractUnwritableTarget(): void
	{
		if (posix_getuid() === 0) {
			$this->markTestSkipped('Cannot test an unwritable folder as root');
		}

		F::write($file = static::tmp() . '/a.txt', 'a');
		Dir::make($to = static::tmp() . '/locked');
		chmod($to, 0o555);

		$zip = new Zip(static::tmp() . '/a.zip');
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
		F::write($file = static::tmp() . '/a.txt', 'a');

		$zip = new Zip($to = static::tmp() . '/archives/a.zip');
		$zip->add($file);

		$this->assertTrue($zip->save());
		$this->assertSame(['a.txt' => 'a'], $this->unzipped($to));
	}

	public function testSaveCompress(): void
	{
		F::write($file = static::tmp() . '/a.txt', str_repeat('a', 1000));

		$content = str_repeat('b', 1000);

		(new Zip($a = static::tmp() . '/a.zip'))->add($file)->addContent('b.txt', $content)->save();
		(new Zip($b = static::tmp() . '/b.zip'))->add($file)->addContent('b.txt', $content)->save(compress: false);

		$this->assertLessThan(1000, filesize($a));
		$this->assertGreaterThan(2000, filesize($b));
		$this->assertSame($this->unzipped($a), $this->unzipped($b));
	}

	public function testSaveEmpty(): void
	{
		$zip = new Zip($to = static::tmp() . '/a.zip');

		$this->assertFalse($zip->save());
		$this->assertFileDoesNotExist($to);
	}

	public function testSaveExistingTarget(): void
	{
		F::write($file = static::tmp() . '/a.txt', 'new');
		F::write($to = static::tmp() . '/a.zip', 'old');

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

		F::write($file = static::tmp() . '/a.txt', 'a');
		chmod($file, 0o000);

		$zip = (new Zip($to = static::tmp() . '/a.zip'))->add($file);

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
