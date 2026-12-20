<?php

namespace Kirby\Image;

use Kirby\Filesystem\File;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;

#[CoversClass(Exif::class)]
class ExifTest extends TestCase
{
	protected function createExif($filename = 'image/cat.jpg')
	{
		$image = $this->createImage($filename);
		return new Exif($image);
	}

	protected function createImage($filename = 'image/cat.jpg')
	{
		return new File(root: static::FIXTURES . '/' . $filename);
	}

	public function testAperture(): void
	{
		$exif  = $this->createExif();
		$this->assertNull($exif->aperture());
	}

	public function testCamera(): void
	{
		$exif = $this->createExif();
		$this->assertInstanceOf(Camera::class, $exif->camera());

		// from cache
		$this->assertInstanceOf(Camera::class, $exif->camera());
	}

	public function testData(): void
	{
		$exif  = $this->createExif();
		$this->assertSame([
			'FileName'      => 'cat.jpg',
			'FileDateTime'  => exif_read_data(static::FIXTURES . '/image/cat.jpg')['FileDateTime'],
			'FileSize'      => 23574,
			'FileType'      => 2,
			'MimeType'      => 'image/jpeg',
			'SectionsFound' => '',
			'COMPUTED'      => [
				'html'      => 'width="500" height="500"',
				'Height'    => 500,
				'Width'     => 500,
				'IsColor'   => 1
			]
		], $exif->data());
	}

	public function testExposure(): void
	{
		$exif  = $this->createExif();
		$this->assertNull($exif->exposure());
	}

	public function testFocalLength(): void
	{
		$exif  = $this->createExif();
		$this->assertNull($exif->focalLength());
	}

	public function testIsBw(): void
	{
		$exif  = $this->createExif();
		$this->assertFalse($exif->isBw());
	}

	public function testIsBwWithoutValue(): void
	{
		$image = $this->createImage();
		$exif = new class ($image) extends Exif {
			public static function read(string $root): array
			{
				return [];
			}
		};

		$this->assertNull($exif->isBw());
	}

	public function testIsColor(): void
	{
		$exif  = $this->createExif();
		$this->assertTrue($exif->isColor());
	}

	public function testIsColorWithoutValue(): void
	{
		$image = $this->createImage();
		$exif = new class ($image) extends Exif {
			public static function read(string $root): array
			{
				return [];
			}
		};

		$this->assertNull($exif->isColor());
	}

	public function testIso(): void
	{
		$image = $this->createImage();
		$exif = new class ($image) extends Exif {
			public static function read(string $root): array
			{
				return [
					...parent::read($root),
					'ISOSpeedRatings' => 100
				];
			}
		};

		$this->assertSame('100', $exif->iso());
	}

	public function testIsoWithArrayValue(): void
	{
		$image = $this->createImage();
		$exif = new class ($image) extends Exif {
			public static function read(string $root): array
			{
				return [
					...parent::read($root),
					'ISOSpeedRatings' => [100, 200]
				];
			}
		};

		$this->assertSame([100, 200], $exif->iso());
	}

	public function testIsoWithoutValue(): void
	{
		$exif  = $this->createExif();
		$this->assertNull($exif->iso());
	}

	public function testLocation(): void
	{
		$exif = $this->createExif();
		$this->assertInstanceOf(Location::class, $exif->location());

		// from cache
		$this->assertInstanceOf(Location::class, $exif->location());
	}

	public function testOrientation(): void
	{
		$exif  = $this->createExif('orientation/Landscape_0.jpg');
		$this->assertSame(0, $exif->orientation());

		$exif  = $this->createExif('orientation/Landscape_6.jpg');
		$this->assertSame(6, $exif->orientation());
	}

	public function testParseTimestampDateTimeOriginal(): void
	{
		$exif = $this->createExif();

		// changing protected property $data via Reflection class
		$ref = new ReflectionClass($exif);
		$data = $ref->getProperty('data');
		$options = $data->getValue($exif);
		$options['DateTimeOriginal'] = '11.12.2016 11:13:14';
		$data->setValue($exif, $options);

		// setting protected method public
		$parse = $ref->getMethod('parseTimestamp');

		$this->assertSame((string)strtotime('11.12.2016 11:13:14'), $parse->invoke($exif));
	}

	public function testParseTimestampFallsBackToImageModified(): void
	{
		$exif = $this->createExif();

		// strip both timestamp keys so we fall through to image->modified()
		$ref  = new ReflectionClass($exif);
		$data = $ref->getProperty('data');
		$data->setValue($exif, []);

		$parse = $ref->getMethod('parseTimestamp');

		$this->assertSame(
			(string)filemtime(static::FIXTURES . '/image/cat.jpg'),
			$parse->invoke($exif)
		);
	}

	public function testParseTimestampFileDateTime(): void
	{
		$exif = $this->createExif();

		// strip DateTimeOriginal so the FileDateTime branch is reached;
		// FileDateTime is already present from exif_read_data
		$ref     = new ReflectionClass($exif);
		$data    = $ref->getProperty('data');
		$options = $data->getValue($exif);
		unset($options['DateTimeOriginal']);
		$data->setValue($exif, $options);

		$parse = $ref->getMethod('parseTimestamp');

		$this->assertSame((string)$options['FileDateTime'], $parse->invoke($exif));
	}

	public function testParseTimestampReturnsNullWhenUnavailable(): void
	{
		// image pointing at a non-existent file makes modified() return false
		$image = new File(root: static::FIXTURES . '/image/does-not-exist.jpg');
		$exif  = new Exif($image);

		$ref  = new ReflectionClass($exif);
		$data = $ref->getProperty('data');
		$data->setValue($exif, []);

		$parse = $ref->getMethod('parseTimestamp');

		$this->assertNull($parse->invoke($exif));
	}

	public function testTimestamp(): void
	{
		$exif  = $this->createExif();
		$this->assertSame((string)exif_read_data(static::FIXTURES . '/image/cat.jpg')['FileDateTime'], $exif->timestamp());
	}

	public function testToArray(): void
	{
		$exif  = $this->createExif();
		$this->assertIsArray($exif->toArray());
		$this->assertIsArray($exif->__debugInfo());
	}
}
