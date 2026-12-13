<?php

declare(strict_types = 1);

namespace Darkroom\Tools;

use Darkroom\Plan;

/**
 * PQ and HLG light for SDR by the reference white tone mapping of
 * SMPTE ST 2094-50 (Annex C), as browsers show HDR on SDR screens:
 * each pixel scaled by a gain from its brightest channel
 *
 * @internal
 * @psalm-type Row = array{float, float, float}
 * @psalm-type Matrix = array{Row, Row, Row}
 * @psalm-type Chromaticity = array{float, float}
 */
final readonly class Hdr
{
	/**
	 * PQ's constants (SMPTE ST 2084)
	 */
	protected const float C1 = 0.8359375;
	protected const float C2 = 18.8515625;
	protected const float C3 = 18.6875;

	/**
	 * CIE xy of the white of all primaries
	 */
	protected const array D65 = [0.3127, 0.329];

	/**
	 * HLG's transfer characteristics (H.273)
	 */
	public const int HLG = 18;

	/**
	 * How far the curve bends toward its corner (C.3)
	 */
	protected const float KAPPA = 0.65;

	/**
	 * PQ's exponents (SMPTE ST 2084)
	 */
	protected const float M1 = 0.1593017578125;
	protected const float M2 = 78.84375;

	/**
	 * The power of luminance that multiplies HLG's light
	 * on a display of PEAK: its system gamma of 1.2, less 1
	 */
	public const float OOTF = 0.2;

	/**
	 * In cd/m²: HLG's nominal peak, PQ's without metadata,
	 * and the peak from which reference white keeps half
	 */
	protected const float PEAK = 1000.0;

	/**
	 * PQ's transfer characteristics (H.273)
	 */
	public const int PQ = 16;

	/**
	 * CIE xy of red, green and blue per color primaries (H.273):
	 * BT.709, BT.2020 and Display P3
	 */
	protected const array PRIMARIES = [
		1  => [[0.64, 0.33], [0.3, 0.6], [0.15, 0.06]],
		9  => [[0.708, 0.292], [0.17, 0.797], [0.131, 0.046]],
		12 => [[0.68, 0.32], [0.265, 0.69], [0.15, 0.06]],
	];

	/**
	 * The steps of the lookup tables, enough for 12-bit signals
	 */
	public const int STEPS = 4096;

	/**
	 * Reference white, in cd/m² (BT.2408)
	 */
	protected const float WHITE = 203.0;

	/**
	 * The light of the full signal, in cd/m²: PQ's
	 * most, HLG's on its nominal display
	 */
	public float $full;

	/**
	 * The share of SDR white's light that reference white keeps (C.2)
	 */
	public float $knee;

	/**
	 * The light that ends at SDR white, in cd/m²
	 */
	public float $peak;

	public function __construct(
		public int $transfer,
		public int $primaries,
		float|null $peak = null
	) {
		$this->full = $transfer === self::HLG ? self::PEAK : 10000.0;

		$peak = $transfer === self::HLG ? self::PEAK : $peak ?? self::PEAK;

		$this->peak = min(max($peak, self::WHITE), $this->full);
		$this->knee = 1.0 - 0.5 * min(log($this->peak / self::WHITE) / log(self::PEAK / self::WHITE), 1.0);
	}

	/**
	 * The light above reference white, as a multiple of it, tone-mapped
	 * along a quadratic Bézier curve from the knee to SDR white at the peak (C.4)
	 */
	protected function curve(float $light): float
	{
		$max = $this->peak / self::WHITE;
		$x   = (1.0 - self::KAPPA) + self::KAPPA / $this->knee;
		$y   = (1.0 - self::KAPPA) * $this->knee + self::KAPPA;

		if ($light >= $max) {
			return 1.0;
		}

		// the curve's parameter for the light, from x(t) = light,
		// in the form that doesn't divide by the square's factor
		$a = 1.0 - 2.0 * $x + $max;
		$b = 2.0 * $x - 2.0;
		$c = 1.0 - $light;
		$t = -2.0 * $c / ($b + sqrt($b * $b - 4.0 * $a * $c));

		return $this->knee + $t * (2.0 * $y - 2.0 * $this->knee + $t * ($this->knee - 2.0 * $y + 1.0));
	}

	/**
	 * PQ's EOTF: a signal from 0 to 1 in cd/m²
	 */
	protected static function decode(float $signal): float
	{
		$signal = min(max($signal, 0.0), 1.0);
		$power  = $signal ** (1.0 / self::M2);
		$ratio  = max($power - self::C1, 0.0) / (self::C2 - self::C3 * $power);

		return 10000.0 * $ratio ** (1.0 / self::M1);
	}

	/**
	 * From the code points and peak of the plan's source;
	 * `null` for SDR or a thumb that keeps the HDR signal
	 */
	public static function from(Plan $plan): self|null
	{
		$source = $plan->source;

		if ($source->isHdr() === false || $plan->isHdr() === true) {
			return null;
		}

		[$primaries, $transfer] = $source->cicp();

		$peak = $source->peak();

		return new self($transfer, $primaries, $peak);
	}

	/**
	 * The factor for the light of each channel of a pixel whose
	 * brightest channel has the light, as a share of the factor up
	 * to reference white, which `matrix()` applies; from the peak on,
	 * it ends the brightest channel at SDR white and keeps the ratios
	 */
	public function gain(float $light): float
	{
		$light *= $this->full / self::WHITE;

		if ($light <= 1.0) {
			return 1.0;
		}

		$mapped = $this->curve($light);

		return $mapped / ($light * $this->knee);
	}

	/**
	 * @param Matrix $matrix
	 * @return Matrix
	 */
	protected static function invert(array $matrix): array
	{
		[[$a, $b, $c], [$d, $e, $f], [$g, $h, $i]] = $matrix;

		$determinant = $a * ($e * $i - $f * $h) - $b * ($d * $i - $f * $g) + $c * ($d * $h - $e * $g);
		$factor      = 1.0 / $determinant;

		$adjugate = [
			[$e * $i - $f * $h, $c * $h - $b * $i, $b * $f - $c * $e],
			[$f * $g - $d * $i, $a * $i - $c * $g, $c * $d - $a * $f],
			[$d * $h - $e * $g, $b * $g - $a * $h, $a * $e - $b * $d],
		];

		return static::scale($adjugate, [$factor, $factor, $factor]);
	}

	/**
	 * A channel's signal as light, a share of the full signal's;
	 * for HLG scene light, which `luma()` turns into the display's
	 */
	public function light(float $signal): float
	{
		if ($this->transfer === self::HLG) {
			return static::scene($signal);
		}

		$light = static::decode($signal);

		return $light / $this->full;
	}

	/**
	 * For HLG, the luminance of each channel's light, whose power of `OOTF`
	 * multiplies the light (BT.2100); `null` for PQ, whose light is the display's
	 *
	 * @return Row|null
	 */
	public function luma(): array|null
	{
		if ($this->transfer !== self::HLG) {
			return null;
		}

		$xyz = static::xyz($this->primaries());

		return $xyz[1];
	}

	/**
	 * From light times gain to linear BT.709, with SDR white as 1
	 *
	 * @return Matrix
	 */
	public function matrix(): array
	{
		$from    = static::xyz($this->primaries());
		$to      = static::xyz(self::PRIMARIES[1]);
		$inverse = static::invert($to);
		$matrix  = static::multiply($inverse, $from);
		$factor  = $this->knee * $this->full / self::WHITE;

		return static::scale($matrix, [$factor, $factor, $factor]);
	}

	/**
	 * @param Matrix $a
	 * @param Matrix $b
	 * @return Matrix
	 */
	protected static function multiply(array $a, array $b): array
	{
		$product = [];

		foreach ($a as $row) {
			$product[] = [
				$row[0] * $b[0][0] + $row[1] * $b[1][0] + $row[2] * $b[2][0],
				$row[0] * $b[0][1] + $row[1] * $b[1][1] + $row[2] * $b[2][1],
				$row[0] * $b[0][2] + $row[1] * $b[1][2] + $row[2] * $b[2][2],
			];
		}

		/** @var Matrix */
		return $product;
	}

	/**
	 * CIE XYZ of a chromaticity, with a luminance of 1
	 *
	 * @param Chromaticity $xy
	 * @return Row
	 */
	protected static function point(array $xy): array
	{
		[$x, $y] = $xy;

		return [$x / $y, 1.0, (1.0 - $x - $y) / $y];
	}

	/**
	 * The chromaticities of the primaries; unknown ones count as BT.2020's
	 *
	 * @return array{Chromaticity, Chromaticity, Chromaticity}
	 */
	protected function primaries(): array
	{
		return self::PRIMARIES[$this->primaries] ?? self::PRIMARIES[9];
	}

	/**
	 * The matrix with each column multiplied by its factor
	 *
	 * @param Matrix $matrix
	 * @param Row $factors
	 * @return Matrix
	 */
	protected static function scale(array $matrix, array $factors): array
	{
		[$x, $y, $z] = $factors;

		return [
			[$matrix[0][0] * $x, $matrix[0][1] * $y, $matrix[0][2] * $z],
			[$matrix[1][0] * $x, $matrix[1][1] * $y, $matrix[1][2] * $z],
			[$matrix[2][0] * $x, $matrix[2][1] * $y, $matrix[2][2] * $z],
		];
	}

	/**
	 * HLG's inverse OETF: a signal as scene light from 0 to 1
	 */
	protected static function scene(float $signal): float
	{
		$a = 0.17883277;
		$b = 1.0 - 4.0 * $a;
		$c = 0.5 - $a * log(4.0 * $a);

		if ($signal <= 0.5) {
			return max($signal, 0.0) ** 2.0 / 3.0;
		}

		return (exp((min($signal, 1.0) - $c) / $a) + $b) / 12.0;
	}

	/**
	 * `light()` of signals and `gain()` of light,
	 * each for STEPS values from 0 to 1
	 *
	 * @return array{light: list<float>, gain: list<float>}
	 */
	public function tables(): array
	{
		$tables = ['light' => [], 'gain' => []];

		for ($step = 0; $step < self::STEPS; $step++) {
			$value = $step / (self::STEPS - 1);

			$tables['light'][] = $this->light($value);
			$tables['gain'][]  = $this->gain($value);
		}

		return $tables;
	}

	/**
	 * From linear light in the primaries to CIE XYZ, with D65 as white
	 *
	 * @param array{Chromaticity, Chromaticity, Chromaticity} $primaries
	 * @return Matrix
	 */
	protected static function xyz(array $primaries): array
	{
		$red     = static::point($primaries[0]);
		$green   = static::point($primaries[1]);
		$blue    = static::point($primaries[2]);
		$white   = static::point(self::D65);
		$columns = [
			[$red[0], $green[0], $blue[0]],
			[$red[1], $green[1], $blue[1]],
			[$red[2], $green[2], $blue[2]],
		];

		// the primaries' luminances that add up to white
		$inverse = static::invert($columns);
		$weights = array_map(
			fn (array $row): float => $row[0] * $white[0] + $row[1] * $white[1] + $row[2] * $white[2],
			$inverse
		);

		return static::scale($columns, $weights);
	}
}
