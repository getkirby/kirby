<?php

namespace Kirby\Cms\Updates;

/**
 * Entry of the `versions` list in the update data
 * that describes a range of releases
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
readonly class Release
{
	public function __construct(
		protected string|null $status = null,
		protected string|null $latest = null,
		protected int|null $initialRelease = null,
		protected string|null $link = null,
		protected string|null $php = null
	) {
	}

	/**
	 * Creates a release from an entry of the update data
	 */
	public static function from(array $entry): static
	{
		$status  = $entry['status'] ?? null;
		$latest  = $entry['latest'] ?? null;
		$initial = $entry['initialRelease'] ?? null;
		$initial = is_string($initial) === true ? strtotime($initial) : false;
		$link    = $entry['status-link'] ?? null;
		$php     = $entry['php'] ?? null;

		return new static(
			status:         is_string($status) === true ? $status : null,
			latest:         is_string($latest) === true ? $latest : null,
			initialRelease: $initial === false ? null : $initial,
			link:           is_string($link) === true ? $link : null,
			php:            is_string($php) === true ? $php : null
		);
	}

	/**
	 * Returns the timestamp of the initial release
	 */
	public function initialRelease(): int|null
	{
		return $this->initialRelease;
	}

	/**
	 * Checks if the releases no longer receive any updates
	 */
	public function isEndOfLife(): bool
	{
		return $this->status === 'end-of-life';
	}

	/**
	 * Checks if this is the latest release
	 */
	public function isLatest(): bool
	{
		return $this->status === 'latest';
	}

	/**
	 * Returns the latest version within the range
	 */
	public function latest(): string|null
	{
		return $this->latest;
	}

	/**
	 * Returns the link with details on the support status
	 */
	public function link(): string|null
	{
		return $this->link;
	}

	/**
	 * Returns the constraint of the supported PHP versions
	 */
	public function php(): string|null
	{
		return $this->php;
	}
}
