<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Site::class)]
class SitePagesTest extends ModelTestCase
{
	public function testDefaultPageWithChildren(): void
	{
		$site = new Site([
			'children' => [
				['slug' => 'home']
			]
		]);

		$this->assertSame('home', $site->page()->id());
	}

	public function testErrorPage(): void
	{
		$site = new Site([
			'children' => [
				['slug' => 'error']
			]
		]);

		$this->assertSame('error', $site->errorPage()->id());
	}

	public function testHomePage(): void
	{
		$site = new Site([
			'children' => [
				['slug' => 'home']
			]
		]);

		$this->assertSame('home', $site->homePage()->id());
	}

	public function testPage(): void
	{
		$site = new Site([
			'page' => $page = new Page(['slug' => 'test'])
		]);

		$this->assertSame($page, $site->page());
	}

	public function testPages(): void
	{
		$site = new Site([
			'children' => [
				['slug' => 'home'],
				['slug' => 'foo'],
				['slug' => 'bar']
			]
		]);

		$collection = $site->pages();
		$this->assertCount(3, $collection);
	}

	public function testPageWithPathAndChildren(): void
	{
		$site = new Site([
			'children' => [
				['slug' => 'test']
			]
		]);

		$this->assertSame('test', $site->page('test')->id());
	}
}
