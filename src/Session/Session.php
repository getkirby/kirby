<?php

namespace Kirby\Session;

use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Exception\NotFoundException;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;

/**
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Session
{
	protected bool $destroyed = false;
	protected bool $needsRetransmission = false;
	protected ActiveState $state;
	protected Token|null $token = null;
	protected bool $writeMode = false;

	/**
	 * Use `::create()` or `::load()` to get an instance
	 *
	 * @param $sessions Parent sessions object
	 * @param $mode Token transmission mode (cookie or manual)
	 */
	protected function __construct(
		protected Sessions $sessions,
		protected string $mode
	) {
		// ensure that all changes are committed on script termination
		register_shutdown_function([$this, 'commit']);
	}

	/**
	 * Ensures that all pending changes are written
	 * to disk before the object is destructed
	 *
	 * @return void
	 */
	public function __destruct()
	{
		$this->commit();
	}

	/**
	 * Alters one or multiple numeric session values by a specified amount
	 *
	 * @param $key The key to adjust or an array with multiple keys
	 * @param $by Adjustment amount
	 * @param $bound Maximum (when incrementing) or minimum (when decrementing); skipped if null
	 * @since 7.0.0
	 */
	protected function adjust(
		string|array $key,
		int $by = 1,
		int|null $bound = null
	): void {
		// if array passed, call method recursively
		if (is_array($key) === true) {
			foreach ($key as $k) {
				$this->adjust($k, $by, $bound);
			}

			return;
		}

		// make sure we have the correct values before getting
		$this->prepareForWriting();

		$value = $this->get($key, 0);

		if (is_int($value) === false) {
			$kind = $by > 0 ? 'increment' : 'decrement';

			throw new LogicException(
				key: 'session.data.' . $kind . '.nonInt',
				data: ['key' => $key],
				fallback: 'Session value "' . $key . '" is not an integer and cannot be ' . $kind . 'ed',
				translate: false
			);
		}

		// adjust the value, but ensure the $bound constraint;
		// don't change a value that's already beyond the bound
		$value = match (true) {
			$bound === null => $value + $by,
			$by > 0         => max($value, min($value + $by, $bound)),
			default         => min($value, max($value + $by, $bound))
		};

		$this->set($key, $value);
	}

	/**
	 * Ensures that the caller-facing amount for
	 * increment/decrement is not negative
	 * @since 7.0.0
	 */
	protected function assertNotNegative(int $by, string $method): void
	{
		if ($by < 0) {
			throw new InvalidArgumentException(
				data: ['method' => $method, 'argument' => '$by'],
				translate: false
			);
		}
	}

	/**
	 * Automatically renews the session if possible and necessary
	 */
	protected function autoRenew(): void
	{
		// check if the session needs renewal at all
		if ($this->needsRenewal() !== true) {
			return;
		}

		// re-load the session and check again to make sure that no other thread
		// already renewed the session in the meantime
		$this->prepareForWriting();

		if ($this->needsRenewal() === true) {
			$this->renew();
		}
	}

	/**
	 * Clears all session data
	 * @since 6.0.0
	 */
	public function clear(): void
	{
		$this->prepareForWriting();
		$this->state->data = [];
	}

	/**
	 * Writes all changes to the session to the session store
	 */
	public function commit(): void
	{
		// nothing to do if nothing changed or the session
		// has been just created or destroyed
		if (
			$this->writeMode !== true ||
			$this->token === null ||
			$this->destroyed === true
		) {
			return;
		}

		$this->write($this->token, $this->state);
		$this->writeMode = false;
	}

	/**
	 * Creates a new session
	 *
	 * @param $sessions Parent sessions object
	 * @param $mode Token transmission mode (`cookie` or `manual`)
	 * @param $start When the session becomes valid (timestamp or date string)
	 * @param $expiry When the session expires (timestamp or date string relative to `$start`)
	 * @param $timeout Activity timeout in seconds, `false` for none
	 * @param $renewable Whether the expiry time can be extended
	 * @since 7.0.0
	 * @internal Use `Sessions::create()` instead
	 */
	public static function create(
		Sessions $sessions,
		string $mode,
		int|string $start,
		int|string $expiry,
		int|false $timeout,
		bool $renewable
	): static {
		$now    = time();
		$start  = static::timeToTimestamp($start, $now);
		$expiry = static::timeToTimestamp($expiry, $start);

		// validate persistent data
		if ($now > $expiry) {
			// session must not already be expired, but the start time may be in the future
			throw new InvalidArgumentException(
				data: [
					'method'   => 'Session::create',
					'argument' => '$expiry'
				],
				translate: false
			);
		}

		if ($expiry < $start) {
			// expiry time must be after start time
			throw new InvalidArgumentException(
				data: [
					'method'   => 'Session::create',
					'argument' => '$start & $expiry'
				],
				translate: false
			);
		}

		if (is_int($timeout) === true && $timeout < 1) {
			// timeout must be at least 1 second
			throw new InvalidArgumentException(
				data: [
					'method'   => 'Session::create',
					'argument' => '$timeout'
				],
				translate: false
			);
		}

		$session = new static($sessions, $mode);
		$session->state = new ActiveState(
			start:     $start,
			expiry:    $expiry,
			duration:  $expiry - $start,
			timeout:   $timeout,
			// set activity time if a timeout was requested
			activity:  is_int($timeout) === true ? $now : null,
			renewable: $renewable,
			data:      []
		);

		return $session;
	}

	/**
	 * Decodes a raw session string read from the store:
	 * verifies its HMAC and unserializes the payload
	 *
	 * @since 6.1.0
	 */
	protected function decode(string $data, Token $token): array
	{
		$hmac = Str::before($data, "\n");
		$data = trim(Str::after($data, "\n"));

		// verify HMAC
		// skip if we don't have the key (only the case for moved sessions)
		if (
			$token->key !== null &&
			hash_equals($this->hmac($data, $token), $hmac) !== true
		) {
			$this->throwInvalid();
		}

		// decode the serialized data
		$data = @unserialize($data, ['allowed_classes' => false]);

		if ($data === false) {
			$this->throwInvalid();
		}

		return $data;
	}

	/**
	 * Decrements one or multiple session values by a specified amount
	 *
	 * @param $key The key to decrement or an array with multiple keys
	 * @param $by Amount to decrement by
	 * @param $min Minimum amount (value is not decremented further)
	 * @since 6.0.0
	 */
	public function decrement(
		string|array $key,
		int $by = 1,
		int|null $min = null
	): void {
		$this->assertNotNegative($by, 'Session::decrement');
		$this->adjust($key, $by * -1, $min);
	}

	/**
	 * Entirely destroys the session
	 */
	public function destroy(): void
	{
		// no need to destroy new or destroyed sessions
		if ($this->token === null || $this->destroyed === true) {
			return;
		}

		$token = $this->token;

		// remove session file
		$this->sessions->store()->destroy($token->expiry, $token->id);
		$this->destroyed           = true;
		$this->writeMode           = false;
		$this->needsRetransmission = false;

		// remove cookie
		if ($this->mode === 'cookie') {
			$this->sessions->cookie()->remove();
		}
	}

	/**
	 * Gets or sets the session duration (in seconds).
	 * Setting the duration also updates the expiry time
	 * and regenerates the session token.
	 */
	public function duration(int|null $duration = null): int
	{
		if ($duration !== null) {
			// verify that the duration is at least 1 second
			if ($duration < 1) {
				throw new InvalidArgumentException(
					data: [
						'method'   => 'Session::duration',
						'argument' => '$duration'
					],
					translate: false
				);
			}

			$this->prepareForWriting();
			$this->state->duration = $duration;
			$this->state->expiry   = time() + $duration;
			$this->regenerateTokenIfNotNew();
		}

		return $this->state->duration;
	}

	/**
	 * Serializes the session data and prepends its HMAC,
	 * ready to be written to the store
	 *
	 * @since 6.1.0
	 */
	protected function encode(array $data, Token $token): string
	{
		$data = serialize($data);
		return $this->hmac($data, $token) . "\n" . $data;
	}

	/**
	 * Initially generates the token for new sessions
	 */
	protected function ensureToken(): void
	{
		if ($this->token === null) {
			$this->regenerateToken();
		}
	}

	/**
	 * Gets or sets the session expiry timestamp.
	 * Setting the expiry time also updates the duration and
	 * regenerates the session token.
	 *
	 * @param $expiryTime Optional new expiry timestamp or time string to set
	 */
	public function expiryTime(string|int|null $expiryTime = null): int
	{
		if ($expiryTime !== null) {
			// convert to a timestamp
			$expiryTime = static::timeToTimestamp($expiryTime);
			$now        = time();

			// verify that the expiry time is not in the past
			if ($expiryTime <= $now) {
				throw new InvalidArgumentException(
					data: [
						'method'   => 'Session::expiryTime',
						'argument' => '$expiryTime'
					],
					translate: false
				);
			}

			$this->prepareForWriting();
			$this->state->expiry   = $expiryTime;
			$this->state->duration = $expiryTime - $now;
			$this->regenerateTokenIfNotNew();
		}

		return $this->state->expiry;
	}

	/**
	 * Loads the new session a moved session points to
	 * @since 6.1.0
	 */
	protected function follow(MovedState $state): void
	{
		// decrypt the token key if provided and we have access to
		// the PHP `sodium` extension for decryption
		if (
			$state->key !== null &&
			$crypto = $this->token->crypto()
		) {
			$tokenKey = $crypto->decrypt($state->key);

			$this->token = Token::parse($state->next . '.' . $tokenKey);
			$this->init();
			return;
		}

		// otherwise initialize without the token key (read-only mode)
		$this->token = Token::parse($state->next, key: false);
		$this->init();
	}

	/**
	 * Returns one or all session values by key
	 *
	 * @param $key The key to get or null for the entire data array
	 * @param $default Optional default value to return if the key is not defined
	 * @since 6.0.0
	 */
	public function get(string|null $key = null, mixed $default = null): mixed
	{
		if ($key === null) {
			return $this->state->data;
		}

		return $this->state->data[$key] ?? $default;
	}

	/**
	 * Computes the HMAC for the given serialized session data
	 *
	 * @since 6.1.0
	 */
	protected function hmac(string $data, Token $token): string
	{
		return hash_hmac('sha256', $data, $token->key);
	}

	/**
	 * Increments one or multiple session values by a specified amount
	 *
	 * @param $key The key to increment or an array with multiple keys
	 * @param $by Amount to increment by
	 * @param $max Maximum amount (value is not incremented further)
	 * @since 6.0.0
	 */
	public function increment(
		string|array $key,
		int $by = 1,
		int|null $max = null
	): void {
		$this->assertNotNegative($by, 'Session::increment');
		$this->adjust($key, $by, $max);
	}

	/**
	 * Loads the session data from the session store
	 */
	protected function init(): void
	{
		// sessions that are new, written to or that have been destroyed should never be initialized
		if (
			$this->token === null ||
			$this->writeMode === true ||
			$this->destroyed === true
		) {
			// unexpected error that shouldn't occur
			throw new Exception(translate: false); // @codeCoverageIgnore
		}

		$token = $this->token;

		// make sure that the session exists
		if ($this->sessions->store()->exists($token->expiry, $token->id) !== true) {
			throw new NotFoundException(
				key: 'session.notFound',
				data: ['token' => $this->token()],
				fallback: 'Session "' . $this->token() . '" does not exist',
				translate: false,
				httpCode: 404
			);
		}

		// get and decode the session data from the store
		$data = $this->sessions->store()->get(
			$token->expiry,
			$token->id
		);
		$state = State::from($this->decode($data, $token));

		// verify start, expiry and activity time
		$now = time();

		if ($state->isValid($now) === false) {
			$this->throwInvalid();
		}

		// follow to the new session if there is one
		if ($state instanceof MovedState) {
			$this->follow($state);
			return;
		}

		// (re)initialize all instance variables
		$this->state = $state;
	}

	/**
	 * Loads an existing session
	 *
	 * @param $sessions Parent sessions object
	 * @param $token Session token
	 * @param $mode Token transmission mode (cookie or manual)
	 * @since 7.0.0
	 * @internal Use `Sessions::find()` instead
	 */
	public static function load(
		Sessions $sessions,
		string $token,
		string $mode
	): static {
		$session = new static($sessions, $mode);

		// set the token
		$session->token = Token::parse($token);

		// initialize, but only try to write to the session if not read-only
		// (only the case for moved sessions)
		$session->init();

		if ($session->token->isReadonly() === false) {
			$session->touch();
			$session->autoRenew();
		}

		return $session;
	}

	/**
	 * Gets or sets the transmission mode.
	 * Setting only works for new sessions
	 * that haven't been transmitted yet.
	 */
	public function mode(string|null $mode = null): string
	{
		if ($mode === null) {
			return $this->mode;
		}

		// only allow this if this is a new session, otherwise the change
		// might not be applied correctly to the current request
		if ($this->token() !== null) {
			throw new InvalidArgumentException(
				data: ['method' => 'Session::mode', 'argument' => '$mode'],
				translate: false
			);
		}

		return $this->mode = $mode;
	}

	/**
	 * Checks if the session can be renewed and if the last renewal
	 * was more than half a session duration ago
	 */
	protected function needsRenewal(): bool
	{
		return
			$this->renewable() === true &&
			$this->expiryTime() - time() < $this->duration() / 2;
	}

	/**
	 * Returns whether the session token needs to be retransmitted
	 * to the client. Only relevant in header and manual modes.
	 */
	public function needsRetransmission(): bool
	{
		return $this->needsRetransmission;
	}

	/**
	 * Puts the session into write mode by acquiring a lock
	 * and reloading the data
	 */
	protected function prepareForWriting(): void
	{
		// verify that we need to get into write mode:
		// - new sessions are only written to if the token has explicitly been ensured
		//   using $session->ensureToken() -> lazy session creation
		// - destroyed sessions are never written to
		// - no need to lock and re-init if we are already in write mode
		if (
			$this->token === null ||
			$this->destroyed === true ||
			$this->writeMode === true
		) {
			return;
		}

		$token = $this->token;

		// don't allow writing for read-only sessions
		// (only the case for moved sessions when the PHP `sodium` extension is not available)
		if ($token->key === null) {
			throw new LogicException(
				key: 'session.readonly',
				data: ['token' => $this->token()],
				fallback: 'Session "' . $this->token() . '" is currently read-only because it was accessed via an old session token',
				translate: false
			);
		}

		$this->sessions->store()->lock($token->expiry, $token->id);
		$this->init();

		// another request moved the session while we waited for the lock;
		// init() followed it, so the lock needs to follow as well
		if ($this->token !== $token) {
			$this->sessions->store()->unlock($token->expiry, $token->id);
			$this->prepareForWriting();
			return;
		}

		$this->writeMode = true;

		// writing counts as activity as well
		$this->touch();
	}

	/**
	 * Retrieves a value and removes it afterwards
	 *
	 * @param $key The key to get
	 * @param $default Optional default value to return if the key is not defined
	 * @since 6.0.0
	 */
	public function pull(string $key, mixed $default = null): mixed
	{
		// make sure we have the correct value before getting
		// we do this here (but not in get) as we need to write anyway
		$this->prepareForWriting();

		$value = $this->get($key, $default);
		$this->remove($key);

		return $value;
	}

	/**
	 * Regenerates the session token.
	 * The old token will keep its validity for a 30 second grace period.
	 */
	public function regenerateToken(): void
	{
		// don't do anything for destroyed sessions
		if ($this->destroyed === true) {
			return;
		}

		$this->prepareForWriting();

		// generate a new token
		$token = Token::generate($this->sessions->store(), $this->state->expiry);

		// mark the old session as moved if there is one
		if ($this->token !== null) {
			// it only gets the reference to the new session
			// and a shortened expiry time (30 second grace period)
			$state = new MovedState(
				start:  $this->startTime(),
				expiry: time() + 30,
				next:   $token->toString(key: false),

				// encrypt the new token key with the old token key
				// so that attackers with read access to the session file
				// (e.g. via directory traversal) cannot impersonate the new session;
				// without the PHP `sodium` extension, the token key is omitted,
				// which makes the new session read-only when accessed
				// through the old session
				key: $this->token->crypto()?->encrypt($token->key)
			);

			$this->write($this->token, $state);
		}

		// set the new token
		$this->token = $token;

		// the new session needs to be written for the first time
		$this->writeMode = true;

		// (re)transmit session token
		if ($this->mode === 'cookie') {
			$this->sessions->cookie()->set($this->token(), $token->expiry);
		} else {
			$this->needsRetransmission = true;
		}

		// update the session in the Sessions instance's cache
		$this->sessions->update($this);
	}

	/**
	 * Regenerate session token, but only if there is already one
	 */
	protected function regenerateTokenIfNotNew(): void
	{
		if ($this->token !== null) {
			$this->regenerateToken();
		}
	}

	/**
	 * Removes one or multiple session values by key
	 *
	 * @param $key The key to remove or an array with multiple keys
	 * @since 6.0.0
	 */
	public function remove(string|array $key): void
	{
		$this->prepareForWriting();

		foreach (A::wrap($key) as $k) {
			unset($this->state->data[$k]);
		}
	}

	/**
	 * Renews the session with the same session duration
	 * Renewing also regenerates the session token
	 */
	public function renew(): void
	{
		if ($this->renewable() !== true) {
			throw new LogicException(
				key: 'session.notRenewable',
				fallback: 'Cannot renew a session that is not renewable, call $session->renewable(true) first',
				translate: false,
			);
		}

		$this->prepareForWriting();
		$this->state->expiry = time() + $this->duration();
		$this->regenerateTokenIfNotNew();
	}

	/**
	 * Gets or sets the renewable flag.
	 * Automatically renews the session if renewing gets enabled
	 */
	public function renewable(bool|null $renewable = null): bool
	{
		if ($renewable !== null) {
			$this->prepareForWriting();
			$this->state->renewable = $renewable;
			$this->autoRenew();
		}

		return $this->state->renewable;
	}

	/**
	 * Sets one or multiple session values by key
	 *
	 * @param $key The key to define or a key-value array with multiple values
	 * @param $value The value for the passed key (only if one $key is passed)
	 * @since 6.0.0
	 */
	public function set(string|array $key, mixed $value = null): void
	{
		$this->ensureToken();
		$this->prepareForWriting();

		if (is_string($key) === true) {
			$this->state->data[$key] = $value;
		} else {
			$this->state->data = array_replace($this->state->data, $key);
		}
	}

	/**
	 * Gets the session start timestamp
	 */
	public function startTime(): int
	{
		return $this->state->start;
	}

	/**
	 * Throws an exception for an invalid session
	 * @since 6.0.0
	 *
	 * @throws LogicException
	 */
	protected function throwInvalid(): never
	{
		throw new LogicException(
			key: 'session.invalid',
			data: ['token' => $this->token()],
			fallback: 'Session "' . $this->token() . '" is invalid',
			translate: false,
			httpCode: 500
		);
	}

	/**
	 * Gets or sets the session timeout
	 * (in seconds or false for "no timeout").
	 */
	public function timeout(int|false|null $timeout = null): int|false
	{
		if ($timeout !== null) {
			// verify that the timeout is at least 1 second
			if (is_int($timeout) === true && $timeout < 1) {
				throw new InvalidArgumentException(
					data: [
						'method'   => 'Session::timeout',
						'argument' => '$timeout'
					],
					translate: false
				);
			}

			$this->prepareForWriting();
			$this->state->timeout  = $timeout;
			$this->state->activity = is_int($timeout) ? time() : null;
		}

		return $this->state->timeout;
	}

	/**
	 * Ensures and normalizes the given value as a valid timestamp
	 *
	 * @param $time Timestamp or date string (must be supported by `strtotime()`)
	 * @param $now Timestamp to use as a base for the calculation of relative dates
	 */
	protected static function timeToTimestamp(
		string|int $time,
		int|null $now = null
	): int {
		// default to current time as $now
		$now ??= time();

		// convert date strings to a timestamp first
		if (is_string($time) === true) {
			$timestamp = strtotime($time, $now);

			if ($timestamp === false) {
				throw new InvalidArgumentException(
					message: 'Invalid time string: ' . $time
				);
			}

			return $timestamp;
		}

		return $time;
	}

	/**
	 * Gets the session token or null
	 * if the session doesn't have a token yet
	 */
	public function token(): string|null
	{
		return $this->token?->toString();
	}

	/**
	 * Sets a new activity timestamp, but only
	 * every few minutes for better performance
	 * @since 7.0.0
	 */
	protected function touch(): void
	{
		$now     = time();
		$timeout = $this->state->timeout;

		if (
			is_int($timeout) === true &&
			$now - $this->state->activity > $timeout / 15
		) {
			$this->prepareForWriting();
			$this->state->activity = $now;
		}
	}

	/**
	 * Encodes the state and writes it to the session store
	 * @since 7.0.0
	 */
	protected function write(Token $token, State $state): void
	{
		// encode and store the data
		$data = $this->encode($state->toArray(), $token);
		$this->sessions->store()->set($token->expiry, $token->id, $data);
		$this->sessions->store()->unlock($token->expiry, $token->id);
	}
}
