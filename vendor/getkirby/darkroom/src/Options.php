<?php

declare(strict_types = 1);

namespace Darkroom;

use InvalidArgumentException;

/**
 * Target specifications for the thumbnail
 */
final readonly class Options extends Defaults
{
	/**
	 * @param $ratio Width by height of the part to cut, placed by `$crop`
	 * @param $crop Gravity name, `x% y%` or the part in pixels
	 * @param $blur Gaussian sigma in output pixels, 1–100
	 * @param $sharpen Amount, 1–100
	 * @param $quality SSIMULACRA2 score, 1–100
	 * @param bool|list<Meta>|null $strip The EXIF categories the thumb strips; `true` all, `false` none
	 */
	public function __construct(
		public int|null $width = null,
		public int|null $height = null,
		public float|null $ratio = null,
		public Rect|string|null $crop = null,
		public int|null $blur = null,
		public bool $grayscale = false,
		public int|null $sharpen = null,
		int|null $quality = null,
		Format|null $format = null,
		bool|null $interlace = null,
		bool|array|null $strip = null,
	) {
		parent::__construct(
			quality:   $quality,
			format:    $format,
			interlace: $interlace,
			strip:     $strip
		);
	}

	public function focus(): Focus|null
	{
		if (is_string($this->crop) === false) {
			return null;
		}

		return Focus::from($this->crop);
	}

	/**
	 * From an array, defaults or a plan's key, also as a string
	 *
	 * @throws InvalidArgumentException For an invalid option or key
	 */
	public static function from(Defaults|Key|array|string $options): static
	{
		if ($options instanceof static) {
			return $options;
		}

		if ($options instanceof Defaults) {
			$options = $options->toArray();
		}

		if (is_string($options) === true) {
			$options = Key::from($options);
		}

		if ($options instanceof Key) {
			return $options->toOptions();
		}

		$defaults  = Defaults::from($options);
		$grayscale = $options['grayscale'] ?? $options['greyscale'] ?? $options['bw'] ?? null;
		$blur      = $options['blur'] ?? null;
		$sharpen   = $options['sharpen'] ?? null;

		unset($options['greyscale'], $options['bw']);

		return new static(
			width:     static::number('width', $options['width'] ?? null),
			height:    static::number('height', $options['height'] ?? null),
			ratio:     static::ratio($options['ratio'] ?? null),
			crop:      static::position($options['crop'] ?? null),
			blur:      static::number('blur', $blur === true ? 10 : $blur, 100),
			grayscale: static::flag('grayscale', $grayscale) === true,
			sharpen:   static::number('sharpen', $sharpen === true ? 50 : $sharpen, 100),
			quality:   $defaults->quality,
			format:    $defaults->format,
			interlace: $defaults->interlace,
			strip:     $defaults->strip
		);
	}

	/**
	 * @throws InvalidArgumentException For an invalid crop
	 */
	protected static function position(mixed $position): Rect|string|null
	{
		if (in_array($position, [null, '', false, 0], true) === true) {
			return null;
		}

		if ($position === true) {
			return Gravity::Center->value;
		}

		if ($position instanceof Gravity) {
			return $position->value;
		}

		if ($position instanceof Focus) {
			return (string)$position;
		}

		if ($position instanceof Rect) {
			return $position;
		}

		if (is_string($position) === false) {
			static::error('crop', $position);
		}

		Focus::from($position);

		return $position;
	}

	/**
	 * A number or `width/height`
	 *
	 * @throws InvalidArgumentException For an invalid ratio
	 */
	protected static function ratio(mixed $ratio): float|null
	{
		if (in_array($ratio, [null, '', false], true) === true) {
			return null;
		}

		$number = filter_var($ratio, FILTER_VALIDATE_FLOAT);

		if (
			is_string($ratio) === true &&
			preg_match('!^(\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$!D', $ratio, $match) === 1 &&
			(float)$match[2] > 0.0
		) {
			$number = (float)$match[1] / (float)$match[2];
		}

		if (
			$number === false ||
			$ratio === true ||
			$number < 0.0 ||
			is_finite($number) === false
		) {
			static::error('ratio', $ratio);
		}

		return $number > 0.0 ? $number : null;
	}

	/**
	 * The same options in another format
	 */
	public function to(Format $format): static
	{
		if ($this->format === $format) {
			return $this;
		}

		return new static(
			width:     $this->width,
			height:    $this->height,
			ratio:     $this->ratio,
			crop:      $this->crop,
			blur:      $this->blur,
			grayscale: $this->grayscale,
			sharpen:   $this->sharpen,
			quality:   $this->quality,
			format:    $format,
			interlace: $this->interlace,
			strip:     $this->strip
		);
	}

	public function toArray(): array
	{
		$array = [
			...parent::toArray(),
			'width'     => $this->width,
			'height'    => $this->height,
			'ratio'     => $this->ratio,
			'crop'      => $this->crop,
			'blur'      => $this->blur,
			'grayscale' => $this->grayscale === true ? true : null,
			'sharpen'   => $this->sharpen,
		];

		return array_filter($array, fn ($value) => $value !== null);
	}
}
