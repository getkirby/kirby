<?php

namespace Kirby\Plugin;

use Closure;
use Composer\InstalledVersions;
use Kirby\Cms\App;
use Kirby\Cms\Helpers;
use Kirby\Cms\System\UpdateStatus;
use Kirby\Cms\Updates;
use Kirby\Cms\Updates\Status;
use Kirby\Data\Data;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\A;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Str;
use Kirby\Toolkit\V;
use Throwable;

/**
 * Represents a Plugin and handles parsing of
 * the composer.json. It also creates the prefix
 * and media url for the plugin.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Plugin
{
	protected Assets|null $assets = null;
	protected License|Closure|array|string $license;
	protected string $root;
	protected Updates|null $updates = null;

	/**
	 * @param $name Plugin name within Kirby (`vendor/plugin`)
	 * @param array<string, mixed> $extends Plugin extensions by type
	 * @param array<string, mixed> $info Plugin info, overrides the composer.json data
	 *
	 * @throws InvalidArgumentException If the plugin name has an invalid format
	 */
	public function __construct(
		protected string $name,
		protected array $extends = [],
		protected array $info = [],
		Closure|string|array|null $license = null,
		string|null $root = null,
		protected string|null $version = null,
	) {
		static::validateName($name);

		// TODO: Remove in v7
		if ($extendsRoot = $extends['root'] ?? null) {
			Helpers::deprecated('Plugin "' . $name . '": Passing the `root` inside the `extends` array has been deprecated. Pass it directly as named argument `root`.', 'plugin-extends-root');
			$root ??= $extendsRoot;
			unset($this->extends['root']);
		}

		$this->root = $root ?? dirname(debug_backtrace()[0]['file']);

		// TODO: Remove in v7
		if ($info = $extends['info'] ?? null) {
			Helpers::deprecated('Plugin "' . $name . '": Passing an `info` array inside the `extends` array has been deprecated. Pass the individual entries directly as named `info` argument.', 'plugin-extends-root');

			if (is_array($info) === true) {
				$this->info = [...$info, ...$this->info];
			}

			unset($this->extends['info']);
		}

		// read composer.json and use as info fallback
		$composer      = Data::read($this->manifest(), fail: false);
		$this->info    = [...$composer, ...$this->info];
		$this->license = $license ?? $this->info['license'] ?? '-';
	}

	/**
	 * Allows access to any composer.json field by method call
	 */
	public function __call(string $key, array|null $arguments = null): mixed
	{
		return $this->info()[$key] ?? null;
	}

	/**
	 * Returns the plugin asset object for a specific asset
	 */
	public function asset(string $path): Asset|null
	{
		return $this->assets()->get($path);
	}

	/**
	 * Returns the plugin assets collection
	 */
	public function assets(): Assets
	{
		return $this->assets ??= Assets::factory($this);
	}

	/**
	 * Returns the array with author information
	 * from the composer.json file
	 *
	 * @return array<array<string, string>>
	 */
	public function authors(): array
	{
		return $this->info()['authors'] ?? [];
	}

	/**
	 * Returns a comma-separated list with all author names
	 */
	public function authorsNames(): string
	{
		$names = [];

		foreach ($this->authors() as $author) {
			$names[] = $author['name'] ?? null;
		}

		return implode(', ', array_filter($names));
	}

	/**
	 * Creates the update check for the plugin
	 * unless it has been disabled
	 * @since 6.1.0
	 *
	 * @param $data Custom override for the getkirby.com update data
	 */
	protected function createUpdates(array|null $data = null): Updates|null
	{
		$kirby  = $this->kirby();
		$option = $kirby->option('updates.plugins');

		// specific configuration per plugin
		if (is_array($option) === true) {
			// filter all option values by glob match
			$option = A::filter(
				$option,
				fn ($value, $key): bool => fnmatch($key, $this->name()) === true
			);

			// sort the matches by key length (with longest key first)
			$keys = array_map(strlen(...), array_keys($option));
			array_multisort($keys, SORT_DESC, $option);

			if ($option !== []) {
				// use the first and therefore longest key (= most specific match)
				$option = reset($option);
			} else {
				// fallback to the default option value
				$option = true;
			}
		}

		$option ??= $kirby->option('updates') ?? true;

		// a group without `plugins` only configures Kirby itself
		if (is_array($option) === true) {
			$option = true;
		}

		if ($option !== true) {
			return null;
		}

		return new Updates(package: $this, data: $data);
	}

	/**
	 * Returns the associative array of extensions the plugin bundles
	 *
	 * @return array<string, mixed>
	 */
	public function extends(): array
	{
		return $this->extends;
	}

	/**
	 * Returns the unique ID for the plugin
	 * (alias for the plugin name)
	 */
	public function id(): string
	{
		return $this->name();
	}

	/**
	 * Returns the info data (from composer.json)
	 *
	 * @return array<string, mixed>
	 */
	public function info(): array
	{
		return $this->info;
	}

	/**
	 * Current $kirby instance
	 */
	public function kirby(): App
	{
		return App::instance();
	}

	/**
	 * Returns the license object
	 */
	public function license(): License
	{
		// resolve license info from Closure, array or string
		return License::from(
			plugin: $this,
			license: $this->license
		);
	}

	/**
	 * Returns the link to the plugin homepage
	 */
	public function link(): string|null
	{
		// Prefer link to plugin directory
		$status = $this->updates()?->status();

		if ($status !== null && $status !== Status::Error) {
			return 'https://plugins.getkirby.com/' . $this->name();
		}

		// Fallback to plugin info
		$info   = $this->info();
		$link   = $info['homepage'] ?? null;
		$link ??= $info['support']['docs'] ?? null;
		$link ??= $info['support']['source'] ?? null;

		return V::url($link) === true ? $link : null;
	}

	/**
	 * Returns the path to the plugin's composer.json
	 */
	#[BlockCollectionAccess]
	public function manifest(): string
	{
		return $this->root() . '/composer.json';
	}

	/**
	 * Returns the root where plugin assets are copied to
	 */
	#[BlockCollectionAccess]
	public function mediaRoot(): string
	{
		return $this->kirby()->root('media') . '/plugins/' . $this->name();
	}

	/**
	 * Returns the base URL for plugin assets
	 */
	public function mediaUrl(): string
	{
		return $this->kirby()->url('media') . '/plugins/' . $this->name();
	}

	/**
	 * Returns the plugin name (`vendor/plugin`)
	 */
	public function name(): string
	{
		return $this->name;
	}

	/**
	 * Returns a Kirby option value for this plugin
	 */
	public function option(string $key)
	{
		return $this->kirby()->option($this->prefix() . '.' . $key);
	}

	/**
	 * Returns the option prefix (`vendor.plugin`)
	 */
	public function prefix(): string
	{
		return str_replace('/', '.', $this->name());
	}

	/**
	 * Returns the root where the plugin files are stored
	 */
	#[BlockCollectionAccess]
	public function root(): string
	{
		return $this->root;
	}

	/**
	 * Returns all available plugin metadata
	 *
	 * @return array<string, mixed>
	 */
	#[BlockCollectionAccess]
	public function toArray(): array
	{
		return [
			'authors'     => $this->authors(),
			'description' => $this->description(),
			'name'        => $this->name(),
			'license'     => $this->license()->toArray(),
			'link'        => $this->link(),
			'root'        => $this->root(),
			'version'     => $this->version()
		];
	}

	/**
	 * Returns the update check for the plugin
	 * unless it has been disabled
	 * @since 6.1.0
	 */
	public function updates(): Updates|null
	{
		return $this->updates ??= $this->createUpdates();
	}

	/**
	 * Returns the update status object unless the
	 * update check has been disabled for the plugin
	 * @since 3.8.0
	 * @deprecated 6.1.0 Use `$plugin->updates()` instead
	 *
	 * @param $data Custom override for the getkirby.com update data
	 */
	public function updateStatus(array|null $data = null): UpdateStatus|null
	{
		$updates = $this->updates ??= $this->createUpdates($data);

		if ($updates === null) {
			return null;
		}

		return new UpdateStatus($updates);
	}

	/**
	 * Checks if the name follows the required pattern
	 * and throws an exception if not
	 *
	 * @throws InvalidArgumentException
	 */
	public static function validateName(string $name): void
	{
		if (preg_match('!^[a-z0-9-]+\/[a-z0-9-]+$!i', $name) !== 1) {
			throw new InvalidArgumentException(
				message: 'The plugin name must follow the format "a-z0-9-/a-z0-9-"'
			);
		}
	}

	/**
	 * Returns the normalized version number
	 * from the composer.json file
	 */
	public function version(): string|null
	{
		$name = $this->info()['name'] ?? null;

		try {
			// try to get version from "vendor/composer/installed.php",
			// this is the most reliable source for the version
			$version = $name !== null ? InstalledVersions::getPrettyVersion($name) : null;
		} catch (Throwable) {
			$version = null;
		}

		// fallback to the version provided in the plugin's index.php: as named
		// argument, entry in the info array or from the composer.json file
		$version ??= $this->version ?? $this->info()['version'] ?? null;

		if (
			is_string($version) !== true ||
			$version === '' ||
			Str::endsWith($version, '+no-version-set')
		) {
			return null;
		}

		// normalize the version number to be without leading `v`
		$version = ltrim($version, 'vV');

		// ensure that the version number now starts with a digit
		if (preg_match('/^[0-9]/', $version) !== 1) {
			return null;
		}

		return $version;
	}
}
