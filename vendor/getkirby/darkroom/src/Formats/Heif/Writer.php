<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Heif;

use Darkroom\Containers\Bytes;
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
	 * Copies the image without meta,
	 * with the EXIF data where it fits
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

		rewind($handle);

		$meta = Meta::index($handle);

		if (self::clean($meta, $out, $data) === false) {
			self::clean($meta, $out);
		}
	}
}
