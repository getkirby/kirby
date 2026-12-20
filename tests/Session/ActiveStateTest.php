<?php

namespace Kirby\Session;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ActiveState::class)]
class ActiveStateTest extends TestCase
{
	protected function createState(int|false $timeout): ActiveState
	{
		return new ActiveState(
			start:     1000,
			expiry:    9000,
			duration:  8000,
			timeout:   $timeout,
			activity:  $timeout === false ? null : 2000,
			renewable: false,
			data:      ['id' => 'test']
		);
	}

	public function testIsValid(): void
	{
		$state = $this->createState(timeout: 1800);

		$this->assertFalse($state->isValid(999));
		$this->assertTrue($state->isValid(3800));
		$this->assertFalse($state->isValid(3801));

		$state = $this->createState(timeout: false);

		$this->assertTrue($state->isValid(9000));
		$this->assertFalse($state->isValid(9001));
	}

	public function testToArray(): void
	{
		$data = [
			'startTime'    => 1000,
			'expiryTime'   => 9000,
			'duration'     => 8000,
			'timeout'      => 1800,
			'lastActivity' => 2000,
			'renewable'    => false,
			'data'         => ['id' => 'test']
		];

		$this->assertSame($data, $this->createState(timeout: 1800)->toArray());
		$this->assertSame($data, State::from($data)->toArray());
	}
}
