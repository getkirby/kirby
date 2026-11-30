<?php

namespace Kirby\Cms\Updates;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Result::class)]
class ResultTest extends TestCase
{
	public function testStatus(): void
	{
		$result = new Result(Status::Update);
		$this->assertSame(Status::Update, $result->status());
	}

	public function testUrl(): void
	{
		$result = new Result(Status::Update, url: 'https://getkirby.com/releases/5.6.1');
		$this->assertSame('https://getkirby.com/releases/5.6.1', $result->url());
		$this->assertNull((new Result(Status::Error))->url());
	}

	public function testVersion(): void
	{
		$result = new Result(Status::Update, '5.6.1');
		$this->assertSame('5.6.1', $result->version());
		$this->assertNull((new Result(Status::Error))->version());
	}
}
