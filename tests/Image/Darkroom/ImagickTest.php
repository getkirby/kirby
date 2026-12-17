<?php

namespace Kirby\Image\Darkroom;

use Imagick as Image;
use ImagickException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

#[CoversClass(Imagick::class)]
class ImagickTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/../fixtures';
	public const string TMP      = KIRBY_TMP_DIR . '/Image.Darkroom.Imagick';

	protected function setUp(): void
	{
		Dir::make(static::TMP);
	}

	protected function tearDown(): void
	{
		Dir::remove(static::TMP);
	}

	protected function call(
		object $object,
		string $method,
		...$args
	): mixed {
		$class  = new ReflectionClass($object);
		$method = $class->getMethod($method);
		return $method->invokeArgs($object, $args);
	}

	public static function orientationProvider(): array
	{
		return [
			['Landscape_0.jpg', Image::ORIENTATION_UNDEFINED],
			['Landscape_1.jpg', Image::ORIENTATION_TOPLEFT],
			['Landscape_2.jpg', Image::ORIENTATION_TOPRIGHT],
			['Landscape_3.jpg', Image::ORIENTATION_BOTTOMRIGHT],
			['Landscape_4.jpg', Image::ORIENTATION_BOTTOMLEFT],
			['Landscape_5.jpg', Image::ORIENTATION_LEFTTOP],
			['Landscape_6.jpg', Image::ORIENTATION_RIGHTTOP],
			['Landscape_7.jpg', Image::ORIENTATION_RIGHTBOTTOM],
			['Landscape_8.jpg', Image::ORIENTATION_LEFTBOTTOM],
			['Portrait_0.jpg', Image::ORIENTATION_UNDEFINED],
			['Portrait_1.jpg', Image::ORIENTATION_TOPLEFT],
			['Portrait_2.jpg', Image::ORIENTATION_TOPRIGHT],
			['Portrait_3.jpg', Image::ORIENTATION_BOTTOMRIGHT],
			['Portrait_4.jpg', Image::ORIENTATION_BOTTOMLEFT],
			['Portrait_5.jpg', Image::ORIENTATION_LEFTTOP],
			['Portrait_6.jpg', Image::ORIENTATION_RIGHTTOP],
			['Portrait_7.jpg', Image::ORIENTATION_RIGHTBOTTOM],
			['Portrait_8.jpg', Image::ORIENTATION_LEFTBOTTOM],
		];
	}

	#[DataProvider('orientationProvider')]
	public function testAutoOrient(
		string $name,
		int $orientation
	): void {
		copy(
			static::FIXTURES . '/orientation/' . $name,
			$file = static::TMP . '/' . $name
		);

		$image   = new Image($file);
		$imagick = new Imagick();

		$this->assertSame($orientation, $image->getImageOrientation());

		// auto orient and assert standard orientation as result
		$result = $this->call($imagick, 'autoOrient', $image);
		$this->assertSame(Image::ORIENTATION_TOPLEFT, $result->getImageOrientation());
	}

	public static function autoOrientMethodProvider(): array
	{
		return [
			'No change'         => [Image::ORIENTATION_TOPLEFT, false, null],
			'Flop'              => [Image::ORIENTATION_TOPRIGHT, true, null],
			'Rotate 180'        => [Image::ORIENTATION_BOTTOMRIGHT, false, 180],
			'Flop + Rotate 180' => [Image::ORIENTATION_BOTTOMLEFT, true, 180],
			'Flop + Rotate -90' => [Image::ORIENTATION_LEFTTOP, true, -90],
			'Rotate 90'         => [Image::ORIENTATION_RIGHTTOP, false, 90],
			'Flop + Rotate 90'  => [Image::ORIENTATION_RIGHTBOTTOM, true, 90],
			'Rotate -90'        => [Image::ORIENTATION_LEFTBOTTOM, false, -90],
		];
	}

	#[DataProvider('autoOrientMethodProvider')]
	public function testAutoOrientMethod(
		int $orientation,
		bool $flop,
		int|null $angle
	): void {
		$image = $this->createMock(Image::class);
		$image->method('getImageOrientation')->willReturn($orientation);
		$image->expects($this->exactly($flop === true ? 1 : 0))
			->method('flopImage');
		$image->expects($this->exactly($angle === null ? 0 : 1))
			->method('rotateImage')
			->with('#000', $angle);
		$image->expects($this->once())
			->method('setImageOrientation')
			->with(Image::ORIENTATION_TOPLEFT);

		$imagick = new Imagick();
		$this->call($imagick, 'autoOrient', $image);
	}

	public function testBlur(): void
	{
		$image = $this->createMock(Image::class);
		$image->expects($this->once())
			->method('blurImage')
			->with(0, 50);

		$imagick = new Imagick();
		$this->call($imagick, 'blur', $image, ['blur' => 50]);
	}

	public function testCoalesceAnimation(): void
	{
		// any format with more than one frame
		$image = $this->createMock(Image::class);
		$image->method('getNumberImages')->willReturn(3);
		$image->expects($this->once())
			->method('coalesceImages')
			->willReturn($coalesced = new Image());

		$imagick = new Imagick();
		$this->assertSame($coalesced, $this->call($imagick, 'coalesce', $image));
	}

	public function testCoalesceGif(): void
	{
		copy(
			static::FIXTURES . '/image/animated.gif',
			$file = static::TMP . '/coalesce.gif'
		);

		$image = new Image($file);
		$this->assertSame(3, $image->getNumberImages());

		$imagick = new Imagick();
		$imagick->process($file);

		$image = new Image($file);
		$this->assertSame(3, $image->getNumberImages());
	}

	public function testCoalesceNonGif(): void
	{
		copy(
			static::FIXTURES . '/image/cat.jpg',
			$file = static::TMP . '/non-coalesce.jpg'
		);

		$image = new Image($file);
		$this->assertSame(1, $image->getNumberImages());

		$imagick = new Imagick();
		$imagick->process($file);

		$image = new Image($file);
		$this->assertSame(1, $image->getNumberImages());
	}

	public function testGrayscale(): void
	{
		$image = $this->createMock(Image::class);
		$image->expects($this->once())
			->method('transformImageColorspace')
			->with(Image::COLORSPACE_GRAY);

		$imagick = new Imagick();
		$this->call($imagick, 'grayscale', $image, ['grayscale' => true]);
	}

	public function testInterlace(): void
	{
		$image = $this->createMock(Image::class);
		$image->expects($this->once())
			->method('setInterlaceScheme')
			->with(Image::INTERLACE_LINE);

		$imagick = new Imagick();
		$this->call($imagick, 'interlace', $image, ['interlace' => true]);
	}

	public function testIsAnimatable(): void
	{
		$imagick = new Imagick();

		$this->assertTrue($this->call($imagick, 'isAnimatable', 'image.gif', ['format' => null]));
		$this->assertTrue($this->call($imagick, 'isAnimatable', 'image.gif', ['format' => 'WEBP']));
		$this->assertFalse($this->call($imagick, 'isAnimatable', 'image.gif', ['format' => 'avif']));
		$this->assertFalse($this->call($imagick, 'isAnimatable', 'image.gif', ['format' => 'jpg']));
		$this->assertFalse($this->call($imagick, 'isAnimatable', 'image.png', ['format' => null]));
	}

	public function testOptimize(): void
	{
		$image = $this->createMock(Image::class);
		$image->method('getNumberImages')->willReturn(3);
		$image->expects($this->once())
			->method('optimizeImageLayers')
			->willReturn($optimized = new Image());

		$imagick = new Imagick();
		$this->assertSame($optimized, $this->call($imagick, 'optimize', $image, 'thumb.gif', ['format' => null]));
	}

	public static function optimizeNonGifProvider(): array
	{
		return [
			['thumb.avif', null],
			['thumb.gif', 'webp'],
		];
	}

	#[DataProvider('optimizeNonGifProvider')]
	public function testOptimizeNonGif(string $file, string|null $format): void
	{
		$image = $this->createMock(Image::class);
		$image->method('getNumberImages')->willReturn(3);
		$image->expects($this->never())->method('optimizeImageLayers');

		$imagick = new Imagick();
		$this->assertSame($image, $this->call($imagick, 'optimize', $image, $file, ['format' => $format]));
	}

	public function testOptimizeSingleFrame(): void
	{
		$image = $this->createMock(Image::class);
		$image->method('getNumberImages')->willReturn(1);
		$image->expects($this->never())->method('optimizeImageLayers');

		$imagick = new Imagick();
		$this->assertSame($image, $this->call($imagick, 'optimize', $image, 'thumb.gif', ['format' => null]));
	}

	public function testProcess(): void
	{
		$imagick = new Imagick();

		copy(
			static::FIXTURES . '/image/cat.jpg',
			$file = static::TMP . '/cat.jpg'
		);

		$this->assertSame([
			'blur'         => false,
			'crop'         => false,
			'format'       => null,
			'grayscale'    => false,
			'height'       => 500,
			'quality'      => 90,
			'scaleHeight'  => 1.0,
			'scaleWidth'   => 1.0,
			'sharpen'      => null,
			'width'        => 500,
			'interlace'    => false,
			'profiles'     => ['icc', 'icm'],
			'threads'      => 1,
			'sourceWidth'  => 500,
			'sourceHeight' => 500
		], $imagick->process($file));
	}

	public function testProcessAnimatedGif(): void
	{
		copy(
			static::FIXTURES . '/image/animated.gif',
			$file = static::TMP . '/animated.gif'
		);

		$imagick = new Imagick(['width' => 50]);
		$imagick->process($file);

		$image = new Image($file);
		$this->assertSame(3, $image->getNumberImages());

		foreach ($image as $frame) {
			$this->assertSame(50, $frame->getImageWidth());
			$this->assertSame(50, $frame->getImageHeight());
			$this->assertSame(
				['width' => 50, 'height' => 50, 'x' => 0, 'y' => 0],
				$frame->getImagePage()
			);
		}
	}

	public static function stillFormatProvider(): array
	{
		return [
			['jpg', 'JPEG'],
			['png', 'PNG'],
		];
	}

	#[DataProvider('stillFormatProvider')]
	public function testProcessAnimatedGifToStillFormat(
		string $format,
		string $type
	): void {
		Dir::make($dir = static::TMP . '/' . $format);

		// a black square on a transparent canvas
		copy(
			static::FIXTURES . '/image/animated-transparent.gif',
			$file = $dir . '/thumb.' . $format
		);

		$imagick = new Imagick(['width' => 50, 'format' => $format]);
		$imagick->process($file);

		// only the first frame, no numbered file per frame
		$this->assertSame(['thumb.' . $format], Dir::read($dir));

		$image = new Image($file);
		$this->assertSame($type, $image->getImageFormat());
		$this->assertSame(1, $image->getNumberImages());
		$this->assertSame(50, $image->getImageWidth());
		$this->assertSame(30, $image->getImageHeight());
	}

	public function testProcessAnimatedGifWithCrop(): void
	{
		copy(
			static::FIXTURES . '/image/animated.gif',
			$file = static::TMP . '/animated.gif'
		);

		$imagick = new Imagick([
			'crop'   => true,
			'width'  => 50,
			'height' => 30
		]);
		$imagick->process($file);

		$image = new Image($file);
		$this->assertSame(3, $image->getNumberImages());

		foreach ($image as $frame) {
			$this->assertSame(50, $frame->getImageWidth());
			$this->assertSame(30, $frame->getImageHeight());
			$this->assertSame(
				['width' => 50, 'height' => 30, 'x' => 0, 'y' => 0],
				$frame->getImagePage()
			);
		}
	}

	public function testProcessAnimatedGifWithOptimizedLayers(): void
	{
		// frames 2 and 3 only contain the changed area
		copy(
			static::FIXTURES . '/image/animated-optimized.gif',
			$file = static::TMP . '/animated.gif'
		);

		$imagick = new Imagick(['width' => 50]);
		$imagick->process($file);

		// frames 2 and 3 got optimized again
		$image = new Image($file);
		$image->setIteratorIndex(1);
		$this->assertLessThan(50, $image->getImageWidth());

		// a black square moves from left to right
		$squares = [];

		foreach ((new Image($file))->coalesceImages() as $frame) {
			$this->assertSame(50, $frame->getImageWidth());
			$this->assertSame(30, $frame->getImageHeight());

			$squares[] = implode('', array_map(
				fn ($x) => $frame->getImagePixelColor($x, 15)->getColor()['r'] < 128 ? 'x' : '.',
				[10, 25, 40]
			));
		}

		$this->assertSame(['x..', '.x.', '..x'], $squares);
	}

	public function testProcessAnimatedWebp(): void
	{
		// frames 2 and 3 only contain the changed area
		copy(
			static::FIXTURES . '/image/animated.webp',
			$file = static::TMP . '/animated.webp'
		);

		if ((new Image($file))->getNumberImages() !== 3) {
			$this->markTestSkipped('ImageMagick cannot read animated WebP');
		}

		$imagick = new Imagick([
			'crop'   => true,
			'width'  => 50,
			'height' => 30
		]);
		$imagick->process($file);

		// a black square moves from left to right
		$squares = [];

		foreach ((new Image($file))->coalesceImages() as $frame) {
			$this->assertSame(50, $frame->getImageWidth());
			$this->assertSame(30, $frame->getImageHeight());

			$squares[] = implode('', array_map(
				fn ($x) => $frame->getImagePixelColor($x, 15)->getColor()['r'] < 128 ? 'x' : '.',
				[10, 25, 40]
			));
		}

		$this->assertSame(['x..', '.x.', '..x'], $squares);
	}

	public function testProcessAvifQuality(): void
	{
		$sizes = [];

		foreach ([10, 90] as $quality) {
			copy(
				static::FIXTURES . '/image/cat.jpg',
				$file = static::TMP . '/cat-' . $quality . '.jpg'
			);

			$imagick = new Imagick([
				'format'  => 'avif',
				'quality' => $quality
			]);

			try {
				$imagick->process($file);
			} catch (ImagickException) {
				$this->markTestSkipped('ImageMagick cannot write AVIF');
			}

			$sizes[] = filesize($file);
		}

		$this->assertLessThan($sizes[1], $sizes[0]);
	}

	public function testProcessGrayscaleAnimatedGif(): void
	{
		// a red and a blue frame with palette colors
		$gif = new Image();

		foreach (['#c0392b', '#2471a3'] as $color) {
			$frame = new Image();
			$frame->newImage(20, 20, $color);
			$frame->setImageFormat('gif');
			$gif->addImage($frame);
		}

		$gif->writeImages($file = static::TMP . '/grayscale.gif', true);

		$imagick = new Imagick(['grayscale' => true, 'width' => 10]);
		$imagick->process($file);

		$gray = [];

		foreach ((new Image($file))->coalesceImages() as $frame) {
			$gray[] = $frame->getImagePixelColor(5, 5)->getColor(true)['r'];
		}

		// the luminance of the colors, not their red channel
		$this->assertEqualsWithDelta([0.35, 0.38], $gray, 0.08);
	}

	public function testProcessPngQuality(): void
	{
		$sizes = [];

		foreach ([10, 90] as $quality) {
			copy(
				static::FIXTURES . '/image/png-srgb-gps.png',
				$file = static::TMP . '/png-' . $quality . '.png'
			);

			$imagick = new Imagick(['quality' => $quality]);
			$imagick->process($file);

			$sizes[] = filesize($file);
		}

		// PNG is lossless, quality must not change the compression
		$this->assertSame($sizes[0], $sizes[1]);
	}

	public function testQuality(): void
	{
		$image = $this->createMock(Image::class);
		$image->expects($this->once())
			->method('setCompressionQuality')
			->with(90);
		$image->expects($this->once())
			->method('setImageCompressionQuality')
			->with(90);
		$image->expects($this->once())
			->method('setOption')
			->with('png:compression-level', '7');

		$imagick = new Imagick();
		$this->call($imagick, 'quality', $image, ['quality' => 90]);
	}

	public function testResize(): void
	{
		$imagick = new Imagick([
			'crop'   => true,
			'width'  => 200,
			'height' => 150
		]);

		copy(
			static::FIXTURES . '/image/cat.jpg',
			$file = static::TMP . '/resize.jpg'
		);

		$imagick->process($file);
		$image = new Image($file);

		$this->assertEquals(200, $image->getImageWidth());
		$this->assertEquals(150, $image->getImageHeight());
	}

	public function testResizeWithCropRounding(): void
	{
		$imagick = new Imagick([
			'crop'   => true,
			'width'  => 200,
			'height' => 289
		]);

		copy(
			static::FIXTURES . '/orientation/Landscape_0.jpg',
			$file = static::TMP . '/resize.jpg'
		);

		$imagick->process($file);
		$image = new Image($file);

		$this->assertEquals(200, $image->getImageWidth());
		$this->assertEquals(289, $image->getImageHeight());
	}

	public function testResizeWithFocusPoint(): void
	{
		$imagick = new Imagick([
			'crop'   => '25% 0%',
			'width'  => 200,
			'height' => 150
		]);

		copy(
			static::FIXTURES . '/image/cat.jpg',
			$file = static::TMP . '/resize.jpg'
		);

		$imagick->process($file);
		$image = new Image($file);

		$this->assertEquals(200, $image->getImageWidth());
		$this->assertEquals(150, $image->getImageHeight());
	}

	public function testResizeWithoutCrop(): void
	{
		$imagick = new Imagick([
			'crop'   => false,
			'width'  => 200
		]);

		copy(
			static::FIXTURES . '/image/cat.jpg',
			$file = static::TMP . '/resize.jpg'
		);

		$imagick->process($file);
		$image = new Image($file);

		$this->assertEquals(200, $image->getImageWidth());
		$this->assertEquals(200, $image->getImageHeight());
	}

	public function testSaveSetsOutputFormat(): void
	{
		$imagick = new Imagick();
		$image   = $this->createMock(Image::class);

		$image->expects($this->once())
			->method('writeImages')
			->with('webp:' . static::TMP . '/cat.jpg', true)
			->willReturn(true);

		$result = $this->call($imagick, 'save', $image, static::TMP . '/cat.jpg', [
			'format' => 'webp'
		]);

		$this->assertTrue($result);
	}

	public function testSaveWithFormat(): void
	{
		$imagick = new Imagick(['format' => 'webp']);

		copy(
			static::FIXTURES . '/image/cat.jpg',
			$file = static::TMP . '/cat.jpg'
		);

		$imagick->process($file);
		$this->assertTrue(F::exists($file));
		$this->assertSame('image/webp', F::mime($file));
	}

	public function testSharpen(): void
	{
		$image = $this->createMock(Image::class);
		$image->expects($this->once())
			->method('sharpenImage')
			->with(0, 0.5);

		$imagick = new Imagick();
		$this->call($imagick, 'sharpen', $image, ['sharpen' => 50]);
	}

	public static function stripProvider(): array
	{
		return [
			['cat.jpg', null, false],
			['cat.jpg', null, true],
			['onigiri-adobe-rgb-gps.jpg', 'Adobe RGB (1998)', false],
			['onigiri-adobe-rgb-gps.jpg', 'Adobe RGB (1998)', true],
			['onigiri-adobe-rgb-gps.webp', 'Adobe RGB (1998)', false],
			['onigiri-adobe-rgb-gps.webp', 'Adobe RGB (1998)', true],
			['png-adobe-rgb-gps.png', 'Adobe RGB (1998)', false],
			['png-adobe-rgb-gps.png', 'Adobe RGB (1998)', true],
			['png-srgb-gps.png', 'sRGB IEC61966-2.1', false],
			['png-srgb-gps.png', 'sRGB IEC61966-2.1', true],
		];
	}

	#[DataProvider('stripProvider')]
	public function testStrip(
		string $name,
		string|null $profile,
		bool $crop
	): void {
		copy(
			static::FIXTURES . '/image/' . $name,
			$file = static::TMP . '/' . $name
		);

		$imagick = new Imagick();
		$image   = new Image($file);
		$before  = $image->getImageProfiles();
		$result  = $this->call($imagick, 'strip', $image, ['profiles' => ['icc']]);
		$after   = $result->getImageProfiles();

		if (isset($before['icc']) === true) {
			$this->assertSame($before['icc'], $after['icc']);
			$this->assertSame(['icc'], array_keys($after));

			// if all profiles are to be removed
			$result  = $this->call($imagick, 'strip', $image, []);
			$after   = $result->getImageProfiles();
			$this->assertSame([], array_keys($after));

		} else {
			$this->assertSame([], array_keys($after));
		}
	}

	public function testStripPreservesProfileFromOption(): void
	{
		$fixture = static::FIXTURES . '/image/onigiri-adobe-rgb-gps.jpg';

		// confirm the fixture has IPTC data before processing
		$command = 'identify -verbose ' . escapeshellarg($fixture) . ' 2>/dev/null';
		$this->assertStringContainsString('Profile-iptc', shell_exec($command));

		// IPTC is preserved when listed in profiles option
		copy($fixture, $file = static::TMP . '/onigiri-iptc-preserved.jpg');
		$imagick = new Imagick(['profiles' => ['icc', 'iptc'], 'width' => 250]);
		$imagick->process($file);
		$meta = shell_exec('identify -verbose ' . escapeshellarg($file) . ' 2>/dev/null');
		$this->assertStringContainsString('Profile-iptc', $meta);

		// IPTC is stripped when not listed in profiles option
		copy($fixture, $file = static::TMP . '/onigiri-iptc-stripped.jpg');
		$imagick = new Imagick(['width' => 250]);
		$imagick->process($file);
		$meta = shell_exec('identify -verbose ' . escapeshellarg($file) . ' 2>/dev/null');
		$this->assertStringNotContainsString('Profile-iptc', $meta);
	}

	#[DataProvider('stripProvider')]
	public function testStripWhenProcessing(
		string $name,
		string|null $profile,
		bool $crop
	): void {

		copy(
			static::FIXTURES . '/image/' . $name,
			$file = static::TMP . '/' . $name
		);

		$imagick = new Imagick([
			'crop'  => $crop,
			'width' => 250, // do some arbitrary transformation
		]);

		// test if profile has been kept
		// errors have to be redirected to /dev/null,
		// otherwise they would be printed to stdout by Imagick
		$command = 'identify -format "%[profile:icc]" ' . escapeshellarg($file) . ' 2>/dev/null';
		$before  = shell_exec($command);
		$this->assertSame($profile, $before);

		$imagick->process($file);
		$after = shell_exec($command);
		$this->assertSame($profile, $after);

		// ensure that other metadata has been stripped
		$meta = shell_exec('identify -verbose ' . escapeshellarg($file));
		$this->assertStringNotContainsString('photoshop:CaptionWriter', $meta);
		$this->assertStringNotContainsString('GPS', $meta);
		$this->assertStringNotContainsString('Profile-iptc', $meta);
	}
}
