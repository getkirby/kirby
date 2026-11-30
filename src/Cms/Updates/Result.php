<?php

namespace Kirby\Cms\Updates;

/**
 * Outcome of the update check: the status and
 * the version that is suggested to install
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
readonly class Result
{
	public function __construct(
		protected Status $status,
		protected string|null $version = null,
		protected string|null $url = null
	) {
	}

	/**
	 * Returns the status of the update check
	 */
	public function status(): Status
	{
		return $this->status;
	}

	/**
	 * Returns the URL with details on the version
	 */
	public function url(): string|null
	{
		return $this->url;
	}

	/**
	 * Returns the version that is suggested to install
	 */
	public function version(): string|null
	{
		return $this->version;
	}
}
