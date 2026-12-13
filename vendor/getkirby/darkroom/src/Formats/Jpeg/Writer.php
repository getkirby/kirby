<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Jpeg;

use Darkroom\Containers\Bytes;
use Darkroom\Formats\Writer as Base;

/**
 * @internal
 */
final class Writer extends Base
{
	/**
	 * The most bytes of data in a segment, after its length
	 */
	protected const int DATA = 65533;

	/**
	 * ISO 21496-1 gain map metadata's version in the
	 * primary image: minimum and writer version 0
	 */
	protected const string ISO = Reader::ISO . "\0\0\0\0";
	public const bool ORIENTS = true;

	/**
	 * XMP with nothing but Adobe's gain map version
	 */
	protected const string VERSION =
		Reader::XMP .
		'<x:xmpmeta xmlns:x="adobe:ns:meta/">' .
		'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">' .
		'<rdf:Description rdf:about="" xmlns:hdrgm="' . Reader::ADOBE . '" hdrgm:Version="1.0"/>' .
		'</rdf:RDF></x:xmpmeta>';

	/**
	 * Where segments go: after the start of image and JFIF, which come first
	 */
	protected static function after(string $jpeg): int
	{
		$jfif = substr($jpeg, 2, 2) === "\xFF\xE0";

		return $jfif === true ? 4 + Bytes::int(substr($jpeg, 4, 2)) : 2;
	}

	/**
	 * Copies the index's other images after the primary one, which
	 * ends here, and points the index to their new positions
	 *
	 * @param resource $handle
	 * @param resource $out
	 * @param $start The primary image's position in `$out`
	 * @param $end The primary image's end in `$handle`
	 * @param $from The index's TIFF header in `$handle`
	 * @param $to The index's TIFF header in `$out`
	 */
	protected static function append(
		$handle,
		$out,
		int $start,
		int $end,
		Mpf $index,
		int $from,
		int $to
	): void {
		$length = (int)ftell($out) - $start;
		$images = [[$length, 0]];

		foreach (array_slice($index->images, 1) as [$size, $offset]) {
			$position = (int)ftell($out);
			$begin    = $from + $offset;

			// an image that the primary one's data already took in, as its end
			// of image is missing, stays out instead of being copied twice
			if ($begin >= $end) {
				Bytes::copy($handle, $out, $begin, $begin + $size);
			}

			$copied   = (int)ftell($out) - $position;
			$images[] = [$copied, $position - $to];
		}

		$index->write($out, $to, $images);
	}

	/**
	 * The index of the images from the APP2 segment just read
	 * if one of them is a gain map, with what that one declares itself by
	 *
	 * @param resource $handle
	 * @return array{Mpf, string}|null
	 */
	protected static function index($handle, string $data): array|null
	{
		$index    = Mpf::from($data);
		$position = (int)ftell($handle);
		$tiff     = $position - strlen($data) + strlen(Mpf::SIGNATURE);
		$found    = null;

		foreach (array_slice($index?->images ?? [], 1) as [$size, $offset]) {
			$found = Reader::declaration($handle, $tiff + $offset, $size);

			if ($found !== null) {
				break;
			}
		}

		Bytes::seek($handle, $position);

		if ($index === null || $found === null) {
			return null;
		}

		return [$index, $found];
	}

	/**
	 * The thumb followed by its gain map's thumb, with an index of both;
	 * the map gets the metadata of the source's map image, `$source`
	 */
	public static function join(
		string $thumb,
		string $map,
		string $source
	): string {
		$handle = fopen('php://memory', 'w+b');

		if ($handle === false) {
			return $thumb;
		}

		fwrite($handle, $source);

		$reader = new Reader($handle);
		$own    = $reader->metadata();
		$base   = '';

		// decoders look for the versions of the map's metadata in the primary image
		if (str_contains($own, Reader::ADOBE) === true) {
			$base .= self::segment(0xE1, self::VERSION);
		}

		if (str_contains($own, Reader::ISO) === true) {
			$base .= self::segment(0xE2, self::ISO);
		}

		$at  = self::after($map);
		$map = substr_replace($map, $own, $at, 0);

		// the offsets count from the index's TIFF header
		$at      = self::after($thumb);
		$blank   = Mpf::data([[0, 0], [0, 0]]);
		$primary = strlen($thumb) + strlen($base) + 4 + strlen($blank);
		$tiff    = $at + strlen($base) + 4 + strlen(Mpf::SIGNATURE);
		$data    = Mpf::data([[$primary, 0], [strlen($map), $primary - $tiff]]);
		$index   = self::segment(0xE2, $data);
		$thumb   = substr_replace($thumb, $base . $index, $at, 0);

		return $thumb . $map;
	}

	/**
	 * The profile split into `ICC_PROFILE` APP2 segments
	 */
	protected static function profile(string $profile): string
	{
		if ($profile === '') {
			return '';
		}

		// leaves room for the `ICC_PROFILE` signature, sequence number and count
		$parts    = str_split($profile, self::DATA - 14);
		$count    = chr(count($parts));
		$segments = '';

		foreach ($parts as $index => $part) {
			$segment   = self::segment(0xE2, Reader::ICC . chr($index + 1) . $count . $part);
			$segments .= $segment;
		}

		return $segments;
	}

	/**
	 * Copies the bytes up to the next marker, or skips them without `$out`
	 *
	 * @param resource $handle
	 * @param resource|null $out
	 */
	protected static function scan($handle, $out): void
	{
		while (($block = (string)fread($handle, 8192)) !== '') {
			// reads on past a trailing 0xFF, as the next
			// byte decides whether it starts a marker
			while (str_ends_with($block, "\xFF") === true && ($byte = (string)fread($handle, 1)) !== '') {
				$block .= $byte;
			}

			// 0xFF starts a marker unless a stuffed zero,
			// a restart marker or a fill byte follows
			$found = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $block, $match, PREG_OFFSET_CAPTURE);
			$end   = $found === 1 ? $match[0][1] : strlen($block);

			if ($out !== null) {
				fwrite($out, substr($block, 0, $end));
			}

			// rewinds to the marker for the caller
			if ($found === 1) {
				fseek($handle, $end - strlen($block), SEEK_CUR);
				return;
			}
		}
	}

	/**
	 * The segment with its marker and length, which counts its own two bytes
	 */
	protected static function segment(int $marker, string $data): string
	{
		if (strlen($data) > self::DATA) {
			return '';
		}

		return "\xFF" . chr($marker) . pack('n', strlen($data) + 2) . $data;
	}

	/**
	 * Keeps JFIF without its thumbnail, the color profile, Adobe's
	 * color transform and a gain map with what announces it,
	 * and writes the meta after JFIF
	 *
	 * @param resource $handle
	 * @param resource $out
	 */
	public static function write(
		$handle,
		$out,
		string $exif = '',
		string|null $icc = null
	): void {
		$own   = $icc === null;
		$app1  = $exif === '' ? '' : self::segment(0xE1, "Exif\0\0" . $exif);
		$after = $app1 . self::profile($icc ?? '');
		$scan  = false;
		$start = (int)ftell($out);
		$mpf   = null;

		Bytes::seek($handle, 2);
		fwrite($out, Reader::SIGNATURE);

		while (true) {
			// copies the entropy-coded data after a start of scan, else skips stray bytes
			self::scan($handle, $scan === true ? $out : null);

			// the end of the file counts as end of image;
			// the length counts its own two bytes
			$head   = (string)fread($handle, 4);
			$marker = ord($head[1] ?? "\xD9");
			$length = Bytes::int(substr($head, 2)) - 2;

			if ($marker === 0xD9) {
				fwrite($out, "\xFF\xD9");

				if ($mpf !== null) {
					// the position after the end of image, before the bytes read past it
					$end = (int)ftell($handle) - strlen($head) + 2;
					self::append($handle, $out, $start, $end, ...$mpf);
				}

				return;
			}

			if (strlen($head) < 4 || $length < 0) {
				return;
			}

			$data  = Bytes::bytes($handle, $length);
			$scan  = $marker === 0xDA;
			$index = $marker === 0xE2 && $mpf === null ? self::index($handle, $data) : null;
			$color = $own === true && str_starts_with($data, Reader::ICC);

			// drops other application segments and comments
			$keep = match ($marker) {
				0xE0    => str_starts_with($data, "JFIF\0"),
				0xE2    => $color === true || $index !== null || str_starts_with($data, Reader::ISO),
				0xEE    => str_starts_with($data, 'Adobe'),
				0xFE    => false,
				default => $marker < 0xE0 || $marker > 0xEF
			};

			if ($keep === false) {
				continue;
			}

			// JFIF gets a 0 × 0 thumbnail; the meta goes before the next segment
			if ($marker === 0xE0) {
				$data = substr($data, 0, 12) . "\0\0";
			} else {
				fwrite($out, $after);
				$after = '';
			}

			if ($index !== null) {
				[$list, $declaration] = $index;

				// decoders look for Adobe's gain map version in the primary image
				if ($declaration === Reader::ADOBE) {
					$version = self::segment(0xE1, self::VERSION);
					fwrite($out, $version);
				}

				// the index's TIFF header, from which it counts the offsets
				$from = (int)ftell($handle) - strlen($data) + strlen(Mpf::SIGNATURE);
				$to   = (int)ftell($out) + 4 + strlen(Mpf::SIGNATURE);
				$mpf  = [$list, $from, $to];
			}

			$segment = self::segment($marker, $data);
			fwrite($out, $segment);
		}
	}
}
