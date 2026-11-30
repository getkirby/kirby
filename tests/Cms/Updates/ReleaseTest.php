<?php

namespace Kirby\Cms\Updates;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Release::class)]
class ReleaseTest extends TestCase
{
	public function testFrom(): void
	{
		$release = Release::from([
			'status'         => 'end-of-life',
			'latest'         => '77777.7.7',
			'initialRelease' => '2026-10-05',
			'status-link'    => 'https://getkirby.com/77777-is-eol'
		]);

		$this->assertSame(Phase::EndOfLife, $release->phase());
		$this->assertSame('77777.7.7', $release->latest());
		$this->assertSame(strtotime('2026-10-05'), $release->initialRelease());
		$this->assertSame('https://getkirby.com/77777-is-eol', $release->link());
	}

	public function testFromInvalid(): void
	{
		$release = Release::from([
			'status'         => 1,
			'latest'         => ['77777.7.7'],
			'initialRelease' => 'not a date',
			'status-link'    => false
		]);

		$this->assertNull($release->phase());
		$this->assertNull($release->latest());
		$this->assertNull($release->initialRelease());
		$this->assertNull($release->link());
	}

	public function testFromUnknownPhase(): void
	{
		$release = Release::from(['status' => 'preview']);
		$this->assertNull($release->phase());
	}

	public function testIsEndOfLife(): void
	{
		$this->assertTrue((new Release(phase: Phase::EndOfLife))->isEndOfLife());
		$this->assertFalse((new Release(phase: Phase::SecuritySupport))->isEndOfLife());
		$this->assertFalse((new Release())->isEndOfLife());
	}

	public function testIsLatest(): void
	{
		$this->assertTrue((new Release(phase: Phase::Latest))->isLatest());
		$this->assertFalse((new Release(phase: Phase::ActiveSupport))->isLatest());
	}

	public function testIsUnreleased(): void
	{
		$this->assertTrue((new Release(phase: Phase::Unreleased))->isUnreleased());
		$this->assertFalse((new Release(phase: Phase::Latest))->isUnreleased());
	}
}
