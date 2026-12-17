<?php

namespace Kirby\Cms\Updates;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Status::class)]
class StatusTest extends TestCase
{
	public function testIcon(): void
	{
		$this->assertSame('question', Status::Error->icon());
		$this->assertSame('check', Status::NotVulnerable->icon());
		$this->assertSame('alert', Status::SecurityUpdate->icon());
		$this->assertSame('alert', Status::SecurityUpgrade->icon());
		$this->assertSame('question', Status::Unreleased->icon());
		$this->assertSame('info', Status::Update->icon());
		$this->assertSame('info', Status::Upgrade->icon());
		$this->assertSame('check', Status::UpToDate->icon());
	}

	public function testLabel(): void
	{
		$this->assertSame('Could not check for updates', Status::Error->label());
		$this->assertSame('Free update 88888.8.8 available', Status::Update->label('88888.8.8'));
		$this->assertSame('Upgrade ? available', Status::Upgrade->label());
	}

	public function testTheme(): void
	{
		$this->assertSame('passive', Status::Error->theme());
		$this->assertSame('positive', Status::NotVulnerable->theme());
		$this->assertSame('negative', Status::SecurityUpdate->theme());
		$this->assertSame('negative', Status::SecurityUpgrade->theme());
		$this->assertSame('passive', Status::Unreleased->theme());
		$this->assertSame('info', Status::Update->theme());
		$this->assertSame('info', Status::Upgrade->theme());
		$this->assertSame('positive', Status::UpToDate->theme());
	}
}
