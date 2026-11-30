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
		protected Phase|null $phase = null,
		protected string|null $latest = null,
		protected int|null $initialRelease = null,
		protected string|null $link = null
	) {
	}

	/**
	 * Creates a release from an entry of the update data
	 */
	public static function from(array $entry): static
	{
		$phase   = $entry['status'] ?? null;
		$latest  = $entry['latest'] ?? null;
		$initial = $entry['initialRelease'] ?? null;
		$initial = is_string($initial) === true ? strtotime($initial) : false;
		$link    = $entry['status-link'] ?? null;

		return new static(
			phase:          is_string($phase) === true ? Phase::tryFrom($phase) : null,
			latest:         is_string($latest) === true ? $latest : null,
			initialRelease: $initial === false ? null : $initial,
			link:           is_string($link) === true ? $link : null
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
		return $this->phase === Phase::EndOfLife;
	}

	/**
	 * Checks if this is the latest release
	 */
	public function isLatest(): bool
	{
		return $this->phase === Phase::Latest;
	}

	/**
	 * Checks if the releases are newer than the latest release
	 */
	public function isUnreleased(): bool
	{
		return $this->phase === Phase::Unreleased;
	}

	/**
	 * Returns the latest version within the range
	 */
	public function latest(): string|null
	{
		return $this->latest;
	}

	/**
	 * Returns the link with details on the phase
	 */
	public function link(): string|null
	{
		return $this->link;
	}

	/**
	 * Returns the lifecycle phase of the releases
	 */
	public function phase(): Phase|null
	{
		return $this->phase;
	}
}
