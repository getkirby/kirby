<?php

namespace Kirby\Session;

class MockSession extends Session
{
	public bool $locked           = false;
	public bool $regeneratedToken = false;

	public function __construct(array $data = [])
	{
		$this->state = new ActiveState(
			start:     0,
			expiry:    9999999999,
			duration:  9999999999,
			timeout:   false,
			activity:  null,
			renewable: false,
			data:      $data
		);
	}

	protected function lock(): void
	{
		$this->locked = true;
	}

	public function regenerateToken(): void
	{
		$this->regeneratedToken = true;
	}
}
