<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Jpeg;

use Darkroom\Containers\Bytes;

/**
 * The index of the images in a JPEG file (CIPA DC-007),
 * through which phones store gain maps after the primary image
 *
 * @internal
 */
final readonly class Mpf
{
	/**
	 * The tag of the list of images
	 */
	protected const int ENTRIES = 0xB002;

	/**
	 * The start of the index's APP2 segment
	 */
	public const string SIGNATURE = "MPF\0";

	/**
	 * @param list<array{int, int}> $images Size and offset of each image, the offset from the index's TIFF header
	 * @param $table The list's position from the TIFF header
	 */
	public function __construct(
		public array $images,
		protected int $table,
		protected bool $little
	) {
	}

	/**
	 * An APP2 segment's data, big-endian, that lists the primary image and the
	 * others; their offsets count from the TIFF header, the primary one's is 0
	 *
	 * @param list<array{int, int}> $images Size and offset of each image
	 */
	public static function data(array $images): string
	{
		$list = '';

		// a primary image's attributes: baseline JPEG
		foreach ($images as $number => [$size, $offset]) {
			$list .= pack('NNNnn', $number === 0 ? 0x030000 : 0, $size, $offset, 0, 0);
		}

		// version, number of images and the list, which follows the IFD
		$ifd = pack('n', 3) .
			pack('nnN', 0xB000, 7, 4) . '0100' .
			pack('nnNN', 0xB001, 4, 1, count($images)) .
			pack('nnNN', self::ENTRIES, 7, strlen($list), 50) .
			pack('N', 0);

		return self::SIGNATURE . "MM\0*" . pack('N', 8) . $ifd . $list;
	}

	/**
	 * From an APP2 segment's data; `null` without a list whose
	 * images follow each other without overlapping
	 */
	public static function from(string $data): self|null
	{
		$tiff   = substr($data, strlen(self::SIGNATURE));
		$little = match (substr($tiff, 0, 4)) {
			"II*\0" => true,
			"MM\0*" => false,
			default => null
		};

		if (
			str_starts_with($data, self::SIGNATURE) === false ||
			$little === null
		) {
			return null;
		}

		$ifd   = Bytes::int(substr($tiff, 4, 4), $little);
		$count = Bytes::int(substr($tiff, $ifd, 2), $little);

		for ($index = 0; $index < $count; $index++) {
			$entry = substr($tiff, $ifd + 2 + $index * 12, 12);

			if (strlen($entry) < 12) {
				return null;
			}

			if (Bytes::int(substr($entry, 0, 2), $little) === self::ENTRIES) {
				$length = Bytes::int(substr($entry, 4, 4), $little);
				$table  = Bytes::int(substr($entry, 8, 4), $little);
				$list   = substr($tiff, $table, $length);

				return self::list($list, $table, $little);
			}
		}

		return null;
	}

	/**
	 * @return self|null `null` for images that overlap
	 */
	protected static function list(
		string $list,
		int $table,
		bool $little
	): self|null {
		$images = [];
		$end    = 0;

		// each image: attributes, size, offset and two dependent images
		foreach (str_split($list, 16) as $number => $entry) {
			if (strlen($entry) < 16) {
				break;
			}

			$size   = Bytes::int(substr($entry, 4, 4), $little);
			$offset = Bytes::int(substr($entry, 8, 4), $little);

			if ($offset < $end) {
				return null;
			}

			// the primary image's offset is 0, the others
			// count from the index and follow each other
			$images[] = [$size, $offset];
			$end      = $number === 0 ? 0 : $offset + $size;
		}

		return $images === [] ? null : new self($images, $table, $little);
	}

	/**
	 * Writes the images' sizes and offsets into the index,
	 * whose TIFF header is at `$tiff` in `$out`
	 *
	 * @param resource $out
	 * @param list<array{int, int}> $images
	 */
	public function write(
		$out,
		int $tiff,
		array $images
	): void {
		$format = $this->little === true ? 'VV' : 'NN';

		foreach ($images as $index => [$size, $offset]) {
			fseek($out, $tiff + $this->table + $index * 16 + 4);
			fwrite($out, pack($format, $size, $offset));
		}

		fseek($out, 0, SEEK_END);
	}
}
