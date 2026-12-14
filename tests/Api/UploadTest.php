<?php

namespace Kirby\Api;

use Closure;
use Exception;
use Kirby\Cms\App;
use Kirby\Exception\DuplicateException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\TestCase;
use Kirby\Tests\IniStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Upload::class)]
class UploadTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Api.Upload';

	protected function setUp(): void
	{
		Dir::make(static::TMP);

		$this->app = new App([
			'roots' => [
				'index' => static::TMP
			],
		]);

		$this->app->impersonate('kirby');
	}

	protected function tearDown(): void
	{
		IniStore::$data = [];
		unset($_SERVER['HTTP_CF_CONNECTING_IP']);
		Dir::remove(static::TMP);
		App::destroy();
	}

	protected function api(array $props = []): Api
	{
		return new Api($props);
	}

	protected function completeChunkedUpload(
		string $id,
		string $filename,
		string $first,
		string $second
	): string|null {
		$total = strlen($first . $second);

		$source = static::TMP . '/' . $id . '-chunk';
		F::write($source, $first);
		$this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => $total,
					'Upload-Offset' => 0,
					'Upload-Id'     => $id
				]
			]
		])->processChunk($source, $filename);

		$source = static::TMP . '/' . $id . '-chunk';
		F::write($source, $second);
		return $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => $total,
					'Upload-Offset' => strlen($first),
					'Upload-Id'     => $id
				]
			]
		])->processChunk($source, $filename);
	}

	/**
	 * Upload that moves the file like `move_uploaded_file()`,
	 * so the source path changes (unlike in debug mode)
	 */
	protected function mover(array $api = []): Upload
	{
		return new readonly class (api: $this->api($api)) extends Upload {
			public function source(string $source, string $filename): string
			{
				$target = dirname($source) . '/' . uniqid() . '.' . $filename;
				rename($source, $target);
				return $target;
			}
		};
	}

	public function testChunkId(): void
	{
		$this->assertSame('abcd', Upload::chunkId('abcd'));
		$this->assertSame('abcd', Upload::chunkId('ab/cd'));
		$this->assertSame('abcd', Upload::chunkId('../../ab/cd'));
		$this->assertSame('abcd', Upload::chunkId('a-b/../cd.'));
	}

	public function testChunkIdInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Chunk ID must at least be 3 characters long');
		Upload::chunkId('a-b-');
	}

	public function testChunkSize(): void
	{
		IniStore::$data['upload_max_filesize'] = '10M';
		IniStore::$data['post_max_size']       = '20M';

		$this->assertSame(
			(int)floor(10 * 1024 * 1024 * 0.95),
			Upload::chunkSize()
		);

		// with CloudFlare
		IniStore::$data['upload_max_filesize'] = '200M';
		IniStore::$data['post_max_size']       = '200M';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '1.1.1.1';

		$this->assertSame(
			(int)floor(100 * 1024 * 1024 * 0.95),
			Upload::chunkSize()
		);
	}

	public function testChunkSizeWithUnlimitedPostMaxSize(): void
	{
		IniStore::$data['upload_max_filesize'] = '10M';
		IniStore::$data['post_max_size']       = '0';

		$this->assertSame(
			(int)floor(10 * 1024 * 1024 * 0.95),
			Upload::chunkSize()
		);
	}

	public function testCleanTmpDir(): void
	{
		$dir = static::TMP . '/site/cache/.uploads';
		F::write($a = $dir . '/abcd-a.md', '');
		F::write($b = $dir . '/efgh-b.md', '');
		touch($b, time() - 86400 - 1);

		$this->assertDirectoryExists($dir);
		$this->assertFileExists($a);
		$this->assertFileExists($b);

		Upload::cleanTmpDir();

		$this->assertDirectoryExists($dir);
		$this->assertFileExists($a);
		$this->assertFileDoesNotExist($b);

		touch($a, time() - 86400 - 1);

		Upload::cleanTmpDir();

		$this->assertDirectoryDoesNotExist($dir);
		$this->assertFileDoesNotExist($a);
		$this->assertFileDoesNotExist($b);
	}

	public function testCleanTmpDirLiteralAsterisk(): void
	{
		$dir = static::TMP . '/site/cache/.uploads';
		F::write($a = $dir . '/abcd-a*.md', '');
		F::write($b = $dir . '/abcd-a (1).md', '');
		touch($a, time() - 86400 - 1);

		Upload::cleanTmpDir();

		$this->assertFileDoesNotExist($a);
		$this->assertFileExists($b);
	}

	public function testError(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No file was uploaded');
		Upload::error(UPLOAD_ERR_NO_FILE);
	}

	public function testErrorUnknown(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The file could not be uploaded');
		Upload::error(999);
	}

	public function testFilename(): void
	{
		$this->assertSame('foo.md', Upload::filename(['name' => 'foo.md']));
		$this->assertSame('foo.jpg', Upload::filename([
			'tmp_name' => 'foo.jpg',
			'name'     => 'foo.tmp'
		]));
	}

	public function testProcessChunkCompletesToUniquePath(): void
	{
		// two uploads that share a filename under different upload ids must
		// not converge on the same final path; otherwise a second upload can
		// rename its own bytes over the file a first upload already validated
		// and is about to move (TOCTOU: stored file != validated file)
		$completeA = $this->completeChunkedUpload('aaaa', 'x.svg', 'aaa', 'AAA');
		$completeB = $this->completeChunkedUpload('bbbb', 'x.svg', 'bbb', 'BBB');

		$this->assertNotSame($completeA, $completeB);
	}

	public function testProcessChunkFilenameNoDirectoryTraversal(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$dir = static::TMP . '/site/cache/.uploads';
		$this->assertNull($upload->processChunk($source, '../../test.md'));
		$this->assertFileDoesNotExist($dir . '/test.md');
		$this->assertFileExists($dir . '/abcd-test.md');
	}

	public function testProcessChunkFirstChunkFullLength(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');
		$size   = F::size($source);
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => $size,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		// a first chunk that already completes the file is used
		// directly and never buffered in the tmp upload directory
		$this->assertSame(
			$source,
			$upload->processChunk($source, basename($source))
		);
		$this->assertFileExists($source);
		$this->assertFileDoesNotExist(static::TMP . '/site/cache/.uploads/test.md');
		$this->assertFileDoesNotExist(static::TMP . '/site/cache/.uploads/abcd-test.md');
	}

	public function testProcessChunkFirstChunkPartialLength(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$dir = static::TMP . '/site/cache/.uploads';
		$this->assertNull($upload->processChunk($source, basename($source)));
		$this->assertFileDoesNotExist($dir . '/test.md');
		$this->assertFileExists($dir . '/abcd-test.md');
		$this->assertSame('abcdef', F::read($dir . '/abcd-test.md'));
		$this->assertFileDoesNotExist($source);
	}

	public function testProcessChunkIdRemoveUnallowedCharacters(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => '../a/b!!cd'
				]
			]
		]);

		$dir = static::TMP . '/site/cache/.uploads';
		$this->assertNull($upload->processChunk($source, basename($source)));
		$this->assertFileDoesNotExist($dir . '/test.md');
		$this->assertFileExists($dir . '/abcd-test.md');
	}

	public function testProcessChunkSuccesfulAll(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abc');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 6,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->assertNull($upload->processChunk($source, basename($source)));

		$source = static::TMP . '/test.md';
		F::write($source, 'def');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 6,
					'Upload-Offset' => 3,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$dir  = static::TMP . '/site/cache/.uploads';
		$file = $upload->processChunk($source, 'test.md');

		// the completed file keeps a unique component in its tmp path, so it
		// cannot be clobbered by another upload of the same filename
		$this->assertMatchesRegularExpression('!^' . preg_quote($dir, '!') . '/[^/]+\-test\.md$!', $file);
		$this->assertFileExists($file);
		$this->assertFileDoesNotExist($dir . '/abcd-test.md');
		$this->assertSame('abcdef', F::read($file));
		$this->assertFileDoesNotExist($source);
	}

	public function testProcessError(): void
	{
		$upload = $this->upload([
			'requestMethod' => 'POST',
			'requestData' => [
				'files' => [
					[
						'name'     => 'test.txt',
						'tmp_name' => static::TMP . '/abc',
						'size'     => 123,
						'error'    => UPLOAD_ERR_PARTIAL
					]
				]
			]
		], true, true);

		// move_uploaded_file error
		$data = $upload->process(function ($source) {
		});

		$this->assertSame([
			'status'  => 'error',
			'message' => 'The uploaded file was only partially uploaded'
		], $data);
	}

	public function testProcessException(): void
	{
		$upload = $this->upload([
			'requestMethod' => 'POST',
			'requestData' => [
				'files' => [
					[
						'name'     => 'test.txt',
						'tmp_name' => $tmp = static::TMP . '/abc',
						'size'     => 123,
						'error'    => 0
					]
				]
			]
		]);

		$this->assertFalse(F::exists($tmp));
		touch($tmp);
		$this->assertTrue(F::exists($tmp));

		// move_uploaded_file error
		$data = $upload->process(function ($source) {
			// empty closure
		});

		$this->assertSame([
			'status'  => 'error',
			'message' => 'The uploaded file could not be moved'
		], $data);
		$this->assertFalse(F::exists($tmp));
	}

	public function testProcessMultiple(): void
	{
		$upload = $this->upload([
			'requestMethod' => 'POST',
			'requestData' => [
				'files' => [
					[
						'name'     => 'foo.txt',
						'tmp_name' => static::TMP . '/foo',
						'size'     => 123,
						'error'    => 0
					],
					[
						'name'     => 'bar.txt',
						'tmp_name' => static::TMP . '/bar',
						'size'     => 123,
						'error'    => 0
					],
					[
						'name'     => 'invalid.txt',
					]
				]
			]
		], false, true);

		$data = $upload->process(function ($source, $filename) {
			return [
				'filename' => $filename
			];
		});

		$this->assertSame([
			'status' => 'ok',
			'data' => [
				'foo.txt' => ['filename' => 'foo.txt'],
				'bar.txt' => ['filename' => 'bar.txt'],
			]
		], $data);
	}

	public function testProcessRemovesSourceOnError(): void
	{
		F::write($tmp = static::TMP . '/abc', 'test');

		$upload = $this->mover([
			'requestMethod' => 'POST',
			'requestData' => [
				'files' => [
					[
						'name'     => 'test.txt',
						'tmp_name' => $tmp,
						'size'     => 4,
						'error'    => 0
					]
				]
			]
		]);

		$data = $upload->process(function ($source) {
			throw new Exception('Rejected');
		});

		$this->assertSame([
			'status'  => 'error',
			'message' => 'Rejected'
		], $data);
		$this->assertSame([], Dir::files(static::TMP));
	}

	public function testProcessRemovesUnusedSource(): void
	{
		F::write($tmp = static::TMP . '/abc', 'test');

		$upload = $this->mover([
			'requestMethod' => 'POST',
			'requestData' => [
				'files' => [
					[
						'name'     => 'test.txt',
						'tmp_name' => $tmp,
						'size'     => 4,
						'error'    => 0
					]
				]
			]
		]);

		// the callback copies the source instead of moving it
		$data = $upload->process(function ($source, $filename) {
			F::copy($source, static::TMP . '/copy/' . $filename);
			return ['filename' => $filename];
		});

		$this->assertSame([
			'status' => 'ok',
			'data'   => ['filename' => 'test.txt']
		], $data);
		$this->assertSame([], Dir::files(static::TMP));
		$this->assertSame('test', F::read(static::TMP . '/copy/test.txt'));
	}

	public function testProcessSingle(): void
	{
		$upload = $this->upload([
			'requestMethod' => 'POST',
			'requestData' => [
				'files' => [
					[
						'name'     => 'test.txt',
						'tmp_name' => static::TMP . '/abc',
						'size'     => 123,
						'error'    => 0
					]
				]
			]
		], true, true);

		$phpunit = $this;
		$uploads = [];
		$data = $upload->process(function ($source, $filename) use ($phpunit, &$uploads) {
			// can't test souce path with dynamic uniqid
			// $phpunit->assertSame('uniqid.test.txt', $source);
			$phpunit->assertSame('test.txt', $filename);

			return $uploads = [
				'filename' => $filename
			];
		});

		$this->assertSame([
			'status' => 'ok',
			'data' => $uploads
		], $data);
	}

	public function testProcessWithChunk(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');

		$upload = $this->upload([
			'requestMethod' => 'POST',
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				],
				'files' => [
					[
						'name'     => 'test.md',
						'tmp_name' => $source,
						'size'     => F::size($source),
						'error'    => 0
					]
				]
			]
		], false, true);

		$dir = static::TMP . '/site/cache/.uploads';
		$this->assertSame([
			'status' => 'ok',
			'data'   => null
		], $upload->process(function () {
		}));
		$this->assertFileDoesNotExist($dir . '/test.md');
		$this->assertFileExists($dir . '/abcd-test.md');
	}

	public function testProcessWithChunkPreflightDenied(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');

		$upload = $this->upload(
			api: [
				'requestMethod' => 'POST',
				'requestData' => [
					'headers' => [
						'Upload-Length' => 3000,
						'Upload-Offset' => 0,
						'Upload-Id'     => 'abcd'
					],
					'files' => [
						[
							'name'     => 'test.md',
							'tmp_name' => $source,
							'size'     => F::size($source),
							'error'    => 0
						]
					]
				]
			],
			single: false,
			debug: true,
			preflight: function () {
				throw new PermissionException(message: 'The file cannot be created');
			}
		);

		$dir = static::TMP . '/site/cache/.uploads';

		// the preflight denial must abort before any chunk
		// bytes are written to the cache dir
		$response = $upload->process(function () {
		});

		$this->assertSame([
			'status'  => 'error',
			'message' => 'The file cannot be created'
		], $response);

		$this->assertFileDoesNotExist($dir . '/abcd-test.md');
	}

	public function testProcessWithChunkRejected(): void
	{
		$upload = function (int $offset, string $content) {
			F::write($tmp = static::TMP . '/chunk', $content);

			return $this->mover([
				'requestMethod' => 'POST',
				'requestData' => [
					'headers' => [
						'Upload-Length' => 6,
						'Upload-Offset' => $offset,
						'Upload-Id'     => 'abcd'
					],
					'files' => [
						[
							'name'     => 'test.md',
							'tmp_name' => $tmp,
							'size'     => 3,
							'error'    => 0
						]
					]
				]
			])->process(function () {
				throw new Exception('Rejected');
			});
		};

		$dir = static::TMP . '/site/cache/.uploads';

		$this->assertSame(['status' => 'ok', 'data' => null], $upload(0, 'abc'));
		$this->assertSame([], Dir::files(static::TMP));

		// the callback rejects the completed file
		$this->assertSame(['status' => 'error', 'message' => 'Rejected'], $upload(3, 'def'));
		$this->assertSame([], Dir::files(static::TMP));
		$this->assertSame([], Dir::files($dir));
	}

	public function testResponse(): void
	{
		// nothing
		$response = Upload::response([], []);
		$this->assertSame('ok', $response['status']);
		$this->assertNull($response['data']);

		// 1 upload
		$response = Upload::response(['foo'], []);
		$this->assertSame('ok', $response['status']);
		$this->assertSame('foo', $response['data']);

		// 2 uploads
		$response = Upload::response($expected = ['foo', 'bar'], []);
		$this->assertSame('ok', $response['status']);
		$this->assertSame($expected, $response['data']);

		// error without uploads
		$response = Upload::response([], ['err']);
		$this->assertSame('error', $response['status']);
		$this->assertSame('err', $response['message']);

		// error with 1 upload
		$response = Upload::response(['foo'], $expected = ['quz']);
		$this->assertSame('error', $response['status']);
		$this->assertSame($expected, $response['errors']);

		// error with 2 uploads
		$response = Upload::response(['foo', 'bar'], $expected = ['quz']);
		$this->assertSame('error', $response['status']);
		$this->assertSame($expected, $response['errors']);
	}

	public function testValidateChunkDuplicate(): void
	{
		$source = static::TMP . '/test.md';
		F::write($source, 'abcdef');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->assertNull($upload->processChunk($source, basename($source)));
		$this->expectException(DuplicateException::class);
		$this->expectExceptionMessage('A tmp file upload with the same filename and upload id already exists: abcd-test.md');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkInvalidExtension(): void
	{
		$source = static::TMP . '/a.php';
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('You are not allowed to upload PHP files');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkSubsequentInvalidOffset(): void
	{
		$source = static::TMP . '/a.md';
		F::write($source, 'abcdef');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->assertNull($upload->processChunk($source, basename($source)));

		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 1500,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Chunk offset 1500 does not match the existing tmp upload file size of 6');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkSubsequentNoFirst(): void
	{
		$source = static::TMP . '/a.md';
		F::write($source, 'abcdef');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 3000,
					'Upload-Offset' => 10,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('Chunk offset 10 for non-existing tmp file: abcd-a.md');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkTemplateMustNotChangeBetweenChunks(): void
	{
		$this->app->clone([
			'blueprints' => [
				'files/small' => [
					'name'   => 'small',
					'accept' => ['maxsize' => 5]
				],
				'files/large' => [
					'name'   => 'large',
					'accept' => ['maxsize' => 500]
				]
			]
		]);

		// the upload is established with the restrictive `small` template
		F::write($source = static::TMP . '/test.md', 'abc');

		$upload = $this->upload([
			'requestData' => [
				'body'    => ['template' => 'small'],
				'headers' => [
					'Upload-Length' => 5,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->assertNull($upload->processChunk($source, basename($source)));

		// a later chunk must not escape the `small` maxsize by switching
		// to the more permissive `large` template mid-upload
		F::write($source = static::TMP . '/test.md', 'defghijkl');

		$upload = $this->upload([
			'requestData' => [
				'body'    => ['template' => 'large'],
				'headers' => [
					'Upload-Length' => 12,
					'Upload-Offset' => 3,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The file template and upload length must not change between chunks');

		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkTemplatePriority(): void
	{
		$source = static::TMP . '/a.md';
		$this->app->clone([
			'blueprints' => [
				'files/large' => [
					'name'   => 'large',
					'accept' => ['maxsize' => 200]
				],
				'files/small' => [
					'name'   => 'small',
					'accept' => ['maxsize' => 100]
				]
			]
		]);
		$upload = $this->upload([
			'requestData' => [
				'body' => [
					'template' => 'large'
				],
				'headers' => [
					'Upload-Length' => 120,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		], template: 'small');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.file.maxsize');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkTooLargeCurrentChunk(): void
	{
		$dir    = static::TMP . '/site/cache/.uploads';
		$source = static::TMP . '/a.md';
		F::write($dir . '/abcd-a.md', 'abcdef');
		F::write($source, 'ghijkl');

		$app    = $this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'accept' => ['maxsize' => 10]
				]
			]
		]);
		$upload = $this->upload([
			'requestData' => [
				'body' => [
					'template' => 'test'
				],
				'headers' => [
					'Upload-Length' => 10,
					'Upload-Offset' => 6,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.file.maxsize');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkTooLargeTotal(): void
	{
		$source = static::TMP . '/a.md';
		$app    = $this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'accept' => ['maxsize' => 100]
				]
			]
		]);
		$upload = $this->upload([
			'requestData' => [
				'body' => [
					'template' => 'test'
				],
				'headers' => [
					'Upload-Length' => 120,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.file.maxsize');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkTotalMustNotChangeBetweenChunks(): void
	{
		// first chunk announces a total length of 6
		$source = static::TMP . '/test.md';
		F::write($source, 'abc');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 6,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		]);
		$this->assertNull($upload->processChunk($source, basename($source)));

		// a later chunk must not change the announced total length
		$source = static::TMP . '/test.md';
		F::write($source, 'def');
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 9,
					'Upload-Offset' => 3,
					'Upload-Id'     => 'abcd'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The file template and upload length must not change between chunks');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateChunkWithCustomTemplate(): void
	{
		$source = static::TMP . '/a.md';
		F::write($source, 'abcdef');

		$this->app->clone([
			'blueprints' => [
				'files/default' => [
					'name'   => 'default',
					'accept' => ['maxsize' => 100]
				],
				'files/custom' => [
					'name'   => 'custom',
					'accept' => ['maxsize' => 200]
				]
			]
		]);
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 120,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		], template: 'custom');

		$this->assertNull($upload->processChunk($source, basename($source)));
	}

	public function testValidateChunkWithTemplate(): void
	{
		$source = static::TMP . '/a.md';
		$this->app->clone([
			'blueprints' => [
				'files/test' => [
					'name'   => 'test',
					'accept' => ['maxsize' => 100]
				]
			]
		]);
		$upload = $this->upload([
			'requestData' => [
				'headers' => [
					'Upload-Length' => 120,
					'Upload-Offset' => 0,
					'Upload-Id'     => 'abcd'
				]
			]
		], template: 'test');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.file.maxsize');
		$upload->processChunk($source, basename($source));
	}

	public function testValidateFilesEmpty(): void
	{
		IniStore::$data['upload_max_filesize'] = '10M';
		IniStore::$data['post_max_size']       = '20M';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No files were uploaded');

		$upload = $this->upload();
		$upload->process(function () {
		});
	}

	public function testValidateFilesEmptyWithUnlimitedPostMaxSize(): void
	{
		IniStore::$data['upload_max_filesize'] = '10M';
		IniStore::$data['post_max_size']       = '0';

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No files were uploaded');

		$upload = $this->upload();
		$upload->process(function () {
		});
	}

	protected function upload(
		array $api = [],
		bool $single = true,
		bool $debug = false,
		string|null $template = null,
		Closure|null $preflight = null
	): Upload {
		return new Upload(
			api:       $this->api($api),
			single:    $single,
			debug:     $debug,
			template:  $template,
			preflight: $preflight
		);
	}
}
