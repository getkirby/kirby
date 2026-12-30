<?php

declare(strict_types = 1);

namespace Darkroom\Drivers;

use Darkroom\Driver;
use Darkroom\Exception\LimitException;
use Darkroom\Exception\ProcessException;
use Darkroom\Format;
use Darkroom\Orientation;
use Darkroom\Plan;
use Darkroom\Settings;
use Darkroom\Size;
use Darkroom\Source;
use Darkroom\Tools\Hdr;
use Darkroom\Tools\Quality;
use Darkroom\Tools\Sharpen;
use Imagick as Image;
use ImagickException;
use ImagickKernel;

final class Imagick extends Driver
{
	/**
	 * ImageMagick's codes for a resource limit error
	 * and for a pixel cache it can't allocate
	 */
	protected const array LIMITS = [400, 445];

	protected function animates(Format $format): bool
	{
		$name  = static::name($format);
		$image = new Image();

		try {
			$image->newImage(1, 1, 'white', $name);
			$image->newImage(1, 1, 'black', $name);

			// without a delay, JPEG XL frames are layers of one image
			foreach ($image as $frame) {
				$frame->setImageDelay(10);
			}

			$blob   = $image->getImagesBlob();
			$read   = new Image();
			$delays = [];

			$read->readImageBlob($blob);

			foreach ($read as $frame) {
				$delays[] = $frame->getImageDelay();
			}

			return $delays === [10, 10];
		} catch (ImagickException) {
			return false;
		}
	}

	protected static function cmyk(Image $frame): void
	{
		$profile = static::profile($frame);

		// the color space in the profile's header
		if (substr($profile, 16, 4) === 'CMYK') {
			$frame->profileImage('icc', static::srgb());
		}

		if ($frame->getImageColorspace() === Image::COLORSPACE_CMYK) {
			$frame->transformImageColorspace(Image::COLORSPACE_SRGB);
		}
	}

	protected function decode(Plan $plan): Image
	{
		$size  = $plan->jpegSize();
		$name  = static::name($plan->source->format());
		$scene = $this->animated($plan) === true ? '' : '[0]';
		$image = new Image();

		$image->setOption('jpeg:size', $size->width . 'x' . $size->height);

		// a HEIF sequence's still, which the source's size
		// describes, not the first frame of its track
		$image->setOption('heic:primary-image', 'true');

		// the prefix keeps ImageMagick from guessing the format
		$image->readImage($name . ':' . $plan->source->file . $scene);

		$page = $image->getImagePage();
		$full = [
			'width'  => $image->getImageWidth(),
			'height' => $image->getImageHeight(),
			'x'      => 0,
			'y'      => 0,
		];

		// skips coalescing, which copies even a frame that fills its screen
		if ($image->getNumberImages() === 1 && $page === $full) {
			return $image;
		}

		return $image->coalesceImages();
	}

	/**
	 * Whether a sample decodes, where libheif loads the
	 * decoder as a plugin, else whether there is a coder
	 */
	protected function decodes(Format $format): bool
	{
		$image  = new Image();
		$sample = self::SAMPLES[$format->name] ?? null;

		try {
			if ($sample === null) {
				return $image->setFormat(static::name($format));
			}

			return $image->readImageBlob(base64_decode($sample));
		} catch (ImagickException) {
			return false;
		}
	}

	protected function defaults(): array
	{
		return [
			'limit'   => Settings::LIMIT,
			'threads' => 1,
		];
	}

	protected function encode(
		Image $image,
		Plan $plan,
		string $file
	): void {
		// GIF stores only what changes, other encoders need whole frames;
		// unchanged pixels turn transparent, so their dithering doesn't shimmer
		if (
			$plan->format === Format::Gif &&
			$this->animated($plan) === true
		) {
			$image = $image->optimizeImageLayers();
			$image->optimizeImageTransparency();
		}

		[$quality, $whole] = Quality::for($plan->format, $plan->quality);

		// as libvips writes: 8 bits, but 16 in PNG and 10 in HEIF for
		// a kept HDR signal; the source's depth would make them differ
		$hdr   = $plan->isHdr();
		$depth = match ($plan->format) {
			Format::Png  => $hdr === true ? 16 : 8,
			Format::Avif,
			Format::Heic => $hdr === true ? 10 : 8,
			Format::Jxl  => 8,
			default      => null
		};

		// AVIF and JPEG XL read the wand's quality,
		// JPEG and WebP each frame's, set below
		$image->setCompressionQuality($quality);
		$image->setInterlaceScheme($plan->interlace ? Image::INTERLACE_PLANE : Image::INTERLACE_NO);

		// chroma whole or at half resolution both ways (4:2:0), where
		// ImageMagick would keep the source's subsampling or, from
		// quality 90 on, write chroma whole
		if ($plan->format === Format::Jpeg) {
			$image->setOption(
				'jpeg:sampling-factor',
				$whole === true ? '1x1,1x1,1x1' : '2x2,1x1,1x1'
			);
		}

		if (
			$plan->format === Format::Avif ||
			$plan->format === Format::Heic
		) {
			$image->setOption(
				'heic:chroma',
				$whole === true ? '444' : '420'
			);
		}

		// zlib's default level, as the PNG encoder
		// would read the quality's tens as the level
		if ($plan->format === Format::Png) {
			$image->setOption('png:compression-level', '6');
		}

		foreach ($image as $frame) {
			$frame->setImageCompressionQuality($quality);

			if ($depth !== null) {
				$frame->setImageDepth($depth);
			}

			// flattens onto white, as encoders without alpha
			// would show the colors under transparent pixels
			if ($plan->format->isOpaque() === true) {
				$frame->setImageBackgroundColor('white');
				$frame->setImageAlphaChannel(Image::ALPHACHANNEL_REMOVE);
			}
		}

		// the prefix decides the format,
		// not the temp file's name
		$image->writeImages(
			static::name($plan->format) . ':' . $file,
			true
		);
	}

	protected function encodes(Format $format): bool
	{
		$image = new Image();

		try {
			$image->newImage(1, 1, 'white', static::name($format));

			return $image->getImageBlob() !== '';
		} catch (ImagickException) {
			return false;
		}
	}

	protected static function filter(Image $frame, Plan $plan): void
	{
		if ($plan->options->grayscale === true) {
			static::gray($frame);
		}

		if ($plan->options->blur !== null) {
			$frame->blurImage(0, $plan->options->blur);
		}

		// the same kernel as the other drivers
		if ($plan->options->sharpen !== null) {
			$matrix = Sharpen::kernel($plan->options->sharpen);
			$kernel = ImagickKernel::fromMatrix($matrix);

			$frame->morphology(Image::MORPHOLOGY_CONVOLVE, 1, $kernel);
		}
	}

	protected function frame(Image $frame, Plan $plan): void
	{
		$orientation = $this->orientation($plan);
		$resample    = $plan->resample($orientation);
		$decoded     = new Size(
			width:  $frame->getImageWidth(),
			height: $frame->getImageHeight()
		);

		$region = $plan->region($decoded, $orientation);

		// crops only a part, as cropping copies even the whole frame
		if (
			$region->width < $decoded->width ||
			$region->height < $decoded->height
		) {
			$frame->cropImage(
				$region->width,
				$region->height,
				$region->x,
				$region->y
			);

			// resets the page, as the crop would keep its offset into the frame
			$frame->setImagePage(0, 0, 0, 0);
		}

		// ImageMagick's default filter: Lanczos, or Mitchell for alpha and
		// palettes; Lanczos with two lobes, as three take a third longer
		$frame->setImageArtifact('filter:lobes', '2');
		$frame->resizeImage(
			$resample->width,
			$resample->height,
			Image::FILTER_UNDEFINED,
			1
		);

		// web formats show no CMYK
		if ($frame->getImageColorspace() === Image::COLORSPACE_CMYK) {
			static::cmyk($frame);
		}

		$hdr = Hdr::from($plan);

		if ($hdr !== null) {
			$this->tone($frame, $hdr);
		}

		// reserves the room for the code points of the kept signal
		if ($plan->isHdr() === true) {
			$profile = static::srgb();
			$frame->setImageProfile('icc', $profile);
		}

		static::orient($frame, $orientation);
		static::filter($frame, $plan);
		static::strip($frame);
	}

	protected static function gray(Image $frame): void
	{
		$matrix = static::rows(self::LUMA, self::LUMA, self::LUMA);

		$frame->colorMatrixImage($matrix);
		$frame->transformImageColorspace(Image::COLORSPACE_GRAY);
	}

	public function info(): array
	{
		if ($this->isAvailable() === false) {
			return parent::info();
		}

		// such as `ImageMagick 7.1.2-31 Q16-HDRI …`
		$version = explode(' ', (string)Image::getVersion()['versionString']);

		return [
			'library' => 'ImageMagick',
			'version' => $version[1],
		];
	}

	public function isAvailable(): bool
	{
		return
			extension_loaded('imagick') === true &&
			defined(Image::class . '::RESOURCETYPE_LISTLENGTH') === true;
	}

	/**
	 * @param array<int, int> $limits
	 * @return array<int, int>
	 */
	protected static function limit(array $limits): array
	{
		$previous = [];

		foreach ($limits as $type => $value) {
			$limit = Image::getResourceLimit($type);

			$previous[$type] = $limit < PHP_INT_MAX ? (int)$limit : PHP_INT_MAX;

			Image::setResourceLimit($type, $value);
		}

		return $previous;
	}

	/**
	 * @return array<int, int>
	 */
	protected function limits(Plan $plan): array
	{
		$limits = [
			Image::RESOURCETYPE_THREAD => (int)$this->settings['threads']
		];

		/** @var int|null $limit */
		$limit = $this->settings['limit'];

		if ($limit === null) {
			return $limits;
		}

		$source = $plan->source->size();
		$pixels = $source->pixels();

		// at least the limit's square root per side, as libheif decodes
		// the coded image, which can be larger than the clean aperture
		$side = max(
			$source->width,
			$source->height,
			(int)sqrt($limit)
		);

		return $limits + [
			Image::RESOURCETYPE_WIDTH      => $side,
			Image::RESOURCETYPE_HEIGHT     => $side,
			// a larger frame goes to the disk cache, within the disk limit
			Image::RESOURCETYPE_AREA       => $limit + 1,
			// one more, as ImageMagick refuses a list as long as its limit
			Image::RESOURCETYPE_LISTLENGTH => intdiv($limit, $pixels) + 1,
			// room on the disk for `limit` pixels
			// of four 32-bit channels
			Image::RESOURCETYPE_DISK       => $limit * 16,
		];
	}

	protected static function name(Format $format): string
	{
		return strtoupper($format->name);
	}

	protected static function orient(
		Image $frame,
		Orientation $orientation
	): void {
		$turns = $orientation->turns();

		if ($turns > 0) {
			$frame->rotateImage('none', 90 * $turns);
		}

		if ($orientation->isFlipped() === true) {
			$frame->flopImage();
		}

		$frame->setImageOrientation(Image::ORIENTATION_TOPLEFT);
	}

	public function orients(Source $source): bool
	{
		return match ($source->format()) {
			Format::Avif,
			Format::Heic => true,
			default      => false
		};
	}

	/**
	 * @throws LimitException If the image exceeds ImageMagick's resource limits
	 * @throws ProcessException If ImageMagick fails
	 */
	public function process(Plan $plan, string $file): void
	{
		$limits   = $this->limits($plan);
		$previous = static::limit($limits);
		$time     = (int)ini_get('max_execution_time');

		// PHP's timer doesn't stop ImageMagick, so it gets PHP's limit;
		// it stays set, as no later image of the request may take longer,
		// and resetting it to PHP_INT_MAX would overflow its clock
		if ($time > 0) {
			Image::setResourceLimit(Image::RESOURCETYPE_TIME, $time);
		}

		try {
			$image = $this->decode($plan);

			foreach ($image as $frame) {
				$this->frame($frame, $plan);
			}

			$this->encode($image, $plan, $file);
		} catch (ImagickException $exception) {
			$message = 'ImageMagick failed on ' . $plan->source->file . ': ' . $exception->getMessage();

			if (in_array($exception->getCode(), self::LIMITS, true) === true) {
				throw new LimitException(
					message: $message,
					previous: $exception
				);
			}

			throw new ProcessException(
				message: $message,
				previous: $exception
			);
		} finally {
			static::limit($previous);
		}
	}

	protected static function profile(Image $frame): string
	{
		return (string)($frame->getImageProfiles('icc')['icc'] ?? '');
	}

	/**
	 * Three rows for red, green and blue as the matrix
	 * of `colorMatrixImage()`, which keeps alpha
	 *
	 * @param array{float, float, float} ...$rows
	 * @return list<float>
	 */
	protected static function rows(array ...$rows): array
	{
		$matrix = [];

		foreach ($rows as $row) {
			$matrix = [...$matrix, ...$row, 0.0, 0.0];
		}

		return [
			...$matrix,
			0.0, 0.0, 0.0, 1.0, 0.0,
			0.0, 0.0, 0.0, 0.0, 1.0,
		];
	}

	/**
	 * Removes all meta but the color profile
	 */
	protected static function strip(Image $frame): void
	{
		foreach ($frame->getImageProfiles('*', false) as $name) {
			if ($name !== 'icc') {
				$frame->removeImageProfile((string)$name);
			}
		}

		foreach ($frame->getImageProperties('*', false) as $name) {
			$frame->deleteImageProperty((string)$name);
		}
	}

	/**
	 * Hdr's tables as 16-bit lookup images
	 *
	 * @return array{light: Image, gain: Image}
	 */
	protected function tables(Hdr $hdr): array
	{
		return $this->cache(
			'tables ' . $hdr->transfer . ' ' . (string)$hdr->peak,
			static function () use ($hdr): array {
				$tables = [];

				foreach ($hdr->tables() as $name => $values) {
					$steps = array_map(fn (float $value): int => (int)round(65535.0 * $value), $values);
					$table = new Image();

					// a 16-bit PGM
					$table->readImageBlob('P5 ' . count($steps) . ' 1 65535 ' . pack('n*', ...$steps));

					$tables[$name] = $table;
				}

				/** @var array{light: Image, gain: Image} */
				return $tables;
			}
		);
	}

	/**
	 * PQ or HLG as sRGB, without the profile that described the signal
	 */
	protected function tone(Image $frame, Hdr $hdr): void
	{
		$tables   = $this->tables($hdr);
		$channels = Image::CHANNEL_RED | Image::CHANNEL_GREEN | Image::CHANNEL_BLUE;
		$luma     = $hdr->luma();
		$matrix   = $hdr->matrix();
		$rows     = static::rows(...$matrix);

		// gray as three channels for the matrix
		if ($frame->getImageColorspace() === Image::COLORSPACE_GRAY) {
			$frame->transformImageColorspace(Image::COLORSPACE_SRGB);
		}

		// set aside, as composites would blend with it
		$mask = null;

		if ($frame->getImageAlphaChannel() === true) {
			$mask = clone $frame;
			$mask->setImageAlphaChannel(Image::ALPHACHANNEL_EXTRACT);
			$frame->setImageAlphaChannel(Image::ALPHACHANNEL_OPAQUE);
		}

		$frame->clutImage($tables['light'], $channels);

		if ($luma !== null) {
			$weights = static::rows($luma, $luma, $luma);
			$power   = clone $frame;
			$power->colorMatrixImage($weights);
			$power->evaluateImage(Image::EVALUATE_POW, Hdr::OOTF, $channels);

			$frame->compositeImage($power, Image::COMPOSITE_MULTIPLY, 0, 0, $channels);
		}

		// HSB's brightness is the brightest channel
		$gain = clone $frame;
		$gain->transformImageColorspace(Image::COLORSPACE_HSB);
		$gain->separateImageChannel(Image::CHANNEL_BLUE);
		$gain->clutImage($tables['gain']);

		$frame->compositeImage($gain, Image::COMPOSITE_MULTIPLY, 0, 0, $channels);
		$frame->colorMatrixImage($rows);

		// linear light, which the transform encodes as sRGB
		$frame->setImageColorspace(Image::COLORSPACE_RGB);
		$frame->transformImageColorspace(Image::COLORSPACE_SRGB);
		$frame->clampImage();
		$frame->profileImage('icc', null);

		if ($mask !== null) {
			$frame->compositeImage($mask, Image::COMPOSITE_COPYOPACITY, 0, 0);
		}
	}

	protected function tones(): bool
	{
		// fewer bits would band the signal
		return Image::getQuantumDepth()['quantumDepthLong'] >= 16;
	}
}
