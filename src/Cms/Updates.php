<?php

namespace Kirby\Cms;

use Kirby\Cms\Updates\Feed;
use Kirby\Cms\Updates\Incident;
use Kirby\Cms\Updates\Release;
use Kirby\Cms\Updates\Result;
use Kirby\Cms\Updates\Status;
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

	/** @var array<Incident>|null */
	protected array|null $incidents;
	protected array|null $messages;
	protected string|null $plugin;
	protected Release|null $release;
	protected Result $result;
	protected string|null $version;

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
			$this->release   = null;
			$this->incidents = null;
		} else {
			$this->release   = $feed->release($version);
			$this->incidents = $feed->incidents($version);
		}

		$this->result   = $this->check();
		$this->messages = $this->collectMessages();
	}

	/**
	 * Performs the update check
	 */
	protected function check(): Result
	{
		$feed    = $this->feed;
		$release = $this->release;
		$version = $this->version;

		// without data for the installed version,
		// we can at most link to its changes
		if ($feed === null || $release === null || $version === null) {
			$changes = $version ?? $feed?->latest();

			return new Result(
				status: Status::Error,
				url:    match ($changes) {
					null, '' => null,
					default  => $feed?->url($changes, 'changes', $version)
				}
			);
		}

		if ($this->isUpToDate() === true) {
			return new Result(
				status: Status::UpToDate,
				url:    $feed->url($version, 'changes', $version)
			);
		}

		if ($this->isUnreleased() === true) {
			return new Result(status: Status::Unreleased);
		}

		// minimum possible security fixes are preferred
		// over all other updates and upgrades
		if ($this->isVulnerable() === true) {
			$fix = $this->securityUpdate();

			if ($fix !== null) {
				return new Result(
					status:  Status::SecurityUpdate,
					version: $fix,
					url:     $feed->url($fix, 'changes', $version)
				);
			}

			return new Result(
				status:  Status::SecurityUpgrade,
				version: $feed->latest(),
				url:     $feed->url($version, 'upgrade', $version)
			);
		}

		if ($this->securityOnly === true) {
			return new Result(
				status: Status::NotVulnerable,
				url:    $feed->url($version, 'changes', $version)
			);
		}

		// updates within the same major version
		$latest = $release->latest();

		if ($latest !== null && $latest !== $version) {
			return new Result(
				status:  Status::Update,
				version: $latest,
				url:     $feed->url($latest, 'changes', $version)
			);
		}

		// updates to a newer major version that
		// are included with the license
		$free = $this->freeUpdate();

		if ($free !== null) {
			return new Result(
				status:  Status::Update,
				version: $free,
				url:     $feed->url(Str::before($free, '.') . '.0', 'changes', $version)
			);
		}

		return new Result(
			status:  Status::Upgrade,
			version: $feed->latest(),
			url:     $feed->url($version, 'upgrade', $version)
		);
	}

	/**
	 * Collects the security messages for the installed version
	 */
	protected function collectMessages(): array|null
	{
		$feed = $this->feed;

		// without incidents, the version could not be checked
		if ($feed === null || $this->incidents === null) {
			return null;
		}

		$type     = $this->plugin !== null ? 'plugin' : 'kirby';
		$versions = [
			'kirby' => $this->app->version(),
			// some PHP version strings contain extra info that
			// makes them invalid so we need to strip it off
			'php'   => preg_replace('/^([^~+-]+).*$/', '$1', phpversion())
		];

		if ($this->plugin !== null) {
			$versions['plugin'] = $this->version;
		}

		$messages = $feed->messages($versions);

		foreach ($this->incidents as $incident) {
			$data       = $incident->toArray();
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
		return $this->newer($this->latestVersion(), 1);
	}

	/**
	 * Checks if the installed major version
	 * has a newer minor release
	 */
	public function hasMinor(): bool
	{
		return $this->newer($this->release?->latest(), 2);
	}

	/**
	 * Checks if the installed minor version has a newer patch
	 * release; only known while that patch is the latest
	 * release of the installed major version
	 */
	public function hasPatch(): bool
	{
		return $this->newer($this->release?->latest(), 3);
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
	 * Checks if the installed version is
	 * newer than the latest release
	 */
	public function isUnreleased(): bool
	{
		return $this->release?->isUnreleased() === true;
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
		return $this->incidents !== null && $this->incidents !== [];
	}

	/**
	 * Returns the translated label for the status
	 */
	public function label(): string
	{
		return $this->result->status()->label($this->result->version());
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
	 * is available
	 */
	public function messages(): array|null
	{
		return $this->messages;
	}

	/**
	 * Checks if the version is newer than the installed one
	 * in the part (1 = major, 2 = minor, 3 = patch) while
	 * all parts before it are the same
	 */
	protected function newer(string|null $version, int $part): bool
	{
		if ($version === null || $this->version === null || $this->version === '') {
			return false;
		}

		$installed = array_map(intval(...), explode('.', $this->version));
		$version   = array_map(intval(...), explode('.', $version));

		for ($i = 0; $i < $part - 1; $i++) {
			if (($version[$i] ?? 0) !== ($installed[$i] ?? 0)) {
				return false;
			}
		}

		return ($version[$part - 1] ?? 0) > ($installed[$part - 1] ?? 0);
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

		$incidents = $this->incidents ?? [];
		$version   = $this->version;

		// increase the version until it fixes all vulnerabilities;
		// the limit protects against contradicting data
		for ($i = 0; $incidents !== []; $i++) {
			if ($i === 10 || $version === $max) {
				return null;
			}

			// the version needs to fix all vulnerabilities, so use
			// the largest of the minimum fixed versions; without
			// a fix, try the max version as a last chance
			foreach ($incidents as $incident) {
				$fix = $incident->fixedVersion($this->version, $max) ?? $max;

				if (version_compare($fix, $version, '>') === true) {
					$version = $fix;
				}
			}

			// verify that the version doesn't have
			// any known vulnerabilities on its own
			$incidents = $feed->incidents($version);
		}

		return $version;
	}

	/**
	 * Returns the result of the update check
	 */
	public function status(): Status
	{
		return $this->result->status();
	}

	/**
	 * Returns the version that is suggested for the update/upgrade
	 */
	public function targetVersion(): string|null
	{
		return $this->result->version();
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
		return $this->result->url();
	}

	/**
	 * Returns all vulnerabilities the current version
	 * is affected by unless no data is available
	 */
	public function vulnerabilities(): array|null
	{
		if ($this->incidents === null) {
			return null;
		}

		return array_map(
			fn (Incident $incident) => $incident->toArray(),
			$this->incidents
		);
	}
}
