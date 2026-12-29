<?php

namespace Kirby\Cms;

use Kirby\Cms\Updates\Compatibility;
use Kirby\Cms\Updates\Feed;
use Kirby\Cms\Updates\Release;
use Kirby\Cms\Updates\Status;
use Kirby\Cms\Updates\Vulnerability;
use Kirby\Exception\Exception;
use Kirby\Plugin\Plugin;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Str;

/**
 * Checks Kirby or a plugin for updates
 * and affected vulnerabilities
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
readonly class Updates
{
	protected App $app;
	protected array $exceptions;
	protected Feed|null $feed;
	protected array|null $messages;
	protected string|null $plugin;
	protected Release|null $release;
	protected Status $status;
	protected string|null $target;
	protected string|null $url;
	protected string|null $version;

	/** @var array<Vulnerability>|null */
	protected array|null $vulnerabilities;

	/**
	 * @param $securityOnly Whether to only check for security updates
	 * @param $data Custom override for the getkirby.com update data
	 */
	public function __construct(
		App|Plugin $package,
		protected bool $securityOnly = false,
		array|null $data = null
	) {
		$this->app     = $package instanceof Plugin ? $package->kirby() : $package;
		$this->plugin  = $package instanceof Plugin ? $package->name() : null;
		$this->version = $package->version();

		try {
			$this->feed = match ($data) {
				null    => Feed::load($this->app, $this->plugin, $this->version),
				default => new Feed($data, $this->plugin)
			};
			$this->exceptions = [];
		} catch (Exception $e) {
			$this->feed       = null;
			$this->exceptions = [$e];
		}

		$feed    = $this->feed;
		$version = $this->version;

		if ($feed === null || $version === null || $version === '') {
			$this->release         = null;
			$this->vulnerabilities = null;
		} else {
			// unreleased versions don't have an entry yet
			$this->release         = $this->isUnreleased() === true ? null : $feed->release($version);
			$this->vulnerabilities = $feed->vulnerabilities($version);
		}

		[$this->status, $this->target, $this->url] = $this->check();
		$this->messages = $this->collectMessages();
	}

	/**
	 * Performs the update check
	 *
	 * @return list{Status, string|null, string|null} Status, target version and URL
	 */
	protected function check(): array
	{
		$feed    = $this->feed;
		$release = $this->release;
		$version = $this->version;

		if ($this->isUnreleased() === true) {
			return [Status::Unreleased, null, null];
		}

		// without data for the installed version,
		// we can at most link to its changes
		if ($feed === null || $release === null || $version === null) {
			$changes = $version ?? $feed?->latest();
			$url     = match ($changes) {
				null, '' => null,
				default  => $feed?->url($changes, 'changes', $version)
			};

			return [Status::Error, null, $url];
		}

		if ($this->isUpToDate() === true) {
			return [Status::UpToDate, null, $feed->url($version, 'changes', $version)];
		}

		// minimum possible security fixes are preferred
		// over all other updates and upgrades
		if ($this->isVulnerable() === true) {
			$fix = $this->securityUpdate();

			if ($fix !== null) {
				return [Status::SecurityUpdate, $fix, $feed->url($fix, 'changes', $version)];
			}

			return [Status::SecurityUpgrade, $feed->latest(), $feed->url($version, 'upgrade', $version)];
		}

		if ($this->securityOnly === true) {
			return [Status::NotVulnerable, null, $feed->url($version, 'changes', $version)];
		}

		// updates within the same major version
		$latest = $release->latest();

		if ($latest !== null && $latest !== $version) {
			return [Status::Update, $latest, $feed->url($latest, 'changes', $version)];
		}

		// updates to a newer major version that
		// are included with the license
		$free = $this->freeUpdate();

		if ($free !== null) {
			return [Status::Update, $free, $feed->url(Str::before($free, '.') . '.0', 'changes', $version)];
		}

		return [Status::Upgrade, $feed->latest(), $feed->url($version, 'upgrade', $version)];
	}

	/**
	 * Collects the custom messages for the installed version
	 */
	protected function collectMessages(): array|null
	{
		$feed = $this->feed;

		// without vulnerabilities, the version could not be checked
		if ($feed === null || $this->vulnerabilities === null) {
			return null;
		}

		$versions = [
			'kirby' => $this->app->version(),
			// some PHP version strings contain extra info that
			// makes them invalid so we need to strip it off
			'php'   => preg_replace('/^([^~+-]+).*$/', '$1', phpversion())
		];

		if ($this->plugin !== null) {
			$versions['plugin'] = $this->version;
		}

		return $feed->messages($versions);
	}

	/**
	 * Checks if the installed or a newer version
	 * supports the Kirby version
	 */
	public function compatibility(string $kirby): Compatibility
	{
		if ($this->feed === null || $this->version === null || $this->version === '') {
			return Compatibility::Unknown;
		}

		return $this->feed->compatibility($kirby, $this->version);
	}

	/**
	 * Returns the installed or the smallest newer
	 * version that supports the Kirby version
	 */
	public function compatibleVersion(string $kirby): string|null
	{
		if ($this->feed === null || $this->version === null || $this->version === '') {
			return null;
		}

		return $this->feed->compatibleVersion($kirby, $this->version);
	}

	/**
	 * Returns the currently installed version
	 */
	public function currentVersion(): string|null
	{
		return $this->version;
	}

	/**
	 * Returns the exceptions that were collected
	 * while loading and processing the update data
	 *
	 * @return array<Exception>
	 */
	public function exceptions(): array
	{
		return [...$this->exceptions, ...$this->feed?->exceptions() ?? []];
	}

	/**
	 * Finds the maximum possible major update
	 * that is included with the current license
	 */
	protected function freeUpdate(): string|null
	{
		$renewal = $this->app->system()->license()->renewal();

		if ($renewal === null || $this->feed === null || $this->version === null) {
			return null;
		}

		foreach ($this->feed->releases() as $release) {
			$latest  = $release->latest();
			$initial = $release->initialRelease();

			// the update is free if the initial release
			// was before the license renewal date
			if (
				$latest !== null &&
				$initial !== null &&
				$initial < $renewal &&
				version_compare($latest, $this->version, '>') === true
			) {
				return $latest;
			}
		}

		return null;
	}

	/**
	 * Checks if a newer major version is available
	 */
	public function hasMajor(): bool
	{
		$latest = $this->latestVersion();

		if ($latest === null || $this->version === null || $this->version === '') {
			return false;
		}

		return (int)$latest > (int)$this->version;
	}

	/**
	 * Checks if the installed version
	 * no longer receives any updates
	 */
	public function isEndOfLife(): bool
	{
		return $this->release?->isEndOfLife() === true;
	}

	/**
	 * Checks if the update check is limited to security updates
	 */
	public function isSecurityOnly(): bool
	{
		return $this->securityOnly;
	}

	/**
	 * Checks if the installed version is
	 * newer than the latest release
	 */
	public function isUnreleased(): bool
	{
		$latest = $this->latestVersion();

		return
			$latest !== null &&
			$this->version !== null &&
			version_compare($this->version, $latest, '>') === true;
	}

	/**
	 * Checks if the installed version is the latest release
	 */
	public function isUpToDate(): bool
	{
		return $this->release?->isLatest() === true;
	}

	/**
	 * Checks if known vulnerabilities affect the installed version;
	 * also `false` if it could not be checked, see `::status()`
	 */
	public function isVulnerable(): bool
	{
		return $this->vulnerabilities !== null && $this->vulnerabilities !== [];
	}

	/**
	 * Returns the translated label for the status
	 */
	public function label(): string
	{
		return $this->status->label($this->target);
	}

	/**
	 * Returns the latest available version
	 */
	public function latestVersion(): string|null
	{
		return $this->feed?->latest();
	}

	/**
	 * Returns all security messages unless no data
	 * is available; translated on every call as the
	 * translation can change after the update check
	 */
	public function messages(): array|null
	{
		$feed     = $this->feed;
		$messages = $this->messages;

		if ($feed === null || $messages === null) {
			return null;
		}

		$type = $this->plugin !== null ? 'plugin' : 'kirby';

		foreach ($this->vulnerabilities ?? [] as $vulnerability) {
			$data       = $vulnerability->toArray();
			$messages[] = [
				'text' => I18n::template(
					'system.issues.vulnerability.' . $type,
					null,
					[...$data, 'plugin' => $this->plugin]
				),
				'link' => $data['link'] ?? null,
				'icon' => 'bug'
			];
		}

		if ($this->isEndOfLife() === true) {
			$messages[] = [
				'text' => I18n::template(
					'system.issues.eol.' . $type,
					null,
					['plugin' => $this->plugin]
				),
				'link' => $this->release?->link() ?? 'https://getkirby.com/security/end-of-life',
				'icon' => 'bell'
			];
		}

		$php = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

		if ($feed->isPhpEndOfLife($php) === true) {
			$messages[] = [
				'text' => I18n::template('system.issues.eol.php', null, ['release' => $php]),
				'link' => 'https://getkirby.com/security/php-end-of-life',
				'icon' => 'bell'
			];
		}

		return $messages;
	}

	/**
	 * Finds the minimum possible security update
	 * to fix all known vulnerabilities
	 */
	protected function securityUpdate(): string|null
	{
		$feed = $this->feed;
		$max  = $this->release?->latest();

		if ($feed === null || $this->version === null || $max === null) {
			return null;
		}

		$vulnerabilities = $this->vulnerabilities ?? [];
		$version         = $this->version;

		// increase the version until it fixes all vulnerabilities;
		// the limit protects against contradicting data
		for ($i = 0; $vulnerabilities !== []; $i++) {
			if ($i === 10 || $version === $max) {
				return null;
			}

			// the version needs to fix all vulnerabilities, so use
			// the largest of the minimum fixed versions; without
			// a fix, try the max version as a last chance
			foreach ($vulnerabilities as $vulnerability) {
				$fix = $vulnerability->fixedVersion($this->version, $max) ?? $max;

				if (version_compare($fix, $version, '>') === true) {
					$version = $fix;
				}
			}

			// verify that the version doesn't have
			// any known vulnerabilities on its own
			$vulnerabilities = $feed->vulnerabilities($version);
		}

		return $version;
	}

	/**
	 * Returns the result of the update check
	 */
	public function status(): Status
	{
		return $this->status;
	}

	/**
	 * Checks if a version of the package supports
	 * the PHP version; `null` if the data cannot tell
	 */
	public function supportsPhp(string $version, string $php): bool|null
	{
		return $this->feed?->supportsPhp($version, $php);
	}

	/**
	 * Returns the version that is suggested for the update/upgrade
	 */
	public function targetVersion(): string|null
	{
		return $this->target;
	}

	/**
	 * Returns the most important human-readable
	 * status information as array
	 */
	public function toArray(): array
	{
		return [
			'currentVersion' => $this->currentVersion() ?? '?',
			'icon'           => $this->status()->icon(),
			'label'          => $this->label(),
			'latestVersion'  => $this->latestVersion() ?? '?',
			'pluginName'     => $this->plugin,
			'theme'          => $this->status()->theme(),
			'url'            => $this->url(),
		];
	}

	/**
	 * URL of the target version with fallback
	 * to the URL of the current version;
	 * `null` is returned if no URL is known
	 */
	public function url(): string|null
	{
		return $this->url;
	}

	/**
	 * Returns all vulnerabilities the current version
	 * is affected by unless no data is available
	 */
	public function vulnerabilities(): array|null
	{
		if ($this->vulnerabilities === null) {
			return null;
		}

		return array_map(
			fn (Vulnerability $vulnerability): array => $vulnerability->toArray(),
			$this->vulnerabilities
		);
	}
}
