<?php

namespace Kirby\Session;

/**
 * Session record as written to the session store
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     6.1.0
 * @internal
 */
abstract class State
{
	public function __construct(
		public int $start,
		public int $expiry
	) {
	}

	/**
	 * Creates the matching state from a decoded record
	 */
	public static function from(array $data): ActiveState|MovedState
	{
		if (isset($data['newSession']) === true) {
			return new MovedState(
				start:  $data['startTime'],
				expiry: $data['expiryTime'],
				next:   $data['newSession'],
				key:    $data['newSessionKey'] ?? null
			);
		}

		return new ActiveState(
			start:     $data['startTime'],
			expiry:    $data['expiryTime'],
			duration:  $data['duration'],
			timeout:   $data['timeout'],
			activity:  $data['lastActivity'],
			renewable: $data['renewable'],
			data:      $data['data']
		);
	}

	/**
	 * Checks if the session is valid at the given time
	 */
	public function isValid(int $now): bool
	{
		return $now >= $this->start && $now <= $this->expiry;
	}

	/**
	 * Returns the record to write to the session store
	 *
	 * @return array<string, mixed>
	 */
	abstract public function toArray(): array;
}
