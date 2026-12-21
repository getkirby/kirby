<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;
use TypeError;

#[CoversClass(Site::class)]
class SiteChildrenTest extends ModelTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.SiteChildren';

	public function testChildren(): void
	{
		$site = new Site([
			'children' => [
				[
					'slug' => 'foo',
					'template' => 'article'
				]
			]
		]);
		$this->assertInstanceOf(Pages::class, $site->children());
		$this->assertCount(1, $site->children());
		$this->assertSame('foo', $site->children()->first()->slug());
	}

	public function testChildrenDefault(): void
	{
		$site = new Site();
		$this->assertInstanceOf(Pages::class, $site->children());
		$this->assertCount(0, $site->children());
	}

	public function testChildrenInvalid(): void
	{
		$this->expectException(TypeError::class);
		new Site(['children' => 'children']);
	}

	public function testCreateChild(): void
	{
		$site = new Site();
		$page = $site->createChild([
			'slug'     => 'test',
			'template' => 'test',
		]);

		$this->assertSame('test', $page->slug());
		$this->assertSame('test', $page->intendedTemplate()->name());
	}

	public function testFindPageOrDraft(): void
	{
		$site = new Site([
			'children' => [
				[
					'slug'   => 'a',
					'drafts' => [
						[
							'slug'     => 'b',
							'children' => [['slug' => 'c']],
							'drafts'   => [['slug' => 'd']]
						]
					]
				]
			],
			'drafts' => [
				[
					'slug'     => 'e',
					'children' => [['slug' => 'f']],
					'drafts'   => [['slug' => 'g']]
				]
			]
		]);

		$this->assertSame('a', $site->findPageOrDraft('a')?->id());
		$this->assertSame('a/b', $site->findPageOrDraft('a/b')?->id());
		$this->assertSame('a/b/c', $site->findPageOrDraft('a/b/c')?->id());
		$this->assertSame('a/b/d', $site->findPageOrDraft('a/b/d')?->id());
		$this->assertSame('e', $site->findPageOrDraft('e')?->id());
		$this->assertSame('e', $site->findPageOrDraft('/e/')?->id());
		$this->assertSame('e/f', $site->findPageOrDraft('e/f')?->id());
		$this->assertSame('e/g', $site->findPageOrDraft('e/g')?->id());
		$this->assertNull($site->findPageOrDraft('a/x'));
		$this->assertNull($site->findPageOrDraft('x/c'));
	}
}
