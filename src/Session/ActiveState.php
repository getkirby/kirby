<?php

namespace Kirby\Session;

/**
 * Stored state of an active session
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     6.1.0
 * @internal
 */
class ActiveState extends State
{
	public function __construct(
		int $start,
		int $expiry,
		public int $duration,
		public int|false $timeout,
		public int|null $activity,
		public bool $renewable,
		public array $data
	) {
		parent::__construct($start, $expiry);
	}

	/**
	 * Checks if the session is valid at the given time,
	 * including its activity timeout
	 */
	public function isValid(int $now): bool
	{
		if (parent::isValid($now) === false) {
			return false;
		}

		return
			is_int($this->timeout) === false ||
			$now - $this->activity <= $this->timeout;
	}

	public function toArray(): array
	{
		return [
			'startTime'    => $this->start,
			'expiryTime'   => $this->expiry,
			'duration'     => $this->duration,
			'timeout'      => $this->timeout,
			'lastActivity' => $this->activity,
			'renewable'    => $this->renewable,
			'data'         => $this->data
		];
	}
}
