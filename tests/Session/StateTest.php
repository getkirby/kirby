<?php

namespace Kirby\Session;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(State::class)]
class StateTest extends TestCase
{
	public function testFromActive(): void
	{
		$state = State::from([
			'startTime'    => 1000,
			'expiryTime'   => 3000,
			'duration'     => 2000,
			'timeout'      => 1800,
			'lastActivity' => 1500,
			'renewable'    => true,
			'data'         => ['id' => 'test']
		]);

		$this->assertInstanceOf(ActiveState::class, $state);
		$this->assertSame(1000, $state->start);
		$this->assertSame(3000, $state->expiry);
		$this->assertSame(2000, $state->duration);
		$this->assertSame(1800, $state->timeout);
		$this->assertSame(1500, $state->activity);
		$this->assertTrue($state->renewable);
		$this->assertSame(['id' => 'test'], $state->data);
	}

	public function testFromMoved(): void
	{
		$state = State::from([
			'startTime'     => 1000,
			'expiryTime'    => 3000,
			'newSession'    => '9999999999.next',
			'newSessionKey' => 'encrypted'
		]);

		$this->assertInstanceOf(MovedState::class, $state);
		$this->assertSame(1000, $state->start);
		$this->assertSame(3000, $state->expiry);
		$this->assertSame('9999999999.next', $state->next);
		$this->assertSame('encrypted', $state->key);

		// without the `sodium` extension, the key is not stored
		$state = State::from([
			'startTime'  => 1000,
			'expiryTime' => 3000,
			'newSession' => '9999999999.next'
		]);

		$this->assertInstanceOf(MovedState::class, $state);
		$this->assertNull($state->key);
	}

	public function testIsValid(): void
	{
		$state = new MovedState(start: 1000, expiry: 3000, next: '9999999999.next');

		$this->assertFalse($state->isValid(999));
		$this->assertTrue($state->isValid(1000));
		$this->assertTrue($state->isValid(3000));
		$this->assertFalse($state->isValid(3001));
	}
}
