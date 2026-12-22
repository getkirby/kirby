<?php

declare(strict_types = 1);

namespace Darkroom;

use Darkroom\Formats\Writer;
use InvalidArgumentException;

/**
 * The computed plan from the thumbnail options
 * with all information a driver needs to generate it
 */
final readonly class Plan
{
	/**
	 * @param bool|list<Meta> $strip
	 */
	protected function __construct(
		public Source $source,
		public Options $options,
		public Rect $crop,
		protected Size $size,
		public Format $format,
		public int $quality,
		public bool $interlace,
		public bool|array $strip,
	) {
	}

	/**
	 * The part to cut and the size to scale it to, both as displayed
	 *
	 * @return array{Rect, Size}
	 */
	protected static function cut(
		Options $options,
		Size $original
	): array {
		if ($options->crop instanceof Rect) {
			if ($options->ratio !== null) {
				throw new InvalidArgumentException(
					message: 'Either a part or a ratio, not both'
				);
			}

			$crop = static::part($options->crop, $original);
			$size = new Size($crop->width, $crop->height);

			// a missing side keeps the part's ratio
			if (
				$options->width === null ||
				$options->height === null
			) {
				return [
					$crop,
					$size->fit($options->width, $options->height)
				];
			}

			// both sides as asked, shrunk into the part
			$size = new Size($options->width, $options->height);

			return [
				$crop,
				$size->fit($crop->width, $crop->height)
			];
		}

		$focus = $options->focus();
		$ratio = $options->ratio;

		if ($focus === null && $ratio === null) {
			return [
				new Rect(0, 0, $original->width, $original->height),
				$original->fit($options->width, $options->height)
			];
		}

		$focus ??= Gravity::Center->focus();

		// cut from the original's size, so all thumb sizes of a ratio show the same part
		if ($ratio !== null) {
			$area = static::shape($ratio, $original->width, $original->height);
			$crop = $focus->place($area, $original);
			$size = $area;

			if ($options->width !== null || $options->height !== null) {
				$size = static::shape($ratio, $options->width, $options->height);
			}

			return [
				$crop,
				$size->fit($crop->width, $crop->height)
			];
		}

		// a missing side makes a square
		$size = new Size(
			$options->width ?? $options->height ?? $original->width,
			$options->height ?? $options->width ?? $original->height
		);
		$area = $original->crop($size);
		$crop = $focus->place($area, $original);

		return [
			$crop,
			$size->fit($crop->width, $crop->height)
		];
	}

	public static function for(
		Source $source,
		Options $options,
		Defaults $defaults = new Defaults()
	): static {
		$input    = $source->format();
		$original = $source->size();
		$output   = $options->format ?? $defaults->format ?? $input;

		[$crop, $size] = static::cut($options, $original);

		return new static(
			source:    $source,
			options:   $options,
			crop:      $crop,
			size:      $size,
			format:    $output,
			quality:   $options->quality ?? $defaults->quality ?? Defaults::QUALITY,
			interlace: $options->interlace ?? $defaults->interlace ?? Defaults::INTERLACE,
			strip:     $options->strip ?? $defaults->strip ?? Defaults::STRIP
		);
	}

	/**
	 * The plan for the source's gain map image, which covers the
	 * same picture: the same part and size at the map's resolution,
	 * blurred alike, but not sharpened
	 */
	public function gainmap(Source $map): static
	{
		$original = $this->source->size();
		$scaled   = $map->size();

		// rounds the edges, so the part stays inside the map
		$left   = static::rescale($this->crop->x, $original->width, $scaled->width);
		$top    = static::rescale($this->crop->y, $original->height, $scaled->height);
		$right  = static::rescale($this->crop->x + $this->crop->width, $original->width, $scaled->width);
		$bottom = static::rescale($this->crop->y + $this->crop->height, $original->height, $scaled->height);
		$crop   = new Rect(
			x:      min($left, $scaled->width - 1),
			y:      min($top, $scaled->height - 1),
			width:  max($right - $left, 1),
			height: max($bottom - $top, 1)
		);

		$width  = static::rescale($this->size->width, $original->width, $scaled->width);
		$height = static::rescale($this->size->height, $original->height, $scaled->height);
		$size   = new Size(
			min(max($width, 1), $crop->width),
			min(max($height, 1), $crop->height)
		);

		$blur = $this->options->blur;

		if ($blur !== null) {
			$blur = max(static::rescale($blur, $original->width, $scaled->width), 1);
		}

		$options = new Options(
			blur:      $blur,
			grayscale: $this->options->grayscale
		);

		return new static(
			source:    $map,
			options:   $options,
			crop:      $crop,
			size:      $size,
			format:    $this->format,
			quality:   $this->quality,
			interlace: $this->interlace,
			strip:     true
		);
	}

	/**
	 * Whether the thumb keeps the source's pixels as they are,
	 * so that `Darkroom::strip()` can make it without decoding
	 */
	public function isCopy(): bool
	{
		$original = $this->source->size();
		$input    = $this->source->format();
		$options  = $this->options;

		// thumbs never scale up, so one at full size isn't cropped
		return
			$this->size->width === $original->width &&
			$this->size->height === $original->height &&
			$this->format === $input &&
			$options->blur === null &&
			$options->sharpen === null &&
			$options->grayscale === false &&
			$options->quality === null &&
			$options->interlace === null;
	}

	/**
	 * Whether the thumb keeps the source's HDR signal (PQ or HLG),
	 * as its format carries it; other formats get it tone-mapped
	 */
	public function isHdr(): bool
	{
		$writer = Writer::for($this->format);

		return $this->source->isHdr() === true && $writer::HDR === true;
	}

	/**
	 * The size to ask a JPEG decoder for, so it decodes at
	 * the smallest scale M/8 that covers 1.5 × `::scale()`
	 */
	public function jpegSize(): Size
	{
		$size = $this->source->size();
		$size = $this->source->orientation()->apply($size);

		if ($size->pixels() === 0) {
			return $size;
		}

		$scale = $this->scale();

		$eighths = (int)min(8, max(
			ceil(12 * $scale->width / $size->width),
			ceil(12 * $scale->height / $size->height)
		));

		// half an eighth below M/8, so decoders that round to the
		// nearest eighth and those that round up both pick M/8
		return new Size(
			max($scale->width, (int)ceil($size->width * (2 * $eighths - 1) / 16)),
			max($scale->height, (int)ceil($size->height * (2 * $eighths - 1) / 16))
		);
	}

	/**
	 * Identifies the thumb apart from its format:
	 * plans that make the same image from a source share it
	 */
	public function key(): Key
	{
		return Key::for($this);
	}

	/**
	 * @throws InvalidArgumentException For a part outside the image
	 */
	protected static function part(Rect $part, Size $size): Rect
	{
		if (
			$part->x < 0 ||
			$part->y < 0 ||
			$part->width < 1 ||
			$part->height < 1 ||
			$part->x + $part->width > $size->width ||
			$part->y + $part->height > $size->height
		) {
			throw new InvalidArgumentException(
				message: 'Crop outside the image'
			);
		}

		return $part;
	}

	/**
	 * The rectangle to cut from the decoded image before `$orientation` is
	 * applied; `$decoded` is its size if loaded smaller, at least `::scale()`
	 */
	public function region(
		Size|null $decoded = null,
		Orientation|null $orientation = null
	): Rect {
		$orientation ??= $this->source->orientation();
		$original      = $this->source->size();
		$target        = $original;

		if ($decoded !== null) {
			$target = $orientation->apply($decoded);
		}

		$x = static::rescale($this->crop->x, $original->width, $target->width);
		$y = static::rescale($this->crop->y, $original->height, $target->height);

		$width  = static::rescale($this->crop->width, $original->width, $target->width);
		$height = static::rescale($this->crop->height, $original->height, $target->height);

		$rect = new Rect(
			x:      min($x, $target->width - $width),
			y:      min($y, $target->height - $height),
			width:  $width,
			height: $height
		);

		return $orientation->map($rect, $target);
	}

	/**
	 * The size to scale the region to, before `$orientation` is applied
	 */
	public function resample(Orientation|null $orientation = null): Size
	{
		$orientation ??= $this->source->orientation();

		return $orientation->apply($this->size);
	}

	protected static function rescale(
		int $value,
		int $from,
		int $to
	): int {
		if ($from === 0) {
			return 0;
		}

		return (int)round($value * $to / $from);
	}

	/**
	 * The size to load the whole source at, before `$orientation` is applied
	 */
	public function scale(Orientation|null $orientation = null): Size
	{
		$orientation ??= $this->source->orientation();
		$original      = $this->source->size();
		$scale    = new Size(
			static::rescale($original->width, $this->crop->width, $this->size->width),
			static::rescale($original->height, $this->crop->height, $this->size->height)
		);

		return $orientation->apply($scale);
	}

	/**
	 * The largest size with the ratio that fits
	 * `$width` × `$height`; `null` leaves a side open
	 */
	protected static function shape(
		float $ratio,
		int|null $width,
		int|null $height
	): Size {
		$wide = (float)($width ?? PHP_INT_MAX);
		$tall = (float)($height ?? PHP_INT_MAX);

		return new Size(
			max(1, (int)round(min($wide, $tall * $ratio))),
			max(1, (int)round(min($tall, $wide / $ratio)))
		);
	}

	public function size(): Size
	{
		return $this->size;
	}

	public function toArray(): array
	{
		return [
			'quality'   => $this->quality,
			'format'    => $this->format->extension(),
			'interlace' => $this->interlace,
			'strip'     => is_array($this->strip) === true ? array_column($this->strip, 'value') : $this->strip,
			...$this->options->toArray(),
		];
	}
}
