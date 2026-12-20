<?php

namespace Kirby\Image;

use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Exception\Exception;
use Kirby\Exception\LogicException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Image::class)]
class ImageTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';

	protected function createImage($file = 'cat.jpg')
	{
		return new Image([
			'root' => static::FIXTURES . '/image/' . $file,
			'url'  => 'https://foo.bar/' . $file
		]);
	}

	public function testDimensions(): void
	{
		// jpg
		$file = $this->createImage();
		$this->assertInstanceOf(Dimensions::class, $file->dimensions());

		// svg with width and height
		$file = $this->createImage('square.svg');
		$this->assertSame(100, $file->dimensions()->width());
		$this->assertSame(100, $file->dimensions()->height());

		// svg with viewBox
		$file = $this->createImage('circle.svg');
		$this->assertSame(50, $file->dimensions()->width());
		$this->assertSame(50, $file->dimensions()->height());

		// webp
		$file = $this->createImage('valley.webp');
		$this->assertSame(550, $file->dimensions()->width());
		$this->assertSame(368, $file->dimensions()->height());

		// non-image file
		$file = $this->createImage('blank.pdf');
		$this->assertSame(0, $file->dimensions()->width());
		$this->assertSame(0, $file->dimensions()->height());

		// cached object
		$this->assertInstanceOf(Dimensions::class, $file->dimensions());
	}

	public function testDimensionsDoesNotReadHeaderWithoutImageSignature(): void
	{
		foreach (['circle.svg' => 50, 'invalid.jpg' => 0] as $filename => $size) {
			$file = new class (['root' => static::FIXTURES . '/image/' . $filename]) extends Image {
				public function imagesize(): array|false
				{
					throw new LogicException('imagesize() must not be called');
				}
			};

			$this->assertSame($size, $file->dimensions()->width());
			$this->assertSame($size, $file->dimensions()->height());
		}
	}

	public function testDimensionsReadsTypeFromImageHeader(): void
	{
		$file = new class (['root' => static::FIXTURES . '/image/cat.jpg']) extends Image {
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

	public function testDimensionsUsesMimeForOtherTypes(): void
	{
		$file = new class (['root' => static::FIXTURES . '/image/onigiri-adobe-rgb-gps.avif']) extends Image {
			public function mime(): string|null
			{
				return 'image/heif';
			}
		};

		$this->assertSame(0, $file->dimensions()->width());
		$this->assertSame(0, $file->dimensions()->height());
		$this->assertFalse($file->isResizable());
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

	public function testExif(): void
	{
		$file = $this->createImage();
		$this->assertInstanceOf(Exif::class, $file->exif());
		// cached object
		$this->assertInstanceOf(Exif::class, $file->exif());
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

		$page = new Page(['slug' => 'test']);
		$file = new File([
			'filename' => 'cat.jpg',
			'parent'   => $page,
			'content'  => ['alt' => 'Test text']
		]);
		$image = new Image([
			'root'  => static::FIXTURES . '/image/cat.jpg',
			'url'   => 'https://foo.bar/cat.jpg',
			'model' => $file
		]);

		$this->assertSame('<img alt="Test text" src="https://foo.bar/cat.jpg">', $image->html());
	}

	public function testHtmlWithoutUrl(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Calling Image::html() requires that the URL property is not null');
		$file = new Image(['root' => static::FIXTURES . '/image/cat.jpg']);
		$file->html();
	}

	public function testImagesize(): void
	{
		$file = $this->createImage();
		$this->assertIsArray($file->imagesize());
		$this->assertSame(500, $file->imagesize()[0]);
	}

	public function testImagesizeWithInvalidImage(): void
	{
		$file = $this->createImage('invalid.jpg');
		$this->assertFalse($file->imagesize());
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

	public function testIsResizableWithInvalidImage(): void
	{
		$file = $this->createImage('invalid.jpg');
		$this->assertFalse($file->isResizable());
	}

	public function testIsSquare(): void
	{
		$file = $this->createImage();
		$this->assertTrue($file->isSquare());
	}

	public function testIsViewable(): void
	{
		$file = $this->createImage();
		$this->assertTrue($file->isResizable());

		$file = $this->createImage('test.heic');
		$this->assertFalse($file->isResizable());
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
		$this->expectExceptionMessage('The orientation of the image must be "portrait"');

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

	public function testToString(): void
	{
		$file = $this->createImage();
		$expected = '<img alt="" src="https://foo.bar/cat.jpg">';
		$this->assertSame($expected, $file->__toString());
		$this->assertSame($expected, (string)$file);
	}

	public function testWidth(): void
	{
		$file = $this->createImage();
		$this->assertSame(500, $file->width());
	}
}
