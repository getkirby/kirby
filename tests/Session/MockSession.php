<?php

namespace Kirby\Session;

class MockSession extends Session
{
	public bool $ensuredToken       = false;
	public bool $preparedForWriting = false;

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

	protected function ensureToken(): void
	{
		$this->ensuredToken = true;
	}

	protected function prepareForWriting(): void
	{
		$this->preparedForWriting = true;
	}
}
