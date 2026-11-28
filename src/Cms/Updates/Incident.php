<?php

namespace Kirby\Cms\Updates;

use Kirby\Toolkit\Str;

/**
 * Security incident from the update data
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
readonly class Incident
{
	public function __construct(
		protected array $data
	) {
	}

	/**
	 * Finds the lowest version between `$min` and `$max`
	 * that fixes the incident
	 */
	public function fixedVersion(string $min, string $max): string|null
	{
		$fix = null;

		foreach (Str::split($this->data['fixed'] ?? '', ',') as $version) {
			// skip versions of other major releases
			if (
				version_compare($version, $min, '<') === true ||
				version_compare($version, $max, '>') === true
			) {
				continue;
			}

			if ($fix === null || version_compare($version, $fix, '<') === true) {
				$fix = $version;
			}
		}

		return $fix;
	}

	/**
	 * Returns the severity as number
	 * (with critical as highest)
	 */
	public function severity(): int
	{
		return match ($this->data['severity'] ?? null) {
			'critical' => 4,
			'high'     => 3,
			'medium'   => 2,
			'low'      => 1,
			default    => 0
		};
	}

	/**
	 * Returns the incident data
	 */
	public function toArray(): array
	{
		return $this->data;
	}
}
