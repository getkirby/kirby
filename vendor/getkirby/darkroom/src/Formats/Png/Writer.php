<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Png;

use Darkroom\Containers\Bytes;
use Darkroom\Containers\Layout;
use Darkroom\Containers\Splice;
use Darkroom\Formats\Writer as Base;

/**
 * @internal
 */
final class Writer extends Base
{
	/**
	 * The ancillary chunks that describe the colors and light
	 */
	protected const array COLOR = ['cHRM', 'cICP', 'cLLI', 'gAMA', 'iCCP', 'mDCV', 'sRGB'];
	public const bool HDR = true;

	/**
	 * The ancillary chunks that change how the image looks or prints
	 */
	protected const array KEEP = [
		'acTL', 'cHRM', 'cICP', 'cLLI', 'fcTL', 'fdAT',
		'gAMA', 'iCCP', 'mDCV', 'pHYs', 'sRGB', 'tRNS'
	];
	public const bool ORIENTS = true;

	/**
	 * Replaces the chunks that describe the colors and
	 * light with `cICP`, and with `cLLI` for a peak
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
		// RGB, which takes no matrix, in full range
		$chunks = Layout::Png->chunk('cICP', pack('C4', $cicp[0], $cicp[1], 0, 1));
		$splice = new Splice($handle, $out);

		// the content's most light in 1/10000 cd/m², 0 for its unknown average
		if ($peak !== null) {
			$chunks .= Layout::Png->chunk('cLLI', pack('NN', (int)round($peak * 10000.0), 0));
		}

		$splice->copy(0, 8);
		Bytes::seek($handle, 8);

		foreach (Layout::Png->spans($handle) as $type => [$start, $end]) {
			if (in_array($type, self::COLOR, true) === false) {
				$splice->copy($start, $end);
			}

			if ($type === 'IHDR') {
				$splice->write($chunks);
			}

			if ($type === 'IEND') {
				break;
			}
		}

		$splice->flush();
	}

	/**
	 * The profile as an `iCCP` chunk
	 */
	protected static function profile(string $profile): string
	{
		if (
			$profile === '' ||
			function_exists('gzcompress') === false
		) {
			return '';
		}

		$data = "icc\0\0" . (string)gzcompress($profile);
		return Layout::Png->chunk('iCCP', $data);
	}

	/**
	 * Keeps the critical chunks and those in
	 * `KEEP`, and writes the meta after `IHDR`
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
		$own    = $icc === null;
		$chunk  = $exif === '' ? '' : Layout::Png->chunk('eXIf', $exif);
		$after  = $chunk . self::profile($icc ?? '');
		$splice = new Splice($handle, $out);

		$splice->copy(0, 8);
		Bytes::seek($handle, 8);

		foreach (Layout::Png->spans($handle) as $type => [$start, $end]) {
			// critical chunks start with an uppercase letter
			$keep = match (true) {
				(ord($type[0]) & 0x20) === 0 => true,
				$type === 'iCCP'             => $own,
				default                      => in_array($type, self::KEEP, true)
			};

			if ($keep === true) {
				$splice->copy($start, $end);
			}

			if ($type === 'IHDR') {
				$splice->write($after);
			}

			if ($type === 'IEND') {
				break;
			}
		}

		$splice->flush();
	}
}
