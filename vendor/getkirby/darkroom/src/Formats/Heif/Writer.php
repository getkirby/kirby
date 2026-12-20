<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Heif;

use Darkroom\Containers\Bytes;
use Darkroom\Containers\FullBox;
use Darkroom\Containers\Layout;
use Darkroom\Formats\Writer as Base;

/**
 * @internal
 */
final class Writer extends Base
{
	/**
	 * Data and padding that overwrite each type of meta item
	 */
	protected const array BLANKS = [
		'Exif' => ["\0\0\0\0MM\0*\0\0\0\x08\0\0\0\0\0\0", "\0"],
		'mime' => ['<x:xmpmeta xmlns:x="adobe:ns:meta/"/>', ' '],
		'uri ' => ['', "\0"],
	];
	public const bool HDR = true;

	/**
	 * The top-level boxes of the image
	 */
	protected const array KEEP = ['ftyp', 'mdat', 'meta', 'moov'];

	/**
	 * Properties that transform the image, which
	 * come after those that describe it
	 */
	protected const array TRANSFORMS = ['clap', 'imir', 'irot'];

	/**
	 * Overwrites `$length` bytes at `$offset`
	 * with `$data`, then `$pad`
	 *
	 * @param resource $out
	 */
	protected static function blank(
		$out,
		int $offset,
		int $length,
		string $data,
		string $pad
	): void {
		if ($length < 1) {
			return;
		}

		if (strlen($data) > $length) {
			$data = '';
		}

		fseek($out, $offset);
		fwrite($out, $data);

		for (
			$left = $length - strlen($data);
			$left > 0;
			$left -= 8192
		) {
			fwrite($out, str_repeat($pad, min($left, 8192)));
		}
	}

	/**
	 * Type and bytes of each box in the data, `null` unless they fill it
	 *
	 * @return list<array{string, string}>|null
	 */
	protected static function boxes(string $data): array|null
	{
		$boxes = [];

		for ($at = 0; $at < strlen($data); $at += $size) {
			$head = substr($data, $at, 8);
			$size = strlen($head) < 8 ? 0 : Bytes::int(substr($head, 0, 4));

			if ($size < 8 || $size > strlen($data) - $at) {
				return null;
			}

			$boxes[] = [substr($head, 4), substr($data, $at, $size)];
		}

		return $boxes;
	}

	/**
	 * Copies the image and overwrites its meta in place, as removing it
	 * would break the offsets that point past it; `false` if `$exif` doesn't fit
	 *
	 * @param resource $out
	 */
	protected static function clean(
		Meta $meta,
		$out,
		string $exif = ''
	): bool {
		$handle  = $meta->handle;
		$types   = Items::types($meta);
		$items   = array_intersect($types, array_keys(self::BLANKS));
		$kept    = Items::auxiliary($meta, $items);
		$items   = array_diff_key($items, array_flip($kept));
		$iloc    = Iloc::from($meta);
		$extents = $iloc->extents($items);
		$own     = $exif === '' ? null : Items::describing($meta, 'Exif');
		$blanks  = [];
		$last    = 0;

		// the new EXIF data must fit the single extent of the image's `Exif` item
		if ($exif !== '') {
			$room = $own === null ? [] : $extents[$own] ?? [];

			if (count($room) !== 1 || strlen($exif) > $room[0][1]) {
				return false;
			}
		}

		// the blank data goes into the first extent, padding fills the rest
		foreach ($extents as $item => $list) {
			[$data, $pad] = self::BLANKS[$items[$item]];
			$data         = $item === $own ? $exif : $data;

			foreach ($list as [$offset, $length]) {
				$blanks[] = [$offset, $length, $data, $pad];
				$data     = '';
			}
		}

		rewind($handle);

		foreach (Layout::Box->spans($handle) as $type => [$start, $end]) {
			if (in_array($type, self::KEEP, true) === true) {
				$last = $end;
				continue;
			}

			// other top-level boxes become `free` boxes of zeros
			$from     = (int)ftell($handle);
			$blanks[] = [$start + 4, 4, 'free', ''];
			$blanks[] = [$from, $end - $from, '', "\0"];
		}

		rewind($handle);

		$copied = (int)stream_copy_to_stream($handle, $out, $last);

		foreach ($blanks as [$offset, $length, $data, $pad]) {
			self::blank($out, $offset, min($length, $copied - $offset), $data, $pad);
		}

		return true;
	}

	/**
	 * Copies the image and swaps the primary item's profile, which reserves
	 * the room, for the code points, with the peak as a `clli` property after
	 * the others; a `free` box fills the rest, so that no offset moves
	 *
	 * @param resource $handle
	 * @param resource $out
	 * @param array{int, int, int, int} $cicp
	 */
	protected static function label(
		$handle,
		$out,
		array $cicp,
		float|null $peak
	): void {
		rewind($handle);
		stream_copy_to_stream($handle, $out);

		$meta    = Meta::index($handle);
		$primary = $meta->box('pitm')->id();

		[$start, $length] = $meta->boxes['iprp'] ?? [0, 0];

		Bytes::seek($handle, $start);

		$data  = Bytes::bytes($handle, $length);
		$boxes = static::boxes($data) ?? [];
		$types = array_column($boxes, 0);
		$ipco  = array_search('ipco', $types, true);
		$ipma  = array_search('ipma', $types, true);

		if ($ipco === false || $ipma === false) {
			return;
		}

		$properties   = static::boxes(substr($boxes[$ipco][1], 8));
		$associations = Ipma::from(substr($boxes[$ipma][1], 8));

		if ($properties === null || $associations === null) {
			return;
		}

		$indexes = $associations->indexes($primary);
		$colr    = null;

		foreach ($indexes as $index) {
			if (($properties[$index - 1][0] ?? null) === 'colr') {
				$colr = $index - 1;
				break;
			}
		}

		if ($colr === null) {
			return;
		}

		// libheif encodes with BT.601's matrix in full range unless told otherwise
		$nclx = 'nclx' . pack('nnnC', $cicp[0], $cicp[1], 6, 0x80);

		$properties[$colr] = ['colr', Layout::Box->chunk('colr', $nclx)];

		// the content's most light in cd/m², 0 for its unknown average
		if ($peak !== null && count($properties) < $associations->most()) {
			$clli         = pack('nn', min((int)round($peak), 0xFFFF), 0);
			$properties[] = ['clli', Layout::Box->chunk('clli', $clli)];
			$associations = $associations->with($primary, count($properties));
		}

		$boxes[$ipma][1] = $associations->box();
		$boxes[$ipco][1] = '';

		$content = implode('', array_column($properties, 1));
		$room    = $length - strlen(implode('', array_column($boxes, 1))) - 8 - strlen($content);

		// a `free` box needs its header
		if ($room !== 0 && $room < 8) {
			return;
		}

		$fill            = $room === 0 ? '' : Layout::Box->chunk('free', str_repeat("\0", $room - 8));
		$boxes[$ipco][1] = Layout::Box->chunk('ipco', $content . $fill);

		fseek($out, $start);
		fwrite($out, implode('', array_column($boxes, 1)));
	}

	/**
	 * Copies the image with the profile as the primary item's `colr`
	 * property, moving what follows the `meta` box and the offsets that
	 * point there; copies it as it is if they can't take that
	 *
	 * @param resource $handle
	 * @param resource $out
	 */
	protected static function profile(
		$handle,
		$out,
		string $icc
	): void {
		$span = null;
		$moov = false;

		rewind($handle);

		// a sequence's sample offsets would point past the moved data
		foreach (Layout::Box->spans($handle) as $type => $range) {
			match ($type) {
				'meta'  => $span ??= $range,
				'moov'  => $moov = true,
				default => null
			};
		}

		[$start, $end] = $span ?? [0, 0];

		$meta = null;

		if ($moov === false && $span !== null) {
			Bytes::seek($handle, $start);

			$box  = Bytes::bytes($handle, $end - $start);
			$meta = static::profiled($box, $end, $icc);
		}

		rewind($handle);

		if ($meta === null) {
			stream_copy_to_stream($handle, $out);
			return;
		}

		stream_copy_to_stream($handle, $out, $start);
		fwrite($out, $meta);
		Bytes::seek($handle, $end);
		stream_copy_to_stream($handle, $out);
	}

	/**
	 * The `meta` box with the profile in place of the primary item's
	 * own or before its transforms, and the offsets past `$end` moved
	 * by as much as the box grows; `null` if it can't take the profile
	 */
	protected static function profiled(
		string $meta,
		int $end,
		string $icc
	): string|null {
		// a 32-bit size, read in full
		if (Bytes::int(substr($meta, 0, 4)) !== strlen($meta)) {
			return null;
		}

		$boxes = static::boxes(substr($meta, 12)) ?? [];
		$types = array_column($boxes, 0);
		$iloc  = array_search('iloc', $types, true);
		$iprp  = array_search('iprp', $types, true);
		$pitm  = array_search('pitm', $types, true);

		if ($iloc === false || $iprp === false || $pitm === false) {
			return null;
		}

		$parts = static::boxes(substr($boxes[$iprp][1], 8)) ?? [];
		$names = array_column($parts, 0);
		$ipco  = array_search('ipco', $names, true);
		$ipma  = array_search('ipma', $names, true);

		if ($ipco === false || $ipma === false) {
			return null;
		}

		$item         = new FullBox(substr($boxes[$pitm][1], 8));
		$primary      = $item->id();
		$properties   = static::boxes(substr($parts[$ipco][1], 8));
		$associations = Ipma::from(substr($parts[$ipma][1], 8));

		// the primary item's indexes in the first `ipma` box, as readers take them
		if (
			$properties === null ||
			$associations === null ||
			isset($associations->items[$primary]) === false
		) {
			return null;
		}

		$colr     = Layout::Box->chunk('colr', 'prof' . $icc);
		$indexes  = $associations->indexes($primary);
		$own      = null;
		$position = null;

		foreach ($indexes as $at => $index) {
			[$type, $data] = $properties[$index - 1] ?? [null, ''];

			if (in_array(substr($data, 4, 8), ['colrprof', 'colrrICC'], true) === true) {
				$own = $index;
				break;
			}

			if ($position === null && in_array($type, self::TRANSFORMS, true) === true) {
				$position = $at;
			}
		}

		if ($own !== null) {
			$properties[$own - 1][1] = $colr;
		} elseif (count($properties) < $associations->most()) {
			$properties[] = ['colr', $colr];
			$associations = $associations->with($primary, count($properties), $position);
		} else {
			return null;
		}

		$parts[$ipco][1] = Layout::Box->chunk('ipco', implode('', array_column($properties, 1)));
		$parts[$ipma][1] = $associations->box();
		$boxes[$iprp][1] = Layout::Box->chunk('iprp', implode('', array_column($parts, 1)));

		// `iloc` keeps its length, so the box grows by the rest
		$delta     = 12 + strlen(implode('', array_column($boxes, 1))) - strlen($meta);
		$locations = new Iloc(substr($boxes[$iloc][1], 8));
		$offsets   = $locations->shift($end, $delta);

		if ($offsets === null) {
			return null;
		}

		$boxes[$iloc][1] = substr($boxes[$iloc][1], 0, 8) . $offsets;

		return Layout::Box->chunk('meta', substr($meta, 8, 4) . implode('', array_column($boxes, 1)));
	}

	/**
	 * Copies the image without meta, with the
	 * EXIF data where it fits and the profile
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
		$data = $exif === '' ? '' : pack('N', 0) . $exif;

		// the profile moves data, so it goes into a copy without meta
		$copy   = $icc === null || $icc === '' ? false : fopen('php://temp', 'w+b');
		$target = $copy === false ? $out : $copy;

		rewind($handle);

		$meta = Meta::index($handle);

		if (self::clean($meta, $target, $data) === false) {
			self::clean($meta, $target);
		}

		if ($copy !== false) {
			self::profile($copy, $out, (string)$icc);
		}
	}
}
