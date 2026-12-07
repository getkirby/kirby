<?php

namespace Kirby\Http;

use Kirby\Cms\Cors;
use Kirby\Toolkit\A;

/**
 * Manages request-dependent headers that must not be
 * persisted in cached responses
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.3.0
 */
class VolatileHeaders
{
	/**
	 * Stored volatile header configurations
	 *
	 * @var array<string, list<string>|null>
	 */
	protected array $headers = [];

	/**
	 * Adds (parts of) a header to the volatile list
	 *
	 * @param array<string, list<string>|null> $target
	 */
	protected function append(
		string $name,
		array|null $values = null,
		array &$target = []
	): void {
		if ($values === null) {
			$target[$name] = null;
			return;
		}

		if (
			array_key_exists($name, $target) === true &&
			$target[$name] === null
		) {
			return;
		}

		$values = A::map($values, static fn ($value) => strtolower(trim($value)));
		$values = A::filter($values, static fn (string $value) => $value !== '');

		if ($values === []) {
			return;
		}

		$existing      = $target[$name] ?? [];
		$target[$name] = array_values(array_unique([...$existing, ...$values]));
	}

	/**
	 * Collects all volatile headers including CORS headers
	 *
	 * @return array<string, list<string>|null>
	 */
	public function collect(): array
	{
		$volatile = $this->headers;
		$cors     = Cors::headers();

		if ($cors === []) {
			return $volatile;
		}

		foreach ($cors as $name => $value) {
			if ($name === 'Vary') {
				$this->append($name, Vary::merge($value), $volatile);
				continue;
			}

			$this->append($name, null, $volatile);
		}

		return $volatile;
	}

	/**
	 * Marks headers (or header parts) as request-dependent
	 */
	public function mark(string $name, array|null $values = null): void
	{
		$this->append($name, $values, $this->headers);
	}

	/**
	 * Strips volatile headers from the provided header array
	 */
	public function strip(array $headers, array|null $volatile = null): array
	{
		$volatile ??= $this->collect();

		foreach ($volatile as $name => $values) {
			if ($name === 'Vary' && is_array($values) === true) {
				$headers = $this->stripVaryHeader($headers, $values);
				continue;
			}

			unset($headers[$name]);
		}

		return $headers;
	}

	/**
	 * Strips Vary header values from the headers array
	 */
	protected function stripVaryHeader(array $headers, array $values): array
	{
		$remaining = Vary::remove(Vary::pull($headers), $values);

		if ($remaining !== []) {
			$headers['Vary'] = implode(', ', $remaining);
		}

		return $headers;
	}
}
