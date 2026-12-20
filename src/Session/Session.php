<?php

namespace Kirby\Session;

use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Exception\NotFoundException;
use Kirby\Toolkit\Str;

/**
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Session
{
	protected Data $data;
	protected bool $destroyed = false;
	protected string $mode;
	protected bool $needsRetransmission = false;
	protected array|null $newSession = null;
	protected ActiveState $state;
	protected Token|null $token = null;
	protected bool $updatingLastActivity = false;
	protected bool $writeMode = false;

	/**
	 * Creates a new Session instance
	 *
	 * @param $sessions Parent sessions object
	 * @param $token Session token or null for a new session
	 * @param $options Optional additional options:
	 *                - `mode`: Token transmission mode (cookie or manual); defaults to `cookie`
	 *                - `startTime`: Time the session starts being valid (date string or timestamp); defaults to `now`
	 *                - `expiryTime`: Time the session expires (date string or timestamp); defaults to `+ 2 hours`
	 *                - `timeout`: Activity timeout in seconds (integer or false for none); defaults to `1800` (half an hour)
	 *                - `renewable`: Should it be possible to extend the expiry date?; defaults to `true`
	 */
	public function __construct(
		protected Sessions $sessions,
		string|null $token,
		array $options
	) {
		$this->mode = $options['mode'] ?? 'cookie';

		// ensure that all changes are committed on script termination
		register_shutdown_function([$this, 'commit']);

		if (is_string($token) === true) {
			// existing session

			// set the token
			$this->token = Token::parse($token);

			// initialize, but only try to write to the session if not read-only
			// (only the case for moved sessions)
			$this->init();

			if ($this->token->isReadonly() === false) {
				$this->autoRenew();
			}

			return;
		}

		// new session ($token = null)
		$now = time();

		// set data based on options
		$start  = static::timeToTimestamp($options['startTime'] ?? $now);
		$expiry = static::timeToTimestamp($options['expiryTime'] ?? '+ 2 hours', $start);

		$this->state = new ActiveState(
			start:     $start,
			expiry:    $expiry,
			duration:  $expiry - $start,
			timeout:   $options['timeout'] ?? 1800,
			activity:  null,
			renewable: $options['renewable'] ?? true,
			data:      []
		);
		$this->data = new Data($this, []);

		// validate persistent data
		if ($now > $this->state->expiry) {
			// session must not already be expired, but the start time may be in the future
			throw new InvalidArgumentException(
				data: [
					'method'   => 'Session::__construct',
					'argument' => '$options[\'expiryTime\']'
				],
				translate: false
			);
		}

		if ($this->state->duration < 0) {
			// expiry time must be after start time
			throw new InvalidArgumentException(
				data: [
					'method'   => 'Session::__construct',
					'argument' => '$options[\'startTime\' & \'expiryTime\']'
				],
				translate: false
			);
		}

		// set activity time if a timeout was requested
		if (is_int($this->state->timeout) === true) {
			$this->state->activity = $now;
		}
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
	 * @see Data::clear()
	 * @since 6.0.0
	 */
	public function clear(): void
	{
		$this->data->clear();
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

		$token = $this->token;

		// collect all data
		if ($this->newSession !== null) {
			// the token has changed
			// we are writing to the old session:
			// it only gets the reference to the new session
			// and a shortened expiry time (30 second grace period)
			$state = new MovedState(
				start:  $this->startTime(),
				expiry: time() + 30,
				next:   $this->newSession[0]
			);

			// include the token key for the new session if we
			// have access to the PHP `sodium` extension;
			// otherwise (if no encryption is possible), the token key
			// is omitted, which makes the new session read-only
			// when accessed through the old session
			if ($crypto = $token->crypto()) {
				// encrypt the new token key with the old token key
				// so that attackers with read access to the session file
				// (e.g. via directory traversal) cannot impersonate the new session
				$state->key = $crypto->encrypt($this->newSession[1]);
			}
		} else {
			$state       = $this->state;
			$state->data = $this->data->get();
		}

		// encode and store the data
		$data = $this->encode($state->toArray(), $token);
		$this->sessions->store()->set($token->expiry, $token->id, $data);
		$this->sessions->store()->unlock($token->expiry, $token->id);
		$this->writeMode = false;
	}

	/**
	 * Returns the session data object
	 * @deprecated 6.1.0 Use `::get()`, `::set()` etc. instead
	 */
	public function data(): Data
	{
		return $this->data;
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
	 * @see Data::decrement()
	 * @since 6.0.0
	 */
	public function decrement(
		string|array $key,
		int $by = 1,
		int|null $min = null
	): void {
		$this->data->decrement($key, $by, $min);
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
	 * @internal
	 */
	public function ensureToken(): void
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
	 * @see Data::get()
	 * @since 6.0.0
	 */
	public function get(string|null $key = null, mixed $default = null): mixed
	{
		return $this->data->get($key, $default);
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
	 * Sets the instance variables from the stored session data
	 * @since 6.1.0
	 */
	protected function hydrate(ActiveState $state): void
	{
		// (re)initialize all instance variables
		$this->state = $state;

		// reload data into existing object to avoid breaking memory references
		if (isset($this->data) === true) {
			$this->data->reload($state->data);
		} else {
			$this->data = new Data($this, $state->data);
		}
	}

	/**
	 * @see Data::increment()
	 * @since 6.0.0
	 */
	public function increment(
		string|array $key,
		int $by = 1,
		int|null $max = null
	): void {
		$this->data->increment($key, $by, $max);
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

		// set a new activity timestamp, but only every few minutes for
		// better performance; don't do this if another call to init()
		// is already doing it to prevent endless loops;
		// also don't do this for read-only sessions
		if (
			is_int($state->timeout) === true &&
			$this->updatingLastActivity === false &&
			$token->key !== null &&
			$now - $state->activity > $state->timeout / 15
		) {
			$this->updatingLastActivity = true;
			$this->prepareForWriting();

			// the remaining init steps have been done
			// by prepareForWriting()
			$this->state->activity      = $now;
			$this->updatingLastActivity = false;
			return;
		}

		$this->hydrate($state);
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
	 * @unstable
	 */
	public function prepareForWriting(): void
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
	}

	/**
	 * @see Data::pull()
	 * @since 6.0.0
	 */
	public function pull(string $key, mixed $default = null): mixed
	{
		return $this->data->pull($key, $default);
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
			$this->newSession = [$token->toString(key: false), $token->key];
			$this->commit();

			// we are now in the context of the new session
			$this->newSession = null;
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
	 * @see Data::remove()
	 * @since 6.0.0
	 */
	public function remove(string|array $key): void
	{
		$this->data->remove($key);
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
	 * @see Data::set()
	 * @since 6.0.0
	 */
	public function set(string|array $key, mixed $value = null): void
	{
		$this->data->set($key, $value);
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
}
