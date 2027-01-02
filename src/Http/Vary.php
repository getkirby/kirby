<?php

namespace Kirby\Http;

/**
 * Helpers for the comma-separated list of
 * request header names in the `Vary` header
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     6.1.0
 * @internal
 */
class Vary
{
	/**
	 * Merges multiple (comma-separated) `Vary` values
	 * into a single header value
	 *
	 * @param string|list<string>|null ...$values
	 * @return string|null `null` if there are no values
	 */
	public static function join(string|array|null ...$values): string|null
	{
		$merged = static::merge(...$values);

		if ($merged === []) {
			return null;
		}

		return implode(', ', $merged);
	}

	/**
	 * Merges multiple (comma-separated) `Vary` values
	 * into a single list without duplicates; the comparison
	 * is case-insensitive and the first spelling wins
	 *
	 * @param string|list<string>|null ...$values
	 * @return list<string>
	 */
	public static function merge(string|array|null ...$values): array
	{
		$merged = [];

		foreach ($values as $value) {
			if (is_array($value) === true) {
				$value = implode(',', $value);
			}

			foreach (explode(',', $value ?? '') as $entry) {
				$entry = trim($entry);

				if ($entry === '') {
					continue;
				}

				// a wildcard already varies by everything
				if ($entry === '*') {
					return ['*'];
				}

				$merged[strtolower($entry)] ??= $entry;
			}
		}

		return array_values($merged);
	}

	/**
	 * Removes all `Vary` headers from the headers array,
	 * no matter how their name is cased, and returns
	 * their merged values
	 *
	 * @param array<string, string> $headers (passed by reference)
	 * @return list<string>
	 */
	public static function pull(array &$headers): array
	{
		$values = [];

		foreach ($headers as $name => $value) {
			if (strtolower($name) === 'vary') {
				$values[] = $value;
				unset($headers[$name]);
			}
		}

		return static::merge(...$values);
	}

	/**
	 * Returns the `Vary` values without the provided
	 * entries; the comparison is case-insensitive
	 *
	 * @param list<string> $values
	 * @param list<string> $remove
	 * @return list<string>
	 */
	public static function remove(array $values, array $remove): array
	{
		$remove = array_map(strtolower(...), $remove);

		return array_values(array_filter(
			$values,
			static fn (string $value): bool => in_array(strtolower($value), $remove, true) === false
		));
	}
}
