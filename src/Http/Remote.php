<?php

namespace Kirby\Http;

use CurlHandle;
use Exception;
use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\F;
use Kirby\Toolkit\Str;
use stdClass;
use WeakReference;

/**
 * A handy little class to handle all kinds of remote requests
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Remote
{
	public const int CA_INTERNAL = 1;
	public const int CA_SYSTEM   = 2;

	/**
	 * @var array<string, mixed>
	 */
	public static array $defaults = [
		'agent'     => null,
		'basicAuth' => null,
		'body'      => true,
		'ca'        => self::CA_INTERNAL,
		'data'      => [],
		// sets `Accept-Encoding`; '' accepts all encodings curl supports
		'encoding'  => '',
		'file'      => null,
		'headers'   => [],
		'interface' => null,
		'method'    => 'GET',
		'progress'  => null,
		'protocols' => CURLPROTO_HTTP | CURLPROTO_HTTPS,
		'safe'      => false,
		'test'      => false,
		'timeout'   => 10,
	];

	public string|null $content = null;
	public CurlHandle|false $curl;
	public array $curlopt = [];
	public int $errorCode;
	public string $errorMessage;
	public array $headers = [];
	public array $info = [];

	/**
	 * @throws Exception when the curl request failed
	 */
	public function __construct(
		string $url,
		public array $options = []
	) {
		$defaults = static::$defaults;

		// use the system CA store by default if
		// one has been configured in php.ini
		$cainfo = ini_get('curl.cainfo');

		// Suppress warnings e.g. if system CA is outside of open_basedir (See: issue #6236)
		if (
			is_string($cainfo) === true &&
			$cainfo !== '' &&
			@is_file($cainfo) === true
		) {
			$defaults['ca'] = self::CA_SYSTEM;
		}

		// update the defaults with App config if set;
		// request the App instance lazily
		if ($app = App::instance(lazy: true)) {
			/** @var array $remote */
			$remote   = $app->option('remote', []);
			$defaults = [...$defaults, ...$remote];
		}

		// set all options, incl. url
		$this->options = [...$defaults, ...$options, 'url' => $url];

		// send the request
		$this->fetch();
	}

	/**
	 * Magic getter for request info data
	 */
	public function __call(string $method, array $arguments = [])
	{
		$method = str_replace('-', '_', Str::kebab($method));
		return $this->info[$method] ?? null;
	}

	public static function __callStatic(
		string $method,
		array $arguments = []
	): static {
		/** @var string $url */
		$url = $arguments[0];

		/** @var array $options */
		$options = $arguments[1] ?? [];

		return new static(
			url: $url,
			options: ['method' => strtoupper($method), ...$options]
		);
	}

	/**
	 * Returns the http status code
	 */
	public function code(): int|null
	{
		return $this->info['http_code'] ?? null;
	}

	/**
	 * Returns the response content
	 */
	public function content(): string|null
	{
		return $this->content;
	}

	/**
	 * Sets up all curl options and sends the request
	 *
	 * @return $this
	 * @throws Exception when the curl request failed
	 */
	public function fetch(): static
	{
		// a header callback that captured `$this` strongly would keep the
		// object and its curl handle (incl. the open connection) alive
		// in a reference cycle until the next GC run
		$remote = WeakReference::create($this);

		// curl options
		$this->curlopt = [
			CURLOPT_URL              => $this->options['url'],
			CURLOPT_ENCODING         => $this->options['encoding'],
			CURLOPT_CONNECTTIMEOUT   => $this->options['timeout'],
			CURLOPT_TIMEOUT          => $this->options['timeout'],
			CURLOPT_AUTOREFERER      => true,
			CURLOPT_RETURNTRANSFER   => $this->options['body'],
			CURLOPT_FOLLOWLOCATION   => true,
			CURLOPT_MAXREDIRS        => 10,
			CURLOPT_PROTOCOLS        => $this->options['protocols'],
			CURLOPT_REDIR_PROTOCOLS  => $this->options['protocols'],
			CURLOPT_HEADER           => false,
			CURLOPT_HEADERFUNCTION   => static function ($curl, string $header) use ($remote): int {
				$request = $remote->get();
				$parts   = explode(':', $header, 2);
				$key     = trim($parts[0]);
				$value   = trim($parts[1] ?? '');

				if ($request !== null && $key !== '' && $value !== '') {
					$request->headers[$key] = $value;
				}

				return strlen($header);
			}
		];

		// discard the response body, cURL would print it otherwise
		if ($this->options['body'] === false) {
			$this->curlopt[CURLOPT_WRITEFUNCTION] = static fn ($curl, string $data): int => strlen($data);
		}

		// determine the TLS CA to use
		if ($this->options['ca'] === self::CA_INTERNAL) {
			$this->curlopt[CURLOPT_SSL_VERIFYPEER] = true;
			$this->curlopt[CURLOPT_CAINFO] = dirname(__DIR__, 2) . '/cacert.pem';
		} elseif ($this->options['ca'] === self::CA_SYSTEM) {
			$this->curlopt[CURLOPT_SSL_VERIFYPEER] = true;
		} elseif ($this->options['ca'] === false) {
			$this->curlopt[CURLOPT_SSL_VERIFYPEER] = false;
		} elseif (
			is_string($this->options['ca']) === true &&
			is_file($this->options['ca']) === true
		) {
			$this->curlopt[CURLOPT_SSL_VERIFYPEER] = true;
			$this->curlopt[CURLOPT_CAINFO] = $this->options['ca'];
		} elseif (
			is_string($this->options['ca']) === true &&
			is_dir($this->options['ca']) === true
		) {
			$this->curlopt[CURLOPT_SSL_VERIFYPEER] = true;
			$this->curlopt[CURLOPT_CAPATH] = $this->options['ca'];
		} else {
			throw new InvalidArgumentException(
				message: 'Invalid "ca" option for the Remote class'
			);
		}

		// add the progress
		if (is_callable($this->options['progress']) === true) {
			$this->curlopt[CURLOPT_NOPROGRESS]       = false;
			$this->curlopt[CURLOPT_PROGRESSFUNCTION] = $this->options['progress'];
		}

		// add all headers
		if (empty($this->options['headers']) === false) {
			// convert associative arrays to strings
			$headers = [];

			foreach ($this->options['headers'] as $key => $value) {
				if (is_string($key) === true) {
					$value = $key . ': ' . $value;
				}

				// Prevent header injection by
				// stripping new line characters
				$headers[] = str_replace(["\r", "\n"], '', $value);
			}

			$this->curlopt[CURLOPT_HTTPHEADER] = $headers;
		}

		// add HTTP Basic authentication
		if (empty($this->options['basicAuth']) === false) {
			$this->curlopt[CURLOPT_USERPWD] = $this->options['basicAuth'];
		}

		// add the user agent
		if (empty($this->options['agent']) === false) {
			$this->curlopt[CURLOPT_USERAGENT] = $this->options['agent'];
		}

		// add the network interface
		if (empty($this->options['interface']) === false) {
			$this->curlopt[CURLOPT_INTERFACE] = $this->options['interface'];
		}

		// do some request specific stuff
		switch (strtoupper($this->options['method'])) {
			case 'POST':
				$this->curlopt[CURLOPT_POST]          = true;
				$this->curlopt[CURLOPT_CUSTOMREQUEST] = 'POST';
				$this->curlopt[CURLOPT_POSTFIELDS]    = $this->postfields($this->options['data']);
				break;
			case 'PUT':
				$this->curlopt[CURLOPT_CUSTOMREQUEST] = 'PUT';
				$this->curlopt[CURLOPT_POSTFIELDS]    = $this->postfields($this->options['data']);

				// put a file
				if ($this->options['file']) {
					$this->curlopt[CURLOPT_INFILE]     = fopen($this->options['file'], 'r');
					$this->curlopt[CURLOPT_INFILESIZE] = F::size($this->options['file']);
				}
				break;
			case 'PATCH':
				$this->curlopt[CURLOPT_CUSTOMREQUEST] = 'PATCH';
				$this->curlopt[CURLOPT_POSTFIELDS]    = $this->postfields($this->options['data']);
				break;
			case 'DELETE':
				$this->curlopt[CURLOPT_CUSTOMREQUEST] = 'DELETE';
				$this->curlopt[CURLOPT_POSTFIELDS]    = $this->postfields($this->options['data']);
				break;
			case 'HEAD':
				$this->curlopt[CURLOPT_CUSTOMREQUEST] = 'HEAD';
				$this->curlopt[CURLOPT_POSTFIELDS]    = $this->postfields($this->options['data']);
				$this->curlopt[CURLOPT_NOBODY]        = true;
				break;
		}

		// SSRF protection
		if ($this->options['safe'] === true) {
			$this->guard();
		}

		if ($this->options['test'] === true) {
			return $this;
		}

		// start a curl request
		$this->curl = curl_init();

		if (curl_setopt_array($this->curl, $this->curlopt) === false) {
			throw new Exception(curl_error($this->curl), curl_errno($this->curl));
		}

		$content            = curl_exec($this->curl);
		$this->content      = is_string($content) === true ? $content : null;
		$this->info         = curl_getinfo($this->curl);
		$this->errorCode    = curl_errno($this->curl);
		$this->errorMessage = curl_error($this->curl);

		if ($this->errorCode !== 0) {
			throw new Exception($this->errorMessage, $this->errorCode);
		}

		return $this;
	}

	/**
	 * Static method to send a GET request
	 *
	 * @throws Exception when the curl request failed
	 */
	public static function get(string $url, array $params = []): static
	{
		$options = [
			'method' => 'GET',
			'data'   => [],
			...$params
		];

		$query = http_build_query($options['data']);

		if ($query !== '') {
			$url = match (Url::hasQuery($url)) {
				true    => $url . '&' . $query,
				default => $url . '?' . $query
			};
		}

		// remove the data array from the options
		unset($options['data']);

		return new static($url, $options);
	}

	/**
	 * Rejects the request for the `safe` option if the host is
	 * not ASCII or resolves to a private or reserved address
	 * @since 6.0.0
	 *
	 * @throws InvalidArgumentException when the URL is not allowed
	 */
	protected function guard(): void
	{
		$parts = parse_url($this->options['url']);
		$host  = $parts['host'] ?? '';

		if ($host === '') {
			throw new InvalidArgumentException(
				message: 'The "safe" option can only be used with an absolute URL'
			);
		}

		$host = trim($host, '[]');

		// curl converts a non-ASCII host with its own IDN engine, which
		// can yield a different name than ours
		if (mb_detect_encoding($host, 'ASCII', true) === false) {
			throw new InvalidArgumentException(
				message: 'The non-ASCII URL "' . $this->options['url'] . '" is not allowed in safe mode'
			);
		}

		$host      = Idn::encode($host) ?: $host;
		$addresses = $this->resolveHost($host);

		foreach ($addresses as $address) {
			$public = filter_var(
				$address,
				FILTER_VALIDATE_IP,
				FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
			);

			if ($public === false) {
				throw new InvalidArgumentException(
					message: 'The URL "' . $this->options['url'] . '" is not allowed in safe mode'
				);
			}
		}

		// a redirect target cannot be validated before the request
		$this->curlopt[CURLOPT_FOLLOWLOCATION] = false;

		// an IP address has nothing to pin
		if ($addresses === [$host]) {
			return;
		}

		$scheme = strtolower($parts['scheme'] ?? 'http');
		$port   = $parts['port'] ?? match ($scheme) {
			'https' => 443,
			default => 80
		};

		$this->curlopt[CURLOPT_RESOLVE] = [
			$host . ':' . $port . ':' . implode(',', $addresses)
		];
	}

	/**
	 * Returns all received headers
	 *
	 * @return array<string, string>
	 */
	public function headers(): array
	{
		return $this->headers;
	}

	/**
	 * Returns the request info
	 */
	public function info(): array
	{
		return $this->info;
	}

	/**
	 * Decode the response content
	 *
	 * @param $array Decode as array or object
	 * @psalm-return ($array is true ? array|null : stdClass|null)
	 */
	public function json(bool $array = true): array|stdClass|null
	{
		if ($content = $this->content()) {
			$json = json_decode($content, $array);

			if (
				is_array($json) === true ||
				$json instanceof stdClass === true
			) {
				return $json;
			}
		}

		return null;
	}

	/**
	 * Returns the request method
	 */
	public function method(): string
	{
		return $this->options['method'];
	}

	/**
	 * Returns all options which have been
	 * set for the current request
	 */
	public function options(): array
	{
		return $this->options;
	}

	/**
	 * Internal method to handle post field data
	 */
	protected function postfields(mixed $data)
	{
		if (is_object($data) === true || is_array($data) === true) {
			return http_build_query($data);
		}

		return $data;
	}

	/**
	 * Static method to init this class and send a request
	 *
	 * @throws Exception when the curl request failed
	 */
	public static function request(string $url, array $params = []): static
	{
		return new static($url, $params);
	}

	/**
	 * Resolves a hostname to all of its IPv4 and IPv6 addresses
	 * @since 6.0.0
	 *
	 * @return list<string>
	 * @throws InvalidArgumentException when the host cannot be resolved
	 */
	protected function resolveHost(string $host): array
	{
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return [$host];
		}

		// A records; gethostbynamel() ignores AAAA records
		$addresses = gethostbynamel($host) ?: [];

		foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
			if (isset($record['ipv6']) === true) {
				$addresses[] = $record['ipv6'];
			}
		}

		if ($addresses === []) {
			throw new InvalidArgumentException(
				message: 'The host "' . $host . '" could not be resolved'
			);
		}

		return array_values(array_unique($addresses));
	}

	/**
	 * Returns the request Url
	 */
	public function url(): string
	{
		return $this->options['url'];
	}
}
