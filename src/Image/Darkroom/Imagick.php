<?php

namespace Kirby\Image\Darkroom;

use Exception;
use Imagick as Image;
use Kirby\Filesystem\F;
use Kirby\Image\Darkroom;
use Kirby\Image\Focus;

/**
 * Imagick darkroom driver
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     5.1.0
 */
class Imagick extends Darkroom
{
	// animated AVIF needs ImageMagick 7.1.2-19 with libheif 1.20,
	// older versions write a still image per frame
	protected static array $animatableTypes = ['gif', 'webp'];

	protected function autoOrient(Image $image): Image
	{
		switch ($image->getImageOrientation()) {
			case Image::ORIENTATION_TOPLEFT:
				break;
			case Image::ORIENTATION_TOPRIGHT:
				$image->flopImage();
				break;
			case Image::ORIENTATION_BOTTOMRIGHT:
				$image->rotateImage('#000', 180);
				break;
			case Image::ORIENTATION_BOTTOMLEFT:
				$image->flopImage();
				$image->rotateImage('#000', 180);
				break;
			case Image::ORIENTATION_LEFTTOP:
				$image->flopImage();
				$image->rotateImage('#000', -90);
				break;
			case Image::ORIENTATION_RIGHTTOP:
				$image->rotateImage('#000', 90);
				break;
			case Image::ORIENTATION_RIGHTBOTTOM:
				$image->flopImage();
				$image->rotateImage('#000', 90);
				break;
			case Image::ORIENTATION_LEFTBOTTOM:
				$image->rotateImage('#000', -90);
				break;
			default: // Invalid orientation
				break;
		}

		$image->setImageOrientation(Image::ORIENTATION_TOPLEFT);
		return $image;
	}

	/**
	 * Applies the blur settings
	 */
	protected function blur(Image $image, array $options): Image
	{
		if ($options['blur'] !== false) {
			$image->blurImage(0.0, $options['blur']);
		}

		return $image;
	}

	/**
	 * Gives every frame of an animation the full canvas,
	 * as GIF and WebP store only the changed area
	 */
	protected function coalesce(Image $image): Image
	{
		if ($image->getNumberImages() > 1) {
			return $image->coalesceImages();
		}

		return $image;
	}

	/**
	 * Returns additional default parameters for imagemagick
	 */
	protected function defaults(): array
	{
		return parent::defaults() + [
			'interlace' => false,
			'profiles'  => ['icc', 'icm'],
			'threads'   => 1,
		];
	}

	/**
	 * Applies the correct settings for grayscale images
	 */
	protected function grayscale(Image $image, array $options): Image
	{
		if ($options['grayscale'] === true) {
			// converts the pixels, not just the colorspace
			// (palette images like GIFs would keep their colors)
			$image->transformImageColorspace(Image::COLORSPACE_GRAY);
		}

		return $image;
	}

	/**
	 * Applies the correct settings for interlaced JPEGs if
	 * activated via options
	 */
	protected function interlace(Image $image, array $options): Image
	{
		if ($options['interlace'] === true) {
			$image->setInterlaceScheme(Image::INTERLACE_LINE);
		}

		return $image;
	}

	/**
	 * Shrinks animated gifs again after coalescing
	 *
	 * @since 5.6.2
	 */
	protected function optimize(Image $image, string $file, array $options): Image
	{
		// other formats ignore the canvas offset
		// of trimmed frames and would crop the image
		$format = strtolower($options['format'] ?? F::extension($file));

		if ($format === 'gif' && $image->getNumberImages() > 1) {
			return $image->optimizeImageLayers();
		}

		return $image;
	}

	/**
	 * Creates and runs the full imagemagick command
	 * to process the image
	 *
	 * @throws Exception
	 */
	public function process(string $file, array $options = []): array
	{
		$options = $this->preprocess($file, $options);

		// formats without animation only get the first frame,
		// otherwise Imagick writes a numbered file per frame
		$input = $this->isAnimatable($file, $options) === true ? $file : $file . '[0]';

		$image = new Image($input);
		$image = $this->threads($image, $options);
		$image = $this->interlace($image, $options);
		$image = $this->coalesce($image);

		foreach ($image as $frame) {
			$frame = $this->grayscale($frame, $options);
			$frame = $this->autoOrient($frame);
			$frame = $this->resize($frame, $options);
			$frame = $this->quality($frame, $options);
			$frame = $this->blur($frame, $options);
			$frame = $this->sharpen($frame, $options);
			$frame = $this->strip($frame, $options);
		}

		$image = $this->optimize($image, $file, $options);

		if ($this->save($image, $file, $options) === false) {
			// @codeCoverageIgnoreStart
			throw new Exception(message: 'The imagemagick result could not be generated');
			// @codeCoverageIgnoreEnd
		}

		return $options;
	}

	/**
	 * Applies the correct JPEG compression quality settings
	 */
	protected function quality(Image $image, array $options): Image
	{
		$image->setImageCompressionQuality($options['quality']);
		return $image;
	}

	/**
	 * Creates the correct options to crop or resize the image
	 * and translates the crop positions for imagemagick
	 */
	protected function resize(Image $image, array $options): Image
	{
		if ($crop = $options['crop'] ?? null) {
			$downscale = $this->downscale($options);
			$image->resizeImage(
				$downscale->width(),
				$downscale->height(),
				Image::FILTER_LANCZOS,
				1
			);

			if ($focus = Focus::coords(
				$crop,
				$downscale->width(),
				$downscale->height(),
				$options['width'],
				$options['height']
			)) {
				$image->cropImage(
					$options['width'],
					$options['height'],
					$focus['x1'],
					$focus['y1']
				);

				// drop the canvas offset left by the crop (like `+repage`)
				$image->setImagePage(0, 0, 0, 0);
			}

			return $image;
		}

		$image->resizeImage(
			$options['width'],
			$options['height'],
			Image::FILTER_LANCZOS,
			1,
			true
		);

		return $image;
	}

	/**
	 * Creates the option for the output file
	 */
	protected function save(Image $image, string $file, array $options): bool
	{
		$format = strtolower($options['format'] ?? F::extension($file));

		// AVIF and JPEG XL read the wand's quality, not the image's;
		// PNG would read it as zlib level, filter and strategy
		if ($format !== 'png') {
			$image->setCompressionQuality($options['quality']);
		}

		// the `format:` prefix wins over the file extension
		// when writing to the original path
		if ($options['format'] !== null) {
			$file = $options['format'] . ':' . $file;
		}

		return $image->writeImages($file, true);
	}

	/**
	 * Applies sharpening if activated in the options.
	 */
	protected function sharpen(Image $image, array $options): Image
	{
		if (is_int($options['sharpen']) === false) {
			return $image;
		}

		$amount = max(1, min(100, $options['sharpen'])) / 100;
		$image->sharpenImage(0.0, $amount);

		return $image;
	}

	/**
	 * Removes all metadata but ICC profiles from the image
	 */
	protected function strip(Image $image, array $options): Image
	{
		// strip all profiles but the ICC profile
		$profiles = $image->getImageProfiles('*', false);

		foreach ($profiles as $profile) {
			if (in_array($profile, $options['profiles'] ?? [], true) === false) {
				$image->removeImageProfile($profile);
			}
		}

		// strip all properties
		$properties = $image->getImageProperties('*', false);

		foreach ($properties as $property) {
			$image->deleteImageProperty($property);
		}

		return $image;
	}

	/**
	 * Sets thread limit
	 */
	protected function threads(Image $image, array $options): Image
	{
		$image->setResourceLimit(
			Image::RESOURCETYPE_THREAD,
			$options['threads']
		);
		return $image;
	}
}
