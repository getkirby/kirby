<?php

namespace Kirby\Cms\Updates;

use Composer\Semver\Constraint\Constraint;
use Composer\Semver\Constraint\ConstraintInterface;
use Composer\Semver\VersionParser;
use Exception;
use Kirby\Cms\App;
use Kirby\Cms\System\UpdateStatus;
use Kirby\Exception\Exception as KirbyException;
use Kirby\Http\Remote;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * Update data from getkirby.com for Kirby or a plugin;
 * errors in the data are collected as exceptions
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
class Feed
{
	/**
	 * Cache lifetime of the update data in minutes
	 */
	protected const int LIFETIME = 3 * 24 * 60;

	/**
	 * Host to request the update data from
	 */
	public static string $host = 'https://getkirby.com';

	/**
	 * Marker that stores whether a previous remote
	 * request timed out
	 */
	protected static bool $timedOut = false;

	/**
	 * Plugin release lines and the Kirby versions
	 * they support; `null` for invalid rows
	 * @var list<array|null>
	 */
	protected array $compatibility = [];

	/**
	 * Valid constraints of the data, parsed in the constructor
	 * @var array<string, ConstraintInterface>
	 */
	protected array $constraints = [];

	/**
	 * End-of-life timestamps by PHP release
	 * @var array<string, int>
	 */
	protected array $eol = [];
	protected array $exceptions = [];
	protected string|null $latest;

	/** @var list<array{array<string, string>, array}> */
	protected array $messages = [];
	protected VersionParser $parser;

	/** @var list<array{string, Release}> */
	protected array $releases = [];

	/**
	 * Version ranges without known vulnerabilities
	 * @var list<string>
	 */
	protected array $secure = [];

	/** @var array<array-key, array> */
	protected array $urls = [];

	/**
	 * Normalized versions for matching
	 * @var array<string, Constraint|false>
	 */
	protected array $versions = [];

	/** @var list<array{string, Vulnerability}> */
	protected array $vulnerabilities = [];

	/**
	 * @param $plugin Plugin name or `null` for Kirby
	 */
	public function __construct(
		array $data,
		protected string|null $plugin = null
	) {
		$this->parser = new VersionParser();
		$this->latest = is_string($data['latest'] ?? null) === true ? $data['latest'] : null;

		foreach ($data['php'] ?? [] as $release => $date) {
			$time = is_string($date) === true ? strtotime($date) : false;

			if ($time !== false) {
				$this->eol[$release] = $time;
			}
		}

		foreach ($data['versions'] ?? [] as $constraint => $entry) {
			$constraint = (string)$constraint;

			if ($this->parse($constraint, 'versions') === false) {
				continue;
			}

			if (is_array($entry) === false) {
				$this->fail('Invalid entry "' . $constraint . '" in versions');
				continue;
			}

			$status = $entry['status'] ?? null;
			$php    = $entry['php'] ?? null;

			if (is_string($php) === true && $this->parse($php, 'versions') === false) {
				unset($entry['php']);
			}

			if ($status === 'latest' || $status === 'no-vulnerabilities') {
				$this->secure[] = $constraint;
			}

			// entries that only mark versions without
			// vulnerabilities are not releases
			if ($status !== 'no-vulnerabilities') {
				$this->releases[] = [$constraint, Release::from($entry)];
			}
		}

		foreach ($data['urls'] ?? [] as $constraint => $entry) {
			if ($this->parse((string)$constraint, 'urls') === true) {
				$this->urls[$constraint] = $entry;
			}
		}

		foreach ($data['incidents'] ?? [] as $incident) {
			$affected = $incident['affected'] ?? null;

			if (is_string($affected) === false) {
				$this->fail('Missing constraint affected in incidents');
				continue;
			}

			if ($this->parse($affected, 'incidents') === true) {
				$this->vulnerabilities[] = [$affected, new Vulnerability($incident)];
			}
		}

		// messages need a constraint for each package version
		$keys = $plugin !== null ? ['kirby', 'php', 'plugin'] : ['kirby', 'php'];

		foreach ($data['messages'] ?? [] as $message) {
			$constraints = [];

			foreach ($keys as $key) {
				$constraint = $message[$key] ?? null;

				if (is_string($constraint) === false) {
					$this->fail('Missing constraint ' . $key . ' in messages');
					continue 2;
				}

				if ($this->parse($constraint, 'messages') === false) {
					continue 2;
				}

				$constraints[$key] = $constraint;
			}

			$this->messages[] = [$constraints, $message];
		}

		// rows need a constraint for the plugin and Kirby versions
		foreach ($data['compatibility'] ?? [] as $row) {
			foreach (['kirby', 'plugin'] as $key) {
				$constraint = $row[$key] ?? null;

				if (is_string($constraint) === false) {
					$this->fail('Missing constraint ' . $key . ' in compatibility');
					$row = null;
					break;
				}

				if ($this->parse($constraint, 'compatibility') === false) {
					$row = null;
					break;
				}
			}

			$this->compatibility[] = $row;
		}
	}

	/**
	 * Checks if the version or a newer one supports
	 * the Kirby version by the `compatibility` list;
	 * only a compatible version beats invalid data
	 */
	public function compatibility(string $kirby, string $version): Compatibility
	{
		$compatible = $this->compatibleVersion($kirby, $version);

		if ($compatible === $version) {
			return Compatibility::Compatible;
		}

		// invalid data could have included the version and the
		// data doesn't cover releases after its latest one yet
		if (
			$this->normalize($kirby) === false ||
			$this->normalize($version) === false ||
			$this->compatibility === [] ||
			in_array(null, $this->compatibility, true) === true ||
			(
				$this->latest !== null &&
				version_compare($version, $this->latest, '>') === true
			)
		) {
			return Compatibility::Unknown;
		}

		if ($compatible === null) {
			return Compatibility::Incompatible;
		}

		return Compatibility::Update;
	}

	/**
	 * Returns the version itself if it supports the Kirby version
	 * by the `compatibility` list, otherwise the smallest newer
	 * release that does; `null` if no release does
	 */
	public function compatibleVersion(string $kirby, string $version): string|null
	{
		if ($this->normalize($version) === false) {
			return null;
		}

		$update = null;

		foreach ($this->compatibility as $row) {
			if ($row === null || $this->matches($row['kirby'], $kirby) === false) {
				continue;
			}

			if ($this->matches($row['plugin'], $version) === true) {
				return $version;
			}

			// smallest newer release that supports the Kirby version
			$latest = $row['latest'] ?? null;

			if (
				is_string($latest) === true &&
				version_compare($latest, $version, '>') === true &&
				($update === null || version_compare($latest, $update, '<') === true)
			) {
				$update = $latest;
			}
		}

		return $update;
	}

	/**
	 * Returns the exceptions that were collected
	 * while parsing and querying the data
	 */
	public function exceptions(): array
	{
		return $this->exceptions;
	}

	/**
	 * Collects an error in the data as exception
	 */
	protected function fail(
		string $message,
		string|null $version = null,
		Throwable|null $previous = null
	): void {
		$package = static::package($this->plugin);

		if ($version !== null) {
			$package .= '@' . $version;
		}

		$this->exceptions[] = new KirbyException(
			message:  $message . ' for ' . $package,
			previous: $previous
		);
	}

	/**
	 * Requests the update data from getkirby.com
	 *
	 * @throws Exception If the request fails or the data is invalid
	 */
	protected static function fetch(string $key): array
	{
		if (static::$timedOut === true) {
			throw new Exception(message: 'Previous remote request timed out'); // @codeCoverageIgnore
		}

		// TODO: Remove fallback to the deprecated `UpdateStatus::$host` in v7
		$host = match (UpdateStatus::$host) {
			'https://getkirby.com' => static::$host,
			default                => UpdateStatus::$host
		};

		$response = Remote::get($host . '/' . $key . '.json', ['timeout' => 2]);

		// allow status code HTTP 200 or 0 (e.g. for the file:// protocol)
		if (in_array($response->code(), [0, 200], true) === false) {
			throw new Exception(message: 'HTTP error ' . $response->code()); // @codeCoverageIgnore
		}

		$data = $response->json();

		if (is_array($data) === false) {
			throw new Exception(message: 'Invalid JSON data');
		}

		return $data;
	}

	/**
	 * Checks if the PHP release has reached its end of life
	 */
	public function isPhpEndOfLife(string $php): bool
	{
		$eol = $this->eol[$php] ?? null;
		return $eol !== null && $eol < time();
	}

	/**
	 * Returns the latest available version
	 */
	public function latest(): string|null
	{
		return $this->latest;
	}

	/**
	 * Loads the update data from cache or getkirby.com
	 *
	 * @param $plugin Plugin name or `null` for Kirby
	 * @param $version Installed version to invalidate the cache after updates
	 * @throws KirbyException If the data cannot be loaded
	 */
	public static function load(
		App $app,
		string|null $plugin = null,
		string|null $version = null
	): static {
		$cache = $app->cache('updates');
		$key   = $plugin !== null ? 'plugins/' . $plugin : 'security';
		$data  = $cache->get($key);

		// cached data is outdated after an update
		if (is_array($data) === true && ($data['_version'] ?? null) === $version) {
			return new static($data, $plugin);
		}

		// error message of a previous request
		if (is_string($data) === true) {
			throw new KirbyException($data);
		}

		// only request with a writable cache to reduce
		// strain on the CDN from repeated requests
		if ($cache->enabled() === false) {
			throw new KirbyException(
				message: 'Cannot check for updates without a working "updates" cache'
			);
		}

		try {
			$data = static::fetch($key);
		} catch (Exception $e) {
			$exception = new KirbyException(
				message:  'Could not load update data for ' . static::package($plugin) . ': ' . $e->getMessage(),
				previous: $e
			);

			// skip requests for other packages after a timeout
			// to avoid long Panel hangs
			if ($e->getCode() === 28) {
				static::$timedOut = true; // @codeCoverageIgnore
			} elseif (static::$timedOut === false) {
				// cache other errors to avoid repeated requests
				// (e.g. for plugins not on getkirby.com)
				$cache->set($key, $exception->getMessage(), static::LIFETIME);
			}

			throw $exception;
		}

		// store the version to get fresh data after an update
		$cache->set($key, [...$data, '_version' => $version], static::LIFETIME);

		return new static($data, $plugin);
	}

	/**
	 * Checks if the version satisfies a parsed constraint of the data
	 */
	protected function matches(string $constraint, string $version): bool
	{
		$version = $this->normalize($version);

		if ($version === false) {
			return false;
		}

		return $this->constraints[$constraint]->matches($version);
	}

	/**
	 * Returns all custom messages that match the versions
	 *
	 * @param array<string, string|null> $versions Kirby, PHP and plugin version
	 */
	public function messages(array $versions): array
	{
		$messages = [];

		foreach ($this->messages as [$constraints, $message]) {
			foreach ($constraints as $key => $constraint) {
				if (
					isset($versions[$key]) === false ||
					$this->matches($constraint, $versions[$key]) === false
				) {
					continue 2;
				}
			}

			$messages[] = $message;
		}

		return $messages;
	}

	/**
	 * Normalizes a version once for matching;
	 * `false` if it is invalid
	 */
	protected function normalize(string $version): Constraint|false
	{
		try {
			return $this->versions[$version] ??= new Constraint('==', $this->parser->normalize($version));
		} catch (Throwable $e) {
			$this->fail('Invalid version', $version, $e);
			return $this->versions[$version] = false;
		}
	}

	/**
	 * Returns the human-readable package name for error messages
	 */
	protected static function package(string|null $plugin): string
	{
		return $plugin !== null ? 'plugin ' . $plugin : 'Kirby';
	}

	/**
	 * Parses a version constraint of the data;
	 * `false` if it is invalid
	 *
	 * @param $section Section of the data for error messages
	 */
	protected function parse(string $constraint, string $section): bool
	{
		try {
			$this->constraints[$constraint] ??= $this->parser->parseConstraints($constraint);
			return true;
		} catch (Throwable $e) {
			$this->fail('Invalid constraint "' . $constraint . '" in ' . $section, previous: $e);
			return false;
		}
	}

	/**
	 * Returns the first entry of the `versions` list
	 * that matches the version
	 */
	public function release(string $version): Release|null
	{
		foreach ($this->releases as [$constraint, $release]) {
			if ($this->matches($constraint, $version) === true) {
				return $release;
			}
		}

		$this->fail('No matching version entry found', $version);

		return null;
	}

	/**
	 * Returns all entries of the `versions` list
	 *
	 * @return array<Release>
	 */
	public function releases(): array
	{
		return array_column($this->releases, 1);
	}

	/**
	 * Strips any non-numeric modifiers off a version;
	 * unstable releases are released before their stable
	 * release and likely contain the same vulnerabilities
	 */
	protected static function stable(string $version): string
	{
		preg_match('/^([0-9.]+)/', $version, $matches);
		return $matches[1] ?? $version;
	}

	/**
	 * Checks if the version supports the PHP version
	 * by the first matching entry of the `versions` list
	 * that names PHP versions; `null` if the data cannot tell
	 */
	public function supportsPhp(string $version, string $php): bool|null
	{
		foreach ($this->releases as [$constraint, $release]) {
			$supported = $release->php();

			if (
				$supported !== null &&
				$this->matches($constraint, $version) === true
			) {
				return $this->matches($supported, $php);
			}
		}

		return null;
	}

	/**
	 * Returns the URL for the version and purpose
	 * (e.g. `changes` or `upgrade`)
	 *
	 * @param $current Installed version for the URL template
	 */
	public function url(
		string $version,
		string $purpose,
		string|null $current = null
	): string|null {
		foreach ($this->urls as $constraint => $entry) {
			// use the first matching entry for the purpose
			if (
				isset($entry[$purpose]) === true &&
				$this->matches((string)$constraint, $version) === true
			) {
				return Str::template($entry[$purpose], [
					'current' => $current,
					'version' => $version
				]);
			}
		}

		$this->fail('No matching URL found', $version);

		return null;
	}

	/**
	 * Returns all vulnerabilities that affect the version
	 * (with the most severe first)
	 *
	 * @return array<Vulnerability>
	 */
	public function vulnerabilities(string $version): array
	{
		// versions marked without known vulnerabilities are not affected
		foreach ($this->secure as $constraint) {
			if ($this->matches($constraint, $version) === true) {
				return [];
			}
		}

		$stable          = static::stable($version);
		$vulnerabilities = [];

		foreach ($this->vulnerabilities as [$constraint, $vulnerability]) {
			if ($this->matches($constraint, $stable) === true) {
				$vulnerabilities[] = $vulnerability;
			}
		}

		usort($vulnerabilities, fn ($a, $b): int => $b->severity() <=> $a->severity());

		return $vulnerabilities;
	}
}
