<?php

namespace Kirby\Session;

class MockSession extends Session
{
	public bool $ensuredToken       = false;
	public bool $preparedForWriting = false;

	public function __construct()
	{
		// do nothing here
	}

	public function ensureToken(): void
	{
		$this->ensuredToken = true;
	}

	public function prepareForWriting(): void
	{
		$this->preparedForWriting = true;
	}
}
