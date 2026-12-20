<?php

namespace Kirby\Filesystem;

use Exception as GlobalException;
use JsonException;
use Kirby\Cms\App;
use Kirby\Cms\File as CmsFile;
use Kirby\Cms\Page;
use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Http\Response;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

class InvalidFileModel
{
	public string $foo = 'bar';
}

#[CoversClass(File::class)]
class FileTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';

	protected function setUp(): void
	{
		Dir::copy(static::FIXTURES, static::tmp());
	}

	protected function tearDown(): void
	{
		if (file_exists(static::tmp() . '/unreadable.txt') === true) {
			chmod(static::tmp() . '/unreadable.txt', 0o755);
		}
	}

	protected function createFile($file = 'test.js')
	{
		return new File([
			'root' => static::tmp() . '/' . $file
		]);
	}

	public function testBase64(): void
	{
		$file   = $this->createFile('real.svg');
		$base64 = file_get_contents(static::tmp() . '/real.svg.base64');
		$this->assertSame($base64, $file->base64());
	}

	public function testConstruct(): void
	{
		$file = new File([
			'root' => '/dev/null/test.pdf',
			'url'  => 'https://foo.bar/test.pdf'
		]);

		$this->assertSame('/dev/null/test.pdf', $file->root());
		$this->assertSame('https://foo.bar/test.pdf', $file->url());

		$file = new File('/dev/null/test.js');
		$this->assertSame('/dev/null/test.js', $file->root());
		$this->assertNull($file->url());
	}

	public function testCopy(): void
	{
		$oldRoot = static::tmp() . '/test.txt';
		$newRoot = static::tmp() . '/awesome.txt';

		$file = new File($oldRoot);
		$file->write('test');

		$this->assertFileExists($oldRoot);
		$this->assertFileDoesNotExist($newRoot);
		$this->assertSame($oldRoot, $file->root());

		$new = $file->copy($newRoot);

		$this->assertFileExists($oldRoot);
		$this->assertFileExists($newRoot);
		$this->assertInstanceOf(File::class, $new);
		$this->assertSame($newRoot, $new->root());
	}

	public function testCopyFail(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be copied');

		Functions::$mocks['copy'] = fn () => false;
		$file = new File(static::tmp() . '/awesome.txt');
		$file->copy(static::tmp() . '/copied.txt');
	}

	public function testCopyNonExisting(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be copied');

		$file = $this->createFile('a.txt');
		$file->copy(static::tmp() . '/b.txt');
	}

	public function testCopyToExisting(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be copied');

		$file = $this->createFile();
		$file->copy(static::tmp() . '/folder/b.txt');
	}

	public function testDataUri(): void
	{
		$file = $this->createFile('real.svg');
		$base64 = file_get_contents(static::tmp() . '/real.svg.base64');
		$this->assertSame('data:image/svg+xml;base64,' . $base64, $file->dataUri());
	}

	public function testDataUriRaw(): void
	{
		$file = $this->createFile('real.svg');
		$encoded = rawurlencode($file->read());
		$this->assertSame('data:image/svg+xml,' . $encoded, $file->dataUri(false));
	}

	public function testDelete(): void
	{
		$file = new File(static::tmp() . '/test.txt');

		$file->write('test');
		$this->assertTrue($file->exists());

		$file->delete();
		$this->assertFalse($file->exists());
	}

	public function testDeleteFail(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be deleted');

		Functions::$mocks['unlink'] = fn () => false;
		$file = $this->createFile();
		$file->delete();
	}

	public function testDeleteNotExisting(): void
	{
		$file = new File('test.txt');
		$this->assertFalse($file->exists());
		$this->assertTrue($file->delete());
	}

	public function testDownload(): void
	{
		$file = $this->createFile();
		$this->assertIsString($file->download());
		$this->assertIsString($file->download('meow.jpg'));
	}

	public function testExists(): void
	{
		$file = $this->createFile();
		$this->assertTrue($file->exists());

		$file = new File('does-not-exist.jpg');
		$this->assertFalse($file->exists());
	}

	public function testExtension(): void
	{
		$file = $this->createFile();
		$this->assertSame('js', $file->extension());
	}

	public function testFilename(): void
	{
		$file = $this->createFile();
		$this->assertSame('test.js', $file->filename());
	}

	public function testHash(): void
	{
		$file = $this->createFile();
		$this->assertIsString($file->hash());
	}

	public function testHeader(): void
	{
		$file = $this->createFile();
		$this->assertInstanceOf(Response::class, $file->header(false));
	}

	public function testHeaderSend(): void
	{
		$file = $this->createFile();
		$this->assertNull($file->header());
	}

	public function testHtml(): void
	{
		$file = new File([
			'root' => static::tmp() . '/blank.pdf',
			'url'  => 'https://foo.bar/blank.pdf'
		]);
		$this->assertSame('<a href="https://foo.bar/blank.pdf">foo.bar/blank.pdf</a>', $file->html());
	}

	public function testInvalidModel(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The model object must use the "Kirby\Filesystem\IsFile" trait');

		new File([
			'root' => static::tmp() . '/test.js',
			'model' => new InvalidFileModel()
		]);
	}

	public function testIs(): void
	{
		$file = $this->createFile();
		$this->assertTrue($file->is('text/plain'));
		$this->assertFalse($file->is('image/jpeg'));

		$this->assertTrue($file->is('js'));
		$this->assertFalse($file->is('jpg'));
	}

	public function testIsReadable(): void
	{
		$file = $this->createFile();
		$this->assertSame(is_readable($file->root()), $file->isReadable());
	}

	public function testIsResizable(): void
	{
		$file = $this->createFile();
		$this->assertFalse($file->isResizable());
	}

	public function testIsViewable(): void
	{
		$file = $this->createFile();
		$this->assertFalse($file->isViewable());
	}

	public function testIsWritable(): void
	{
		$file = $this->createFile();
		$this->assertTrue($file->isWritable());

		$file = new File(static::tmp() . '/permissions/unwritable/test.txt');
		$this->assertFalse($file->isWritable());

		$file = new File(static::tmp() . '/permissions/unwritable.txt');
		$this->assertFalse($file->isWritable());
	}

	public function testKirby(): void
	{
		App::destroy();

		$file = $this->createFile();

		$this->assertNull($file->kirby());

		App::instance();
		$this->assertInstanceOf(App::class, $file->kirby());
	}

	public function testLegacyConstruct(): void
	{
		$file = new File(
			'/dev/null/test.pdf',
			'https://home.io/test.pdf'
		);
		$this->assertSame('/dev/null/test.pdf', $file->root());
		$this->assertSame('https://home.io/test.pdf', $file->url());
	}

	public function testMatch(): void
	{
		$rules = [
			'miMe'        => ['image/png', 'image/jpeg', 'application/pdf'],
			'extensION'   => ['jpg', 'pdf'],
			'tYPe'        => ['image', 'video'],
			'MINsize'     => 20000,
			'maxSIze'     => 25000
		];

		$this->assertTrue($this->createFile('cat.jpg')->match($rules));
	}

	public function testMatchExtensionException(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid extension: js');

		// load translations to get the correct exception message
		App::instance();

		$this->createFile()->match(['extension' => ['png', 'pdf']]);
	}

	public function testMatchMimeInvalid(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid mime type: text/plain');

		// load translations to get the correct exception message
		App::instance();

		$this->createFile()->match(['mime' => ['image/png', 'application/pdf']]);
	}

	public function testMatchMimeMissing(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The media type for "doesnotexist.invalid" cannot be detected');

		$this->createFile('doesnotexist.invalid')->match(['mime' => ['image/png', 'application/pdf']]);
	}

	public function testMatchTypeException(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid file type: code');

		// load translations to get the correct exception message
		App::instance();

		$this->createFile()->match(['type' => ['document', 'video']]);
	}

	public function testMime(): void
	{
		$file = $this->createFile();
		$this->assertSame('text/plain', $file->mime());
	}

	public function testModel(): void
	{
		$parent = Page::factory(['slug' => 'test']);
		$model = CmsFile::factory([
			'filename' => 'test.js',
			'parent' => $parent
		]);

		$file = new File([
			'root' => static::tmp() . '/test.js',
			'model' => $model
		]);

		$this->assertTrue(in_array(IsFile::class, class_uses($file->model())));
		$this->assertSame($model, $file->model());
	}

	public function testModified(): void
	{
		// existing file
		$file = $this->createFile();
		$this->assertSame(F::modified($file->root()), $file->modified());

		$this->assertSame(@strftime('%d.%m.%Y', F::modified($file->root())), $file->modified('%d.%m.%Y', 'strftime'));

		// non-existing file
		$file = $this->createFile('does/not/exist.js');
		$this->assertFalse($file->modified());
	}

	public function testMove(): void
	{
		$oldRoot = static::tmp() . '/test.txt';
		$newRoot = static::tmp() . '/awesome.txt';

		$file = new File($oldRoot);
		$file->write('test');

		$this->assertFileExists($oldRoot);
		$this->assertFileDoesNotExist($newRoot);
		$this->assertSame($oldRoot, $file->root());

		$moved = $file->move($newRoot);

		$this->assertFileDoesNotExist($oldRoot);
		$this->assertFileExists($newRoot);
		$this->assertSame($newRoot, $moved->root());
	}

	public function testMoveFail(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be moved');

		Functions::$mocks['rename'] = fn () => false;
		$file = new File(static::tmp() . '/awesome.txt');
		$file->move(static::tmp() . '/moved.txt');
	}

	public function testMoveNonExisting(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be moved');

		$file = $this->createFile('a.txt');
		$file->move(static::tmp() . '/b.txt');
	}

	public function testMoveToExisting(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be moved');

		$file = $this->createFile();
		$file->move(static::tmp() . '/folder/b.txt');
	}

	public function testName(): void
	{
		$file = $this->createFile();
		$this->assertSame('test', $file->name());
	}

	public function testNiceSize(): void
	{
		// existing file
		$file = $this->createFile('test.js');
		$this->assertSame('14 B', $file->niceSize());

		// non-existing file
		$file = $this->createFile('does/not/exist.js');
		$this->assertSame('0 KB', $file->niceSize());
	}

	public function testParentModel(): void
	{
		$parent = Page::factory([
			'slug' => 'test',
			'files' => [
				['filename' => 'a.jpg'],
				['filename' => 'b.jpg'],
				['filename' => 'c.jpg'],
			]
		]);

		$file = $parent->file('a.jpg');
		$asset = $file->asset();

		$this->assertTrue(in_array(IsFile::class, class_uses($asset->model())));
		$this->assertSame($file, $asset->model());
		$this->assertSame($file->url(), $asset->url());
		$this->assertSame($file->root(), $asset->root());
	}

	public function testRead(): void
	{
		$file = $this->createFile();
		$this->assertSame(file_get_contents($file->root()), $file->read());
	}

	public function testReadNotExist(): void
	{
		$file = $this->createFile('missing.txt');
		$this->assertFalse($file->read());
	}

	public function testRealpath(): void
	{
		$file = $this->createFile();
		$this->assertSame(static::tmp() . '/test.js', $file->realpath());
	}

	public function testRealpathMissingFile(): void
	{
		$file = $this->createFile('does-not-exist.txt');
		$this->assertFalse($file->realpath());
	}

	public function testRename(): void
	{
		$file = new File(static::tmp() . '/test.js');
		$file->write('test');

		$renamed = $file->rename('awesome');
		$this->assertSame('awesome.js', $renamed->filename());
		$this->assertSame('awesome', $renamed->name());
	}

	public function testRenameFail(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('The file: "' . static::tmp() . '/test.js" could not be renamed to: "awesome"');

		Functions::$mocks['rename'] = fn () => false;
		$file = $this->createFile();
		$renamed = $file->rename('awesome');
	}

	public function testRenameSameRoot(): void
	{
		$file = new File(static::tmp() . '/test.txt');
		$file->write('test');
		$file->rename('test');

		$this->assertSame('test.txt', $file->filename());
		$this->assertSame(static::tmp() . '/test.txt', $file->root());
	}

	public function testRoot(): void
	{
		$file = $this->createFile();
		$this->assertSame(static::tmp() . '/test.js', $file->root());
	}

	public function testSanitizeContentsMissingHandler(): void
	{
		$file = new File(static::tmp() . '/test.js');

		// lazy mode
		$file->sanitizeContents(true);

		// default mode
		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('Missing handler for type: "js"');

		$file->sanitizeContents();
	}

	public function testSanitizeContentsValid(): void
	{
		$fixture = static::tmp() . '/clean.svg';
		$tmp     = static::tmp() . '/clean.svg';
		copy($fixture, $tmp);

		$file = new File($tmp);
		$this->assertNull($file->sanitizeContents());
		$this->assertNull($file->sanitizeContents(true));
		$this->assertNull($file->sanitizeContents(false));

		$this->assertFileEquals($fixture, $tmp);
	}

	public function testSanitizeContentsWrongType(): void
	{
		$fixture = static::tmp() . '/real.svg';
		$tmp     = static::tmp() . '/real.svg';
		copy($fixture, $tmp);

		$file = new File($tmp);
		$file->sanitizeContents('xml');

		$this->assertFileEquals(static::tmp() . '/real.sanitized.svg', $tmp);
	}

	public function testSha1(): void
	{
		$file = $this->createFile('test.js');
		$this->assertSame('25f2d6df4f2a30f29f6f80da1e95011044b0b8f7', $file->sha1());
	}

	public function testSha1MissingFile(): void
	{
		$file = $this->createFile('does-not-exist.txt');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('could not be hashed');

		$file->sha1();
	}

	public function testSize(): void
	{
		$file = $this->createFile('test.js');
		$this->assertSame(14, $file->size());
	}

	public function testToArray(): void
	{
		$file = $this->createFile('blank.pdf');
		$this->assertSame('blank.pdf', $file->toArray()['filename']);
		$this->assertSame('blank', $file->toArray()['name']);
		$this->assertSame('pdf', $file->toArray()['extension']);
		$this->assertFalse($file->toArray()['isResizable']);
		$this->assertSame($file->toArray(), $file->__debugInfo());
	}

	public function testToJson(): void
	{
		$file = $this->createFile();
		$this->assertIsString($json = $file->toJson());
		$this->assertSame('test.js', json_decode($json)->filename);
	}

	public function testToJsonInvalid(): void
	{
		$file = $this->createFile("invalid-\xB1\x31.txt");

		$this->expectException(JsonException::class);
		$file->toJson();
	}

	public function testToString(): void
	{
		$file = new File([
			'root' => static::tmp() . '/blank.pdf',
			'url'  => $expected = 'https://foo.bar/blank.pdf'
		]);

		$this->assertSame($expected, (string)$file);
		$this->assertSame($expected, $file->__toString());

		$file = new File([
			'root' => $expected = static::tmp() . '/blank.pdf'
		]);

		$this->assertSame($expected, (string)$file);
		$this->assertSame($expected, $file->__toString());

		$file = new File([]);

		$this->assertSame('', (string)$file);
		$this->assertSame('', $file->__toString());
	}

	public function testType(): void
	{
		$file = $this->createFile();
		$this->assertSame('code', $file->type());
	}

	public function testTypeUnknown(): void
	{
		$file = $this->createFile('test.kirby');
		$this->assertNull($file->type());
	}

	public function testValidateContentsMissingHandler(): void
	{
		$file = new File(static::tmp() . '/test.js');

		// lazy mode
		$file->validateContents(true);

		// default mode
		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('Missing handler for type: "js"');

		$file->validateContents();
	}

	public function testValidateContentsValid(): void
	{
		$file = new File(static::tmp() . '/real.svg');
		$this->assertNull($file->validateContents());
		$this->assertNull($file->validateContents(true));
		$this->assertNull($file->validateContents(false));
	}

	public function testValidateContentsWrongType(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The namespace "http://www.w3.org/2000/svg" is not allowed (around line 2)');

		$file = new File(static::tmp() . '/real.svg');
		$file->validateContents('xml');
	}

	public function testWrite(): void
	{
		$root = static::tmp() . '/test.txt';

		$file = new File($root);
		$this->assertFalse($file->exists());

		$file->write('test');
		$this->assertTrue($file->exists());
		$this->assertSame('test', file_get_contents($file->root()));
	}

	public function testWriteFail(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('could not be written');

		Functions::$mocks['file_put_contents'] = fn () => false;
		$file = new File(static::tmp() . '/test.txt');
		$file->write('test');
	}

	public function testWriteUnwritable(): void
	{
		$this->expectException(GlobalException::class);
		$this->expectExceptionMessage('is not writable');

		$file = new File(static::tmp() . '/unwritable.txt');
		$file->write('test');
		chmod($file->root(), 0o555);
		$file->write('kirby');
	}
}
