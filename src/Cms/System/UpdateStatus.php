<?php

namespace Kirby\Cms\System;

use Kirby\Cms\App;
use Kirby\Cms\Updates;
use Kirby\Cms\Updates\Compatibility;
use Kirby\Exception\Exception;
use Kirby\Plugin\Plugin;

/**
 * Checks for updates and affected vulnerabilities
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     3.8.0
 * @deprecated 6.1.0 Use `Kirby\Cms\Updates` instead
 */
class UpdateStatus
{
	/**
	 * Host to request the update data from
	 * @deprecated 6.1.0 Use `Kirby\Cms\Updates\Feed::$host` instead
	 */
	public static string $host = 'https://getkirby.com';

	protected Updates $updates;

	/**
	 * @param $data Custom override for the getkirby.com update data
	 */
	public function __construct(
		App|Plugin|Updates $package,
		bool $securityOnly = false,
		array|null $data = null
	) {
		$this->updates = match (true) {
			$package instanceof Updates => $package,
			default                     => new Updates($package, $securityOnly, $data)
		};
	}

	/**
	 * Checks whether the installed or a newer version supports the given Kirby
	 * version: 'compatible', 'update' (to `version`), 'incompatible' or 'unknown'
	 * @since 5.7.0
	 *
	 * @return array{status: string, version: string|null}
	 */
	public function compatibility(string $kirbyVersion): array
	{
		$status = $this->updates->compatibility($kirbyVersion);

		return [
			'status'  => $status->value,
			'version' => match ($status) {
				Compatibility::Update => $this->updates->compatibleVersion($kirbyVersion),
				default               => null
			}
		];
	}

	/**
	 * Returns the currently installed version
	 */
	public function currentVersion(): string|null
	{
		return $this->updates->currentVersion();
	}

	/**
	 * Returns the list of exception message strings that
	 * were collected during data fetching and processing
	 *
	 * @return list<string>
	 */
	public function exceptionMessages(): array
	{
		return array_map(fn ($e) => $e->getMessage(), $this->exceptions());
	}

	/**
	 * Returns the list of exception objects that were
	 * collected during data fetching and processing
	 *
	 * @return list<Exception>
	 */
	public function exceptions(): array
	{
		return $this->updates->exceptions();
	}

	/**
	 * Returns the Panel icon for the status value
	 *
	 * @return 'check'|'alert'|'info'|'question'
	 */
	public function icon(): string
	{
		return $this->updates->status()->icon();
	}

	/**
	 * Checks if the update check is limited to security updates
	 * @since 5.7.0
	 */
	public function isSecurityOnly(): bool
	{
		return $this->updates->isSecurityOnly();
	}

	/**
	 * Returns the human-readable and translated label
	 * for the update status
	 */
	public function label(): string
	{
		return $this->updates->label();
	}

	/**
	 * Returns the latest available version
	 */
	public function latestVersion(): string|null
	{
		return $this->updates->latestVersion();
	}

	/**
	 * Returns all security messages unless no data
	 * is available
	 */
	public function messages(): array|null
	{
		return $this->updates->messages();
	}

	/**
	 * Returns the raw status value
	 *
	 * @return 'up-to-date'|'not-vulnerable'|'security-update'|'security-upgrade'|'update'|'upgrade'|'unreleased'|'error'
	 */
	public function status(): string
	{
		return $this->updates->status()->value;
	}

	/**
	 * Returns whether the given version of the package
	 * supports the given PHP version; `null` if unknown
	 * @since 5.7.0
	 */
	public function supportsPhp(string $version, string $phpVersion): bool|null
	{
		return $this->updates->supportsPhp($version, $phpVersion);
	}

	/**
	 * Version that is suggested for the update/upgrade
	 */
	public function targetVersion(): string|null
	{
		return $this->updates->targetVersion();
	}

	/**
	 * Returns the Panel theme for the status value
	 *
	 * @return 'positive'|'negative'|'info'|'passive'
	 */
	public function theme(): string
	{
		return $this->updates->status()->theme();
	}

	/**
	 * Returns the most important human-readable
	 * status information as array
	 *
	 * @return array{currentVersion: string, icon: string, label: string, latestVersion: string, pluginName: string|null, theme: string, url: string|null}
	 */
	public function toArray(): array
	{
		return $this->updates->toArray();
	}

	/**
	 * URL of the target version with fallback
	 * to the URL of the current version;
	 * `null` is returned if no URL is known
	 */
	public function url(): string|null
	{
		return $this->updates->url();
	}

	/**
	 * Returns all vulnerabilities the current version
	 * is affected by unless no data is available
	 */
	public function vulnerabilities(): array|null
	{
		return $this->updates->vulnerabilities();
	}
}
