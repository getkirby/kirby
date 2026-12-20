<?php

namespace Kirby\Session;

/**
 * Stored state of a session whose token was regenerated;
 * points to the new token during a short grace period
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 * @internal
 */
class MovedState extends State
{
	/**
	 * @param $next New token without its key
	 * @param $key Key of the new token, encrypted with the old one
	 */
	public function __construct(
		int $start,
		int $expiry,
		public string $next,
		public string|null $key = null
	) {
		parent::__construct($start, $expiry);
	}

	public function toArray(): array
	{
		$data = [
			'startTime'  => $this->start,
			'expiryTime' => $this->expiry,
			'newSession' => $this->next
		];

		if ($this->key !== null) {
			$data['newSessionKey'] = $this->key;
		}

		return $data;
	}
}
