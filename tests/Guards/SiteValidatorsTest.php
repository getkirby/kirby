<?php

namespace Kirby\Guards;

use Kirby\Cms\Site;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SiteValidators::class)]
class SiteValidatorsTest extends TestCase
{
	public function testEnsureChangeTitle(): void
	{
		$validators = $this->validators(new Site());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.site.changeTitle.empty');

		$validators->ensure('changeTitle', '');
	}

	public function testTitle(): void
	{
		$validators = $this->validators(new Site());

		$this->assertNull($validators->validateTitle('Test'));
	}

	public function testTitleWithEmptyTitle(): void
	{
		$validators = $this->validators(new Site());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.site.changeTitle.empty');

		$validators->validateTitle('');
	}

	protected function validators(Site $site): SiteValidators
	{
		return new SiteValidators(
			model: $site,
			user: $this->createUser()
		);
	}
}
