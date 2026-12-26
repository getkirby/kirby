<?php

namespace Kirby\Cms;

use Kirby\Cms\System\UpdateStatus;
use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Plugin\Plugin;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * The System class gathers all information
 * about the server, PHP and other environment
 * parameters and checks for a valid setup.
 *
 * This is mostly used by the panel installer
 * to check if the panel can be installed at all.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class System
{
	// cache
	protected License|null $license = null;
	protected Updates|null $updates = null;

	public function __construct(protected App $app)
	{
		// try to create all folders that could be missing
		$this->init();
	}

	/**
	 * Improved `var_dump` output
	 * @codeCoverageIgnore
	 */
	public function __debugInfo(): array
	{
		return $this->toArray();
	}

	/**
	 * Check for a writable accounts folder
	 */
	public function accounts(): bool
	{
		return is_writable($this->app->root('accounts')) === true;
	}

	/**
	 * Check for a writable content folder
	 */
	public function content(): bool
	{
		return is_writable($this->app->root('content')) === true;
	}

	/**
	 * Creates the update check for Kirby unless
	 * it has been disabled
	 * @since 6.1.0
	 *
	 * @param $data Custom override for the getkirby.com update data
	 */
	protected function createUpdates(array|null $data = null): Updates|null
	{
		$option =
			$this->app->option('updates.kirby') ??
			$this->app->option('updates', true);

		if ($option === false) {
			return null;
		}

		return new Updates(
			package: $this->app,
			securityOnly: $option === 'security',
			data: $data
		);
	}

	/**
	 * Returns the URL to the file within a system folder
	 * if the file is located in the document
	 * root. Otherwise it will return null.
	 *
	 * @param $folder 'git', 'content', 'site', 'kirby'
	 */
	public function exposedFileUrl(string $folder): string|null
	{
		if (!$url = $this->folderUrl($folder)) {
			return null;
		}

		switch ($folder) {
			case 'content':
				return $url . '/' . basename($this->app->site()->version('latest')->contentFile());
			case 'git':
				return $url . '/config';
			case 'kirby':
				return $url . '/LICENSE.md';
			case 'site':
				$root  = $this->app->root('site');
				$files = glob($root . '/blueprints/*.yml');

				if ($files === []) {
					$files = glob($root . '/templates/*.*');
				}

				if ($files === []) {
					$files = glob($root . '/snippets/*.*');
				}

				if ($files === [] || $files[0] === '') {
					return $url;
				}

				$file = $files[0];
				$file = basename(dirname($file)) . '/' . basename($file);

				return $url . '/' . $file;
			default:
				return null;
		}
	}

	/**
	 * Returns the status of all required PHP extensions
	 * @since 6.0.0
	 *
	 * @return array<string, bool>
	 */
	public function extensions(): array
	{
		return [
			'ctype'     => extension_loaded('ctype'),
			'curl'      => extension_loaded('curl'),
			'dom'       => extension_loaded('dom'),
			'filter'    => extension_loaded('filter'),
			'hash'      => extension_loaded('hash'),
			'iconv'     => extension_loaded('iconv'),
			'json'      => extension_loaded('json'),
			'libxml'    => extension_loaded('libxml'),
			'mbstring'  => extension_loaded('mbstring'),
			'openssl'   => extension_loaded('openssl'),
			'SimpleXML' => extension_loaded('SimpleXML')
		];
	}

	/**
	 * Returns the URL to a system folder
	 * if the folder is located in the document
	 * root. Otherwise it will return null.
	 *
	 * @param $folder 'git', 'content', 'site', 'kirby'
	 */
	public function folderUrl(string $folder): string|null
	{
		$index = $this->app->root('index');
		$root  = match ($folder) {
			'git'   => $index . '/.git',
			default => $this->app->root($folder)
		};

		if (
			$root === null ||
			is_dir($root) === false ||
			is_dir($index) === false
		) {
			return null;
		}

		$root  = realpath($root);
		$index = realpath($index);

		// windows
		$root  = str_replace('\\', '/', $root);
		$index = str_replace('\\', '/', $index);

		// the folder is not within the document root?
		if (Str::startsWith($root, $index) === false) {
			return null;
		}

		// get the path after the document root
		$path = trim(Str::after($root, $index), '/');

		// build the absolute URL to the folder
		return Url::to($path);
	}

	/**
	 * Returns the app's human-readable
	 * index URL without scheme
	 */
	public function indexUrl(): string
	{
		return $this->app->url('index', true)
			->setScheme(null)
			->setSlash(false)
			->toString();
	}

	/**
	 * Returns an array with relevant system information
	 * used for debugging
	 * @since 4.3.0
	 */
	public function info(): array
	{
		return [
			'kirby'     => $this->app->version(),
			'php'       => phpversion(),
			'server'    => $this->serverSoftware(),
			'license'   => $this->license()->label(),
			'languages' => $this->app->languages()->values(
				fn ($lang) => $lang->code()
			)
		];
	}

	/**
	 * Create the most important folders
	 * if they don't exist yet
	 *
	 * @throws PermissionException
	 */
	public function init(): void
	{
		// init /site/accounts
		try {
			Dir::make($this->app->root('accounts'));
		} catch (Throwable) {
			throw new PermissionException(
				message: 'The accounts directory could not be created'
			);
		}

		// init /site/sessions
		try {
			Dir::make($this->app->root('sessions'));
		} catch (Throwable) {
			throw new PermissionException(
				message: 'The sessions directory could not be created'
			);
		}

		// init /content
		try {
			Dir::make($this->app->root('content'));
		} catch (Throwable) {
			throw new PermissionException(
				message: 'The content directory could not be created'
			);
		}

		// init /media
		try {
			Dir::make($this->app->root('media'));
		} catch (Throwable) {
			throw new PermissionException(
				message: 'The media directory could not be created'
			);
		}
	}

	/**
	 * Check if the Panel has 2FA activated
	 *
	 * @deprecated 6.0.0 Use `$kirby->auth()->methods()->hasAnyRequiring2FA()` instead
	 */
	public function is2FA(): bool
	{
		return $this->app->auth()->methods()->hasAnyRequiring2FA();
	}

	/**
	 * Check if the Panel has 2FA with TOTP activated
	 *
	 * @deprecated 6.0.0 Use `$kirby->auth()->methods()->hasAnyRequiring2FA()` and
	 *                   `$kirby->auth()->enabledChallenges()` instead
	 */
	public function is2FAWithTOTP(): bool
	{
		return
			$this->is2FA() === true &&
			in_array('totp', $this->app->auth()->enabledChallenges(), true) === true;
	}

	/**
	 * Check if the Panel is installable.
	 * On a public server the panel.install
	 * option must be explicitly set to true
	 * to get the installer up and running.
	 */
	public function isInstallable(): bool
	{
		return in_array(false, array_values($this->extensions()), true) === false && ($this->isLocal() === true || $this->app->option('panel.install', false) === true);
	}

	/**
	 * Check if Kirby is already installed
	 */
	public function isInstalled(): bool
	{
		return $this->app->users()->count() > 0;
	}

	/**
	 * Check if this is a local installation
	 */
	public function isLocal(): bool
	{
		return $this->app->environment()->isLocal();
	}

	/**
	 * Check if all tests pass
	 */
	public function isOk(): bool
	{
		return in_array(false, array_values($this->status()), true) === false;
	}

	/**
	 * Loads the license file and returns
	 * the license information if available
	 */
	public function license(): License
	{
		if ($this->license !== null) {
			return $this->license; // @codeCoverageIgnore
		}

		// load the license
		$this->license = License::read();

		// if the license has expired,
		// try to get it reissued by the hub
		$this->license->reissue();

		return $this->license;
	}

	/**
	 * Returns the configured UI modes for the login form
	 * with their respective options
	 *
	 * @throws InvalidArgumentException If the configuration is invalid
	 *                                  (only in debug mode)
	 *
	 * @deprecated 6.0.0 Use `$kirby->auth()->methods()->enabled()` instead
	 */
	public function loginMethods(): array
	{
		return $this->app->auth()->methods()->enabled();
	}

	/**
	 * Check for a writable media folder
	 */
	public function media(): bool
	{
		return is_writable($this->app->root('media')) === true;
	}

	/**
	 * Returns a sorted collection of all
	 * installed plugins
	 *
	 * @return Collection<Plugin>
	 */
	public function plugins(): Collection
	{
		$plugins = new Collection($this->app->plugins());
		return $plugins->sortBy('name', 'asc');
	}

	/**
	 * Validates the license key
	 * and adds it to the .license file in the config
	 * folder if possible.
	 *
	 * @throws Exception
	 * @throws InvalidArgumentException
	 */
	public function register(
		string|null $license = null,
		string|null $email = null
	): bool {
		$license = new License(
			code: $license,
			domain: License::siteDomain(),
			email: $email,
		);

		$this->license = $license->register();
		return true;
	}

	/**
	 * Returns the detected server software
	 */
	public function serverSoftware(): string
	{
		return $this->app->environment()->get('SERVER_SOFTWARE', '–');
	}

	/**
	 * Returns the short version of the detected server software
	 * @since 4.6.0
	 */
	public function serverSoftwareShort(): string
	{
		return explode(' ', $this->serverSoftware(), 2)[0];
	}

	/**
	 * Check for a writable sessions folder
	 */
	public function sessions(): bool
	{
		return is_writable($this->app->root('sessions')) === true;
	}

	/**
	 * Returns a status array of all checks
	 *
	 * @return array{accounts: bool, content: bool, media: bool, sessions: bool}
	 */
	public function status(): array
	{
		return [
			'accounts' => $this->accounts(),
			'content'  => $this->content(),
			'media'    => $this->media(),
			'sessions' => $this->sessions(),
		];
	}

	/**
	 * Returns the site's title as defined in the
	 * content file or `site.yml` blueprint
	 * @since 3.6.0
	 */
	public function title(): string
	{
		$site = $this->app->site();

		if ($site->title()->isNotEmpty() === true) {
			return $site->title()->value();
		}

		return $site->blueprint()->title();
	}

	/**
	 * @see `self::status()`
	 *
	 * @return array{accounts: bool, content: bool, media: bool, sessions: bool}
	 */
	public function toArray(): array
	{
		return $this->status();
	}

	/**
	 * Returns the update check for Kirby unless
	 * it has been disabled
	 * @since 6.1.0
	 */
	public function updates(): Updates|null
	{
		return $this->updates ??= $this->createUpdates();
	}

	/**
	 * Returns the update status object unless
	 * the update check for Kirby has been disabled
	 * @since 3.8.0
	 * @deprecated 6.1.0 Use `$system->updates()` instead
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
	 * Upgrade to the new folder separator
	 */
	public static function upgradeContent(string $root): void
	{
		$index = Dir::read($root);

		foreach ($index as $dir) {
			$oldRoot = $root . '/' . $dir;
			$newRoot = preg_replace('!\/([0-9]+)\-!', '/$1_', $oldRoot);

			if (is_dir($oldRoot) === true) {
				Dir::move($oldRoot, $newRoot);
				static::upgradeContent($newRoot);
			}
		}
	}
}
