<?php

namespace Kirby\Filesystem;

use Kirby\Cms\App;
use Kirby\Exception\Exception;
use Kirby\Exception\LogicException;
use Kirby\Image\Dimensions;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(File::class)]
class FileImageTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/../Image/fixtures';

	protected function createImage($file = 'cat.jpg')
	{
		return new File(
			root: static::FIXTURES . '/image/' . $file,
			url:  'https://foo.bar/' . $file
		);
	}

	public function testDimensions(): void
	{
		// jpg
		$file = $this->createImage();
		$this->assertEquals(new Dimensions(500, 500), $file->dimensions());

		// svg with width and height
		$file = $this->createImage('square.svg');
		$this->assertEquals(new Dimensions(100, 100), $file->dimensions());

		// svg with viewBox
		$file = $this->createImage('circle.svg');
		$this->assertEquals(new Dimensions(50, 50), $file->dimensions());

		// cached object
		$this->assertSame($file->dimensions(), $file->dimensions());

		// svg with a width beyond the int range
		$file = new File(root: static::FIXTURES . '/dimensions/circle-huge.svg');
		$this->assertEquals(new Dimensions(0, 10), $file->dimensions());

		// webp
		$file = $this->createImage('valley.webp');
		$this->assertEquals(new Dimensions(550, 368), $file->dimensions());

		// a format only PHP's `getimagesize()` reads
		$file = $this->createImage('test.bmp');
		$this->assertEquals(new Dimensions(12, 8), $file->dimensions());

		// non-image file
		$file = $this->createImage('blank.pdf');
		$this->assertNull($file->dimensions());
		$this->assertNull($file->width());
		$this->assertNull($file->height());
		$this->assertFalse($file->isSquare());

		// cached object
		$file = $this->createImage();
		$this->assertSame($file->dimensions(), $file->dimensions());
	}

	public function testDimensionsReadsTypeFromImageHeader(): void
	{
		$file = new class (root: static::FIXTURES . '/image/cat.jpg') extends File {
			public int $mimeCalls = 0;

			public function mime(): string|null
			{
				$this->mimeCalls++;
				return parent::mime();
			}
		};

		$this->assertSame(500, $file->dimensions()->width());
		$this->assertSame(500, $file->dimensions()->height());
		$this->assertSame(0, $file->mimeCalls);
	}

	public function testDimensionsWithInvalidGif(): void
	{
		$file = $this->createImage('invalid.gif');

		$this->assertSame(0, $file->dimensions()->width());
		$this->assertSame(0, $file->dimensions()->height());
		$this->assertFalse($file->isResizable());
	}

	public function testDimensionsWithInvalidPngChunk(): void
	{
		$file = $this->createImage('invalid-chunk.png');

		$this->assertSame(0, $file->dimensions()->width());
		$this->assertSame(0, $file->dimensions()->height());
		$this->assertFalse($file->isResizable());
	}

	public function testDimensionsWithMissingFile(): void
	{
		$file = $this->createImage('does-not-exist.jpg');

		$this->assertSame(0, $file->dimensions()->width());
		$this->assertSame(0, $file->dimensions()->height());
		$this->assertFalse($file->isResizable());
	}

	public function testDimensionsWithOrientation(): void
	{
		$file = new File(root: static::FIXTURES . '/orientation/Landscape_1.jpg');
		$this->assertEquals(new Dimensions(1800, 1200), $file->dimensions());

		// stored portrait, displayed landscape
		$file = new File(root: static::FIXTURES . '/orientation/Landscape_6.jpg');
		$this->assertEquals(new Dimensions(1800, 1200), $file->dimensions());
	}

	public function testHeight(): void
	{
		$file = $this->createImage();
		$this->assertSame(500, $file->height());
	}

	public function testHtml(): void
	{
		$file = $this->createImage();
		$this->assertSame('<img alt="" src="https://foo.bar/cat.jpg">', $file->html());
	}

	public function testHtmlWithoutUrl(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessageIs('Calling File::html() for an image requires that the URL property is not null');
		$file = new File(root: static::FIXTURES . '/image/cat.jpg');
		$file->html();
	}

	public function testIsLandscape(): void
	{
		$file = $this->createImage();
		$this->assertFalse($file->isLandscape());
	}

	public function testIsPortrait(): void
	{
		$file = $this->createImage();
		$this->assertFalse($file->isPortrait());
	}

	public function testIsResizable(): void
	{
		$file = $this->createImage();
		$this->assertTrue($file->isResizable());

		$file = $this->createImage('test.heic');
		$this->assertFalse($file->isResizable());
	}

	public function testIsResizableAboveLimit(): void
	{
		new App(['options' => ['thumbs' => ['limit' => 1000]]]);

		$this->assertFalse($this->createImage()->isResizable());

		App::destroy();
	}

	public function testIsResizableWithInvalidImage(): void
	{
		$file = $this->createImage('invalid.jpg');
		$this->assertFalse($file->isResizable());
	}

	public function testIsResizableWithoutImage(): void
	{
		$this->assertFalse($this->createImage('blank.pdf')->isResizable());
		$this->assertFalse($this->createImage('square.svg')->isResizable());
	}

	public function testIsSquare(): void
	{
		$file = $this->createImage();
		$this->assertTrue($file->isSquare());
	}

	public function testIsViewable(): void
	{
		$file = $this->createImage();
		$this->assertTrue($file->isViewable());

		$file = $this->createImage('test.heic');
		$this->assertFalse($file->isViewable());
	}

	public function testMatch(): void
	{
		$rules = [
			'miMe'        => ['image/png', 'image/jpeg', 'application/pdf'],
			'extensION'   => ['jpg', 'pdf'],
			'tYPe'        => ['image', 'video'],
			'MINsize'     => 20000,
			'maxSIze'     => 25000,
			'minheiGHt'   => 400,
			'maxHeight'   => 600,
			'minWIdth'    => 400,
			'maxwiDth'    => 600,
			'oriEntation' => 'square'
		];

		$this->assertTrue($this->createImage()->match($rules));
	}

	public function testMatchOrientationException(): void
	{
		// Make sure i18n files are loaded
		$kirby = kirby();

		$this->expectException(Exception::class);
		$this->expectExceptionCode('error.file.orientation');
		$this->expectExceptionMessageIs('The orientation of the image must be "portrait"');

		$this->createImage()->match(['orientation' => 'portrait']);
	}

	public function testOrientation(): void
	{
		$file = $this->createImage();
		$this->assertSame('square', $file->orientation());
	}

	public function testRatio(): void
	{
		$image  = $this->createImage();
		$this->assertSame(1.0, $image->ratio());
	}

	public function testToArray(): void
	{
		$file = $this->createImage();
		$this->assertSame('cat.jpg', $file->toArray()['filename']);
		$this->assertIsArray($file->toArray()['exif']);
		$this->assertIsArray($file->toArray()['dimensions']);
	}

	public function testWidth(): void
	{
		$file = $this->createImage();
		$this->assertSame(500, $file->width());
	}
}
