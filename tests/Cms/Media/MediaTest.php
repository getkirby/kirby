<?php

namespace Kirby\Cms;

use Darkroom\Exception\UnsupportedException;
use Exception;
use Kirby\Data\Data;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\Http\Response;

class MediaTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';

	public function testDequeue(): void
	{
		F::write($job = static::tmp() . '/media/a/.jobs/b.jpg.json', '{}');

		$this->assertTrue(Media::dequeue(static::tmp() . '/media/a/b.jpg'));
		$this->assertFileDoesNotExist($job);
	}

	public function testLinkNonExistingFile(): void
	{
		$this->assertFalse(Media::link($this->app->site(), 'hash', 'filename.jpg'));
	}

	public function testLinkPageFile(): void
	{
		F::write(static::tmp() . '/content/projects/test.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

		$file   = $this->app->file('projects/test.svg');
		$result = Media::link($this->app->page('projects'), $file->mediaHash(), $file->filename());

		$this->assertInstanceOf(Response::class, $result);
		$this->assertSame(200, $result->code());
		$this->assertSame('image/svg+xml', $result->type());
	}

	public function testLinkSiteFile(): void
	{
		F::write(static::tmp() . '/content/test.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

		$file   = $this->app->file('test.svg');
		$result = Media::link($this->app->site(), $file->mediaHash(), $file->filename());

		$this->assertInstanceOf(Response::class, $result);
		$this->assertSame(200, $result->code());
		$this->assertSame('image/svg+xml', $result->type());
	}

	public function testLinkWithInvalidHash(): void
	{
		F::write(static::tmp() . '/content/projects/test.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

		// with the correct media token
		$file   = $this->app->file('projects/test.svg');
		$result = Media::link($this->app->page('projects'), $file->mediaToken() . '-12345', $file->filename());

		$this->assertInstanceOf(Response::class, $result);
		$this->assertSame(307, $result->code());

		// with a completely invalid hash
		$file   = $this->app->file('projects/test.svg');
		$result = Media::link($this->app->page('projects'), 'abcde-12345', $file->filename());

		$this->assertFalse($result);
	}

	public function testLinkWithoutModel(): void
	{
		$this->assertFalse(Media::link(null, 'hash', 'filename.jpg'));
	}

	public function testPublish(): void
	{
		$site = new Site();

		F::write($src = static::tmp() . '/content/test.jpg', 'nice jpg');
		$file = new File([
			'kirby'    => $this->app,
			'parent'   => $site,
			'filename' => $filename = 'test.jpg'
		]);

		$oldToken  = crc32($filename);
		$newToken  = $file->mediaToken();
		$directory = static::tmp() . '/media/site';

		Dir::make($versionA1 = $directory . '/' . $oldToken . '-1234');
		Dir::make($versionA2 = $directory . '/' . $oldToken . '-5678');
		Dir::make($versionB1 = $directory . '/' . $newToken . '-1234');
		Dir::make($versionB2 = $directory . '/' . $newToken . '-5678');

		$this->assertTrue(Media::publish($file, $dest = $versionB2 . '/test.jpg'));

		// the file should be copied
		$this->assertDirectoryExists($versionB2);
		$this->assertFileExists($dest);

		// older versions should be removed
		$this->assertDirectoryDoesNotExist($versionA1);
		$this->assertDirectoryDoesNotExist($versionA2);
		$this->assertDirectoryDoesNotExist($versionB1);
	}

	public function testQueue(): void
	{
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		$file    = $this->app->file('test.jpg');
		$version = new FileVersion(original: $file, options: ['width' => 64]);
		$thumb   = $file->mediaDir() . '/' . $version->filename();
		$job     = $file->mediaDir() . '/.jobs/' . $version->filename() . '.json';

		$this->assertTrue(Media::queue($version));
		$this->assertSame([
			...$version->options(),
			'filename' => 'test.jpg'
		], Data::read($job));

		// a queued job stays as it is
		F::write($job, '{"filename":"test.jpg"}');
		$this->assertTrue(Media::queue($version));
		$this->assertSame(['filename' => 'test.jpg'], Data::read($job));

		// a made thumb needs no job
		F::remove($job);
		F::write($thumb, 'thumb');
		$this->assertTrue(Media::queue($version));
		$this->assertFileDoesNotExist($job);
	}

	public function testQueueWithoutJob(): void
	{
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		$file    = $this->app->file('test.jpg');
		$version = new FileVersion(original: $file, options: ['width' => 64]);

		// a file where the jobs folder belongs
		F::write($file->mediaDir() . '/.jobs', '');

		$this->assertFalse(Media::queue($version));
	}

	public function testThumb(): void
	{
		Dir::make(static::tmp() . '/content');

		// copy test image to content
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		// get file object
		$file  = $this->app->file('test.jpg');
		Dir::make($file->mediaDir());
		$this->assertInstanceOf(File::class, $file);

		// create job file
		$jobString = '{"width":64,"height":64,"quality":null,"crop":"center","filename":"test.jpg"}';
		F::write($file->mediaDir() . '/.jobs/' . $file->filename() . '.json', $jobString);

		// copy to media folder
		$file->asset()->copy($mediaRoot = $file->mediaRoot());

		$thumb = Media::thumb($file, $file->mediaHash(), $file->filename());
		$this->assertInstanceOf(Response::class, $thumb);
		$this->assertNotFalse($thumb->body());
		$this->assertSame(200, $thumb->code());
		$this->assertSame('image/jpeg', $thumb->type());

		$thumbInfo = getimagesize($mediaRoot);
		$this->assertSame(64, $thumbInfo[0]);
		$this->assertSame(64, $thumbInfo[1]);
	}

	public function testThumbStringModel(): void
	{
		Dir::make(static::tmp() . '/content');

		// copy test image to content
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		// get file object
		$file  = $this->app->file('test.jpg');
		Dir::make(static::tmp() . '/media/assets/content/' . $file->mediaHash());
		$this->assertInstanceOf(File::class, $file);

		// create job file
		$jobString = '{"width":64,"height":64,"quality":null,"crop":"center","filename":"test.jpg"}';
		F::write(static::tmp() . '/media/assets/content/' . $file->mediaHash() . '/.jobs/' . $file->filename() . '.json', $jobString);

		$thumb = Media::thumb('content', $file->mediaHash(), $file->filename());
		$this->assertInstanceOf(Response::class, $thumb);
		$this->assertNotFalse($thumb->body());
		$this->assertSame(200, $thumb->code());
		$this->assertSame('image/jpeg', $thumb->type());

		$thumbInfo = getimagesize(static::tmp() . '/media/assets/content/' . $file->mediaHash() . '/' . $file->filename());
		$this->assertSame(64, $thumbInfo[0]);
		$this->assertSame(64, $thumbInfo[1]);
	}

	public function testThumbWhenComponentFails(): void
	{
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		$app = $this->app->clone([
			'components' => [
				'thumb' => function (App $kirby, string $src, string $dst) {
					// a generator that writes in place
					F::write($dst, 'broken');
					throw new Exception('Generation failed');
				}
			]
		]);

		$file  = $app->file('test.jpg');
		$thumb = $file->mediaDir() . '/' . $file->filename();
		$job   = $file->mediaDir() . '/.jobs/' . $file->filename() . '.json';

		F::write($job, '{"width":64,"filename":"test.jpg"}');

		try {
			Media::thumb($file, $file->mediaHash(), $file->filename());
			$this->fail('The component did not throw');
		} catch (Exception $e) {
			$this->assertSame('Generation failed', $e->getMessage());
		}

		// no broken thumb, the job stays for the next request
		$this->assertFileDoesNotExist($thumb);
		$this->assertFileExists($job);
	}

	public function testThumbWhenGenerationFails(): void
	{
		Dir::make(static::tmp() . '/content');

		// copy test image to content
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		// get file object
		$site = $this->app->site();
		$file = $site->file('test.jpg');

		// make the image mysteriously disappear again
		F::remove(static::tmp() . '/content/test.jpg');

		// create a valid job file
		$jobString = '{"width":64,"height":64,"quality":null,"crop":"center","filename":"test.jpg"}';
		F::write($file->mediaDir() . '/.jobs/' . $file->filename() . '.json', $jobString);

		$this->expectException(UnsupportedException::class);
		// the message ends with the path of the image
		$this->expectExceptionMessageIsOrContains('Image without a readable size');

		Media::thumb($site, $file->mediaHash(), $file->filename());
	}

	public function testThumbWithComponent(): void
	{
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		$args = null;
		$app  = $this->app->clone([
			'components' => [
				'thumb' => function (App $kirby, string $src, string $dst, array $options) use (&$args) {
					$args = [$src, $dst, $options];
					F::copy($src, $dst);
					return $dst;
				}
			]
		]);

		$file = $app->file('test.jpg');
		$job  = $file->mediaDir() . '/.jobs/' . $file->filename() . '.json';

		F::write($job, '{"width":64,"filename":"test.jpg"}');

		$response = Media::thumb($file, $file->mediaHash(), $file->filename());

		$this->assertSame(200, $response->code());
		$this->assertSame([
			$file->root(),
			$file->mediaDir() . '/' . $file->filename(),
			['width' => 64]
		], $args);
		$this->assertFileDoesNotExist($job);
	}

	public function testThumbWithExistingJobFile(): void
	{
		Dir::make(static::tmp() . '/content');

		// copy test image to content
		F::copy(
			static::FIXTURES . '/files/test.jpg',
			static::tmp() . '/content/test.jpg'
		);

		// get file object
		$file = $this->app->file('test.jpg');
		$this->assertInstanceOf(File::class, $file);

		// create job file with specific marker before calling thumb()
		$dir = $file->mediaDir() . '/.jobs';
		$job = $dir . '/test-64x64-crop.jpg.json';
		$payload = '{"width":64,"height":64,"crop":"center","filename":"test.jpg","custom":"marker"}';

		Dir::make($dir);
		F::write($job, $payload);

		// call thumb() which triggers file::version component
		$file->thumb(['width' => 64, 'height' => 64, 'crop' => 'center']);

		// job file should not have been overwritten
		$this->assertFileExists($job);
		$this->assertSame($payload, F::read($job));
	}

	public function testThumbWithIncompleteJobFile(): void
	{
		Dir::make(static::tmp() . '/content');

		// copy test image to content
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		// get file object
		$file = $this->app->file('test.jpg');

		// create an empty job file
		F::write($file->mediaDir() . '/.jobs/' . $file->filename() . '.json', '{}');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Incomplete thumbnail configuration');

		$thumb = Media::thumb($file, $file->mediaHash(), $file->filename());
		$this->assertFalse($thumb);
	}

	public function testThumbWithoutJobsFile(): void
	{
		Dir::make(static::tmp() . '/content');

		// copy test image to content
		F::copy(static::FIXTURES . '/files/test.jpg', static::tmp() . '/content/test.jpg');

		// get file object
		$file = $this->app->file('test.jpg');

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessageIs('The thumbnail configuration could not be found');

		// invalid with no job file
		$thumb = Media::thumb($file, $file->mediaHash(), $file->filename());
		$this->assertFalse($thumb);
	}

	public function testThumbWithTraversalFilename(): void
	{
		$hash = 'test-1234';
		$root = static::tmp() . '/media/assets/content/' . $hash;
		Dir::make($jobs = $root . '/.jobs');

		// a valid JSON file outside the media root
		// that an unguarded `$job` path would resolve
		//  to and read as configuration
		$traversal = '../../../../../evil';
		F::write($jobs . '/' . $traversal . '.json', '{"x":1}');

		// confirm the marker really escaped the media root
		$outside = realpath($jobs . '/' . $traversal . '.json');
		$this->assertIsString($outside);
		$this->assertFalse(str_starts_with($outside, realpath(static::tmp()) . '/media/'));

		// the traversal filename must be rejected
		// before it is appended to the job/thumb path,
		// so it never reaches `$outside`
		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessageIs('The thumbnail configuration could not be found');

		Media::thumb('content', $hash, $traversal);
	}

	public function testUnpublish(): void
	{
		$page = new Page([
			'slug' => 'test'
		]);

		F::write($src = static::tmp() . '/content/test.jpg', 'nice jpg');
		$file = new File([
			'kirby'    => $this->app,
			'parent'   => $page,
			'filename' => $filename = 'test.jpg'
		]);

		$oldToken  = crc32($filename);
		$newToken  = $file->mediaToken();
		$directory = static::tmp() . '/media/site';

		Dir::make($versionA1 = $directory . '/' . $oldToken . '-1234');
		Dir::make($versionA2 = $directory . '/' . $oldToken . '-5678');
		Dir::make($versionB1 = $directory . '/' . $newToken . '-1234');
		Dir::make($versionB2 = $directory . '/' . $newToken . '-5678');

		$this->assertDirectoryExists($versionA1);
		$this->assertDirectoryExists($versionA2);
		$this->assertDirectoryExists($versionB1);
		$this->assertDirectoryExists($versionB2);

		Media::unpublish($directory, $file);

		$this->assertDirectoryDoesNotExist($versionA1);
		$this->assertDirectoryDoesNotExist($versionA2);
		$this->assertDirectoryDoesNotExist($versionB1);
		$this->assertDirectoryDoesNotExist($versionB2);
	}

	public function testUnpublishAndIgnore(): void
	{
		$page = new Page([
			'slug' => 'test'
		]);

		F::write($src = static::tmp() . '/content/test.jpg', 'nice jpg');
		$file = new File([
			'kirby'    => $this->app,
			'parent'   => $page,
			'filename' => $filename = 'test.jpg'
		]);

		$oldToken  = crc32($filename);
		$newToken  = $file->mediaToken();
		$directory = static::tmp() . '/media/site';

		Dir::make($versionA1 = $directory . '/' . $oldToken . '-1234');
		Dir::make($versionA2 = $directory . '/' . $oldToken . '-5678');
		Dir::make($versionB1 = $directory . '/' . $newToken . '-1234');
		Dir::make($versionB2 = $directory . '/' . $newToken . '-5678');

		$this->assertDirectoryExists($versionA1);
		$this->assertDirectoryExists($versionA2);
		$this->assertDirectoryExists($versionB1);
		$this->assertDirectoryExists($versionB2);

		Media::unpublish($directory, $file, $versionB1);

		$this->assertDirectoryExists($versionB1);
		$this->assertDirectoryDoesNotExist($versionA1);
		$this->assertDirectoryDoesNotExist($versionA2);
		$this->assertDirectoryDoesNotExist($versionB2);
	}

	public function testUnpublishNonExistingDirectory(): void
	{
		$directory = static::tmp() . '/does-not-exist';

		$page = new Page([
			'slug' => 'test'
		]);

		$file = new File([
			'kirby'    => $this->app,
			'parent'   => $page,
			'filename' => 'does-not-exist.jpg'
		]);

		$this->assertTrue(Media::unpublish($directory, $file));
	}
}
