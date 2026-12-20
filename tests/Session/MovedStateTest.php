<?php

namespace Kirby\Session;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(MovedState::class)]
class MovedStateTest extends TestCase
{
	public function testToArray(): void
	{
		$state = new MovedState(
			start:  1000,
			expiry: 3000,
			next:   '9999999999.next',
			key:    'encrypted'
		);

		$this->assertSame([
			'startTime'     => 1000,
			'expiryTime'    => 3000,
			'newSession'    => '9999999999.next',
			'newSessionKey' => 'encrypted'
		], $state->toArray());

		// the key is omitted if there is none
		$state->key = null;

		$this->assertSame([
			'startTime'  => 1000,
			'expiryTime' => 3000,
			'newSession' => '9999999999.next'
		], $state->toArray());
	}
}
