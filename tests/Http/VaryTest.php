<?php

namespace Kirby\Http;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Vary::class)]
class VaryTest extends TestCase
{
	public function testJoin(): void
	{
		$this->assertNull(Vary::join());
		$this->assertNull(Vary::join(null, '', ' , ', []));
		$this->assertSame('Accept', Vary::join('Accept'));
		$this->assertSame(
			'Cookie, Origin, Accept',
			Vary::join('Cookie, Origin', null, ['Accept', 'cookie'])
		);
		$this->assertSame('*', Vary::join('Accept', '*'));
	}

	public function testMerge(): void
	{
		$this->assertSame([], Vary::merge());
		$this->assertSame([], Vary::merge(null, '', ' , ', []));
		$this->assertSame(['Accept'], Vary::merge('Accept'));

		// merges multiple and comma-separated values
		$this->assertSame(
			['Cookie', 'Origin', 'Accept', 'Accept-Language'],
			Vary::merge('Cookie, Origin', null, ['Accept', 'Accept-Language'])
		);

		// removes duplicates case-insensitively (first spelling wins)
		$this->assertSame(
			['Accept', 'origin'],
			Vary::merge(' Accept ,origin', 'accept, Origin', ['ACCEPT'])
		);

		// a wildcard already varies by everything
		$this->assertSame(['*'], Vary::merge('Accept', '*', 'Origin'));
	}

	public function testPull(): void
	{
		$headers = [
			'Cache-Control' => 'private',
			'Vary'          => 'Accept, Cookie',
			'vary'          => 'cookie, Origin',
			'VARY'          => 'Accept-Language'
		];

		$this->assertSame(
			['Accept', 'Cookie', 'Origin', 'Accept-Language'],
			Vary::pull($headers)
		);
		$this->assertSame(['Cache-Control' => 'private'], $headers);

		// without any Vary header
		$this->assertSame([], Vary::pull($headers));
		$this->assertSame(['Cache-Control' => 'private'], $headers);
	}

	public function testRemove(): void
	{
		$this->assertSame(
			['Cookie', 'Origin'],
			Vary::remove(['Accept', 'Cookie', 'Origin'], ['accept'])
		);

		$this->assertSame(
			[],
			Vary::remove(['Accept', 'Cookie'], ['ACCEPT', 'cookie'])
		);

		$this->assertSame(
			['Accept'],
			Vary::remove(['Accept'], [])
		);
	}
}
