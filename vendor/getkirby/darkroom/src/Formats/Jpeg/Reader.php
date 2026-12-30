<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Jpeg;

use Darkroom\Containers\Bytes;
use Darkroom\Formats\Header;
use Darkroom\Formats\Reader as Base;
use Darkroom\Meta\Exif;
use Darkroom\Orientation;
use Darkroom\Size;
use Generator;

/**
 * @internal
 */
final class Reader extends Base
{
	/**
	 * Adobe's gain map namespace, which decoders
	 * look for in the primary image's XMP as well
	 */
	public const string ADOBE = 'http://ns.adobe.com/hdr-gain-map/1.0/';

	/**
	 * Apple's gain map namespace, whose
	 * headroom is in the primary image's EXIF data
	 */
	public const string APPLE = 'http://ns.apple.com/HDRGainMap/1.0/';

	/**
	 * What a gain map image declares itself by
	 */
	public const array GAINMAP = [
		self::ADOBE,
		self::ISO,
		self::APPLE,
	];

	/**
	 * The start of an APP2 segment of the color profile
	 */
	public const string ICC = "ICC_PROFILE\0";

	/**
	 * The start of an APP2 segment of ISO 21496-1 gain map metadata
	 */
	public const string ISO = "urn:iso:std:iso:ts:21496:-1\0";

	/**
	 * The start of image
	 */
	public const string SIGNATURE = "\xFF\xD8";

	/**
	 * The start of an APP1 segment of XMP
	 */
	public const string XMP = "http://ns.adobe.com/xap/1.0/\0";

	/**
	 * The first of `GAINMAP` that the image at `$offset`
	 * declares itself a gain map by, if any
	 *
	 * @param resource $handle
	 */
	public static function declaration(
		$handle,
		int $offset,
		int $size
	): string|null {
		Bytes::seek($handle, $offset);

		// at most 1 MB, which covers the segments before the image data
		$data = Bytes::bytes($handle, $size);

		if (str_starts_with($data, self::SIGNATURE) === false) {
			return null;
		}

		foreach (self::GAINMAP as $declaration) {
			if (str_contains($data, $declaration) === true) {
				return $declaration;
			}
		}

		return null;
	}

	/**
	 * The first `Exif` APP1 segment
	 */
	public function exif(): string
	{
		foreach ($this->segments() as $marker => $length) {
			if (
				$marker === 0xE1 &&
				Exif::marker($this->handle) === true
			) {
				return Bytes::bytes($this->handle, $length - 6);
			}
		}

		return '';
	}

	/**
	 * The gain map image after the primary one, if Adobe's or ISO's
	 * metadata declares it; Apple's needs the primary image's EXIF data
	 */
	public function gainmap(): string
	{
		foreach ($this->segments() as $marker => $length) {
			if ($marker !== 0xE2) {
				continue;
			}

			$data  = Bytes::bytes($this->handle, $length);
			$index = Mpf::from($data);

			if ($index === null) {
				continue;
			}

			// the offsets count from the index's TIFF header
			$tiff = (int)ftell($this->handle) - strlen($data) + strlen(Mpf::SIGNATURE);

			foreach (array_slice($index->images, 1) as [$size, $offset]) {
				$declaration = self::declaration($this->handle, $tiff + $offset, $size);

				if ($declaration === self::ADOBE || $declaration === self::ISO) {
					Bytes::seek($this->handle, $tiff + $offset);

					return (string)stream_get_contents($this->handle, $size);
				}
			}

			return '';
		}

		return '';
	}

	/**
	 * Size from the first frame header,
	 * orientation from the first `Exif` APP1 segment
	 */
	public function header(): Header
	{
		$size        = null;
		$orientation = null;

		foreach ($this->segments() as $marker => $length) {
			if (
				$marker === 0xE1 &&
				$orientation === null &&
				Exif::marker($this->handle) === true
			) {
				$orientation = Exif::orientation($this->handle);
			}

			// SOF0–SOF15 except DHT, JPG and DAC: precision, height, width
			if (
				$size === null &&
				$marker >= 0xC0 &&
				$marker <= 0xCF &&
				in_array($marker, [0xC4, 0xC8, 0xCC], true) === false
			) {
				$frame = Bytes::bytes($this->handle, min($length, 5));
				$size  = new Size(0, 0);

				if (strlen($frame) === 5) {
					$width  = Bytes::int(substr($frame, 3, 2));
					$height = Bytes::int(substr($frame, 1, 2));
					$size   = new Size($width, $height);
				}
			}

			if ($size !== null && $orientation !== null) {
				break;
			}
		}

		return new Header(
			$size ?? new Size(0, 0),
			$orientation ?? Orientation::None
		);
	}

	/**
	 * The profile joined from the `ICC_PROFILE` APP2 segments
	 */
	public function icc(): string
	{
		$chunks = [];
		$total  = 0;

		foreach ($this->segments() as $marker => $length) {
			if ($marker !== 0xE2 || $length < 14) {
				continue;
			}

			$head = Bytes::bytes($this->handle, 14);

			if (str_starts_with($head, self::ICC) === false) {
				continue;
			}

			// the segment's sequence number, counted from 1
			$number = ord($head[12] ?? "\0");
			$total += $length - 14;

			if ($total > Bytes::LIMIT) {
				return '';
			}

			$chunks[$number] = Bytes::bytes($this->handle, $length - 14);
		}

		ksort($chunks);

		$profile = implode('', $chunks);

		return self::profile($profile);
	}

	/**
	 * The XMP, ISO 21496-1 and color profile
	 * segments, with which a gain map image describes itself
	 */
	public function metadata(): string
	{
		$segments = '';

		foreach ($this->segments() as $marker => $length) {
			$data = Bytes::bytes($this->handle, $length);
			$xmp  = $marker === 0xE1 && str_starts_with($data, self::XMP) === true;
			$iso  = $marker === 0xE2 && str_starts_with($data, self::ISO) === true;
			$icc  = $marker === 0xE2 && str_starts_with($data, self::ICC) === true;

			if (
				$xmp === true ||
				$iso === true ||
				$icc === true
			) {
				$segments .= "\xFF" . chr($marker) . pack('n', $length + 2) . $data;
			}
		}

		return $segments;
	}

	/**
	 * Marker and data length of each segment before the scan,
	 * skipping stray bytes between segments as decoders do
	 *
	 * @return Generator<int, int>
	 */
	protected function segments(): Generator
	{
		rewind($this->handle);

		if (fread($this->handle, 2) !== self::SIGNATURE) {
			return;
		}

		$next  = (int)ftell($this->handle);
		$skips = 0;

		for ($step = 0; $step < Bytes::STEPS; $step++) {
			// the marker, then a length that counts its own two bytes
			$head  = (string)fread($this->handle, 4);
			$next += 4;

			// skips fill and stray bytes
			while (
				strlen($head) === 4 &&
				($head[0] !== "\xFF" || $head[1] === "\xFF" || $head[1] === "\0") &&
				$skips++ < Bytes::LIMIT
			) {
				$head = substr($head, 1) . (string)fread($this->handle, 1);
				$next++;
			}

			$marker = ord($head[1] ?? "\0");
			$length = Bytes::int(substr($head, 2)) - 2;

			// stops without a marker, at the start of scan or at the end of image
			if (
				strlen($head) < 4 ||
				in_array($marker, [0x00, 0xFF, 0xDA, 0xD9], true) === true ||
				$length < 0
			) {
				return;
			}

			$next += $length;

			yield $marker => $length;

			if (ftell($this->handle) !== $next) {
				fseek($this->handle, $next);
			}
		}
	}
}
