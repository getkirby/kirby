<?php

namespace Kirby\Data;

use DateTimeInterface;
use Kirby\Cms\App;
use Kirby\Toolkit\A;
use Symfony\Component\Yaml\Yaml as Symfony;

/**
 * Simple Wrapper around the Symfony YAML class
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class YamlSymfony
{
	/**
	 * Turns a date that Symfony parsed from an unquoted
	 * YAML timestamp back into the string it was written as
	 * @since 6.0.1
	 */
	protected static function date(DateTimeInterface $date): string
	{
		// Symfony only uses its UTC zone if no offset was written
		$offset = $date->getTimezone()->getName() !== 'UTC';

		if ($offset === false && $date->format('H:i:s.u') === '00:00:00.000000') {
			return $date->format('Y-m-d');
		}

		$format = 'Y-m-d H:i:s';

		if ($date->format('u') !== '000000') {
			$format .= '.u';
		}

		if ($offset === true) {
			$format .= 'P';
		}

		return $date->format($format);
	}

	/**
	 * Parses an encoded YAML string and returns a multi-dimensional array
	 */
	public static function decode($string): array
	{
		$data = A::wrap(Symfony::parse($string, Symfony::PARSE_DATETIME));

		// dates stay strings, as Kirby reads them as such everywhere
		array_walk_recursive($data, function (mixed &$value): void {
			if ($value instanceof DateTimeInterface) {
				$value = static::date($value);
			}
		});

		return $data;
	}

	/**
	 * Converts an array to an encoded YAML string
	 */
	public static function encode($data): string
	{
		$kirby = App::instance(lazy: true);

		return Symfony::dump(
			$data,
			$kirby?->option('yaml.params.inline') ?? 9999,
			$kirby?->option('yaml.params.indent') ?? 2,
			Symfony::DUMP_MULTI_LINE_LITERAL_BLOCK | Symfony::DUMP_EMPTY_ARRAY_AS_SEQUENCE
		);
	}
}
