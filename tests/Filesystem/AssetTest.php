<?php

namespace Kirby\Filesystem;

use Kirby\Cms\App;
use Kirby\Exception\BadMethodCallException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Asset::class)]
class AssetTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'urls' => [
				'index' => 'https://getkirby.com'
			],
			'assetMethods' => [
				'test' => fn () => 'asset method'
			]
		]);
	}

	protected function createAsset($file = 'images/logo.svg'): Asset
	{
		return new Asset($file);
	}

	public function testCall(): void
	{
		$asset = $this->createAsset($file = 'images/logo.svg');

		// property access
		$this->assertSame('images', $asset->path());

		// asset method
		$this->assertSame('image/svg+xml', $asset->mime());

		// custom method
		$this->assertSame('asset method', $asset->test());

		// invalid
		$this->expectException(BadMethodCallException::class);
		$this->expectExceptionMessageIs('The method: "foo" does not exist');
		$asset->foo();
	}

	public function testConstruct(): void
	{
		$asset = $this->createAsset($file = 'images/logo.svg');

		$this->assertSame('/dev/null/' . $file, $asset->root());
		$this->assertSame('/dev/null/' . $file, $asset->id());
		$this->assertSame('https://getkirby.com/' . $file, $asset->url());
		$this->assertInstanceOf(File::class, $asset);
		$this->assertSame('images', $asset->path());

		$this->app->clone([
			'urls' => [
				'index' => '/'
			]
		]);

		$asset = $this->createAsset($file = 'images/logo.svg');

		$this->assertSame('/dev/null/' . $file, $asset->root());
		$this->assertSame('/dev/null/' . $file, $asset->id());
		$this->assertSame('/' . $file, $asset->url());
		$this->assertSame('images', $asset->path());
	}

	public function testConstructPathTraversal(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Received unexpected asset path');

		$this->createAsset('images/../../logo.svg');
	}

	public function testConstructPathTraversalWindows(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Received unexpected asset path');

		$this->createAsset('images\..\..\logo.svg');
	}

	public function testMedia(): void
	{
		$asset = $this->createAsset();

		$mediaHash = crc32('logo.svg') . '-';
		$mediaPath = 'assets/images/' . $mediaHash . '/logo.svg';
		$mediaRoot = $this->app->root('media') . '/' . $mediaPath;
		$mediaDir  = dirname($mediaRoot);
		$mediaUrl  = $this->app->url('media') . '/' . $mediaPath;

		$this->assertSame($mediaDir, $asset->mediaDir());
		$this->assertSame($mediaHash, $asset->mediaHash());
		$this->assertSame($mediaPath, $asset->mediaPath());
		$this->assertSame($mediaRoot, $asset->mediaRoot());
		$this->assertSame($mediaUrl, $asset->mediaUrl());

		$this->assertSame(dirname($mediaPath) . '/test.jpg', $asset->mediaPath('test.jpg'));
		$this->assertSame($mediaDir . '/test.jpg', $asset->mediaRoot('test.jpg'));
		$this->assertSame(dirname($mediaUrl) . '/test.jpg', $asset->mediaUrl('test.jpg'));
	}

	public function testNonExistingMethod(): void
	{
		$asset = $this->createAsset();
		$this->expectException(BadMethodCallException::class);
		$this->expectExceptionMessageIs('The method: "nonexists" does not exist');
		$asset->nonexists();
	}

	public function testToString(): void
	{
		$asset = $this->createAsset();
		$this->assertSame('<img alt="" src="https://getkirby.com/images/logo.svg">', $asset->__toString());
	}

	public function testVersionedUrl(): void
	{
		$this->app = $this->app->clone([
			'roots' => ['index' => __DIR__ . '/fixtures']
		]);

		$asset = $this->createAsset('files/test.js');
		$this->assertSame(
			'https://getkirby.com/files/test.js?' . filemtime($asset->root()),
			$asset->versionedUrl()
		);
	}

	public function testVersionedUrlWithMissingFile(): void
	{
		$asset = $this->createAsset();
		$this->assertSame('https://getkirby.com/images/logo.svg', $asset->versionedUrl());
	}
}
