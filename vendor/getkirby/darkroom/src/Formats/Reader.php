<?php

declare(strict_types = 1);

namespace Darkroom\Formats;

use Darkroom\Containers\Bytes;
use Darkroom\Format;
use Darkroom\Rect;

/**
 * Reads an image's header from an open file, which it closes when done
 *
 * @internal
 */
abstract class Reader
{
	/**
	 * The CICP code points libheif reports for a file without any
	 */
	public const array UNSPECIFIED = [2, 2, 2, 1];

	/**
	 * @param resource $handle
	 */
	final public function __construct(
		protected $handle,
		public readonly Format|null $format = null
	) {
	}

	public function __destruct()
	{
		fclose($this->handle);
	}

	public function canvas(): Rect|null
	{
		return null;
	}

	/**
	 * The CICP code points (H.273): primaries,
	 * transfer, matrix and full range flag
	 *
	 * @return array{int, int, int, int}
	 */
	public function cicp(): array
	{
		return self::UNSPECIFIED;
	}

	public function exif(): string
	{
		return '';
	}

	/**
	 * @return class-string<Reader>
	 */
	public static function for(Format $format): string
	{
		return match ($format) {
			Format::Avif,
			Format::Heic => Heif\Reader::class,
			Format::Gif  => Gif\Reader::class,
			Format::Jpeg => Jpeg\Reader::class,
			Format::Jxl  => Jxl\Reader::class,
			Format::Png  => Png\Reader::class,
			Format::Webp => Webp\Reader::class,
		};
	}

	/**
	 * The gain map image, if the format stores it as an image file
	 */
	public function gainmap(): string
	{
		return '';
	}

	abstract public function header(): Header;

	public function icc(): string
	{
		return '';
	}

	public function isAnimated(): bool
	{
		return false;
	}

	/**
	 * The reader for the file's format
	 */
	public static function open(string $file): self|null
	{
		// fopen() throws for an empty path
		$handle = $file === '' ? false : @fopen($file, 'rb');

		if ($handle === false) {
			return null;
		}

		// silenced, as a directory opens but can't be read
		$format = Format::detect((string)@fread($handle, 64));

		if ($format === null) {
			fclose($handle);
			return null;
		}

		$reader = self::for($format);

		return new $reader($handle, $format);
	}

	/**
	 * The brightest light in cd/m²: the content's most,
	 * else the mastering display's; `null` without either
	 */
	public function peak(): float|null
	{
		return null;
	}

	/**
	 * The ICC profile at the start of the data, cut to its length
	 */
	public static function profile(string $data): string
	{
		$length = Bytes::int(substr($data, 0, 4));

		// at least the 128-byte header and tag count, with the `acsp` signature
		if (
			$length < 132 ||
			$length > strlen($data) ||
			substr($data, 36, 4) !== 'acsp'
		) {
			return '';
		}

		return substr($data, 0, $length);
	}
}
