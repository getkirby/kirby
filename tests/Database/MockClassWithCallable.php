<?php

namespace Kirby\Database;

class MockClassWithCallable
{
	public function __construct(
		public string $fname,
		public string $lname
	) {
	}

	public static function fromDb(array $row, $key = null): MockClassWithCallable
	{
		return new MockClassWithCallable($row['fname'], $row['lname']);
	}

	public function name(): string
	{
		return $this->fname . ' ' . $this->lname;
	}
}
