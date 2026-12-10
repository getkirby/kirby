<?php

namespace Kirby\Cms;

use Kirby\Data\Data;
use PHPUnit\Framework\Attributes\CoversClass;

class PageStatusWithContentTestModel extends Page
{
	public function isDraft(): bool
	{
		return $this->content()->get('status')->value() === 'draft';
	}
}

#[CoversClass(Page::class)]
class PageStatusTest extends ModelTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.PageStatus';

	public function testIsDraft(): void
	{
		$page = new Page([
			'slug' => 'test',
		]);

		$this->assertFalse($page->isDraft());

		$page = new Page([
			'slug' => 'test',
			'num'  => 1
		]);

		$this->assertFalse($page->isDraft(), 'The number should not affect the draft status');

		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true
		]);

		$this->assertTrue($page->isDraft());
	}

	public function testIsDraftWithStatusFromContent(): void
	{
		Data::write(
			file: static::TMP . '/content/a/default.txt',
			data: ['status' => 'draft']
		);

		Data::write(
			file: static::TMP . '/content/b/default.txt',
			data: ['status' => 'listed']
		);

		// the custom status must not have an effect on the location on disk
		$page = new PageStatusWithContentTestModel(['slug' => 'a']);
		$this->assertTrue($page->isDraft());
		$this->assertSame('a', $page->diruri());

		$page = new PageStatusWithContentTestModel(['slug' => 'b']);
		$this->assertFalse($page->isDraft());
		$this->assertSame('b', $page->diruri());
	}

	public function testIsDraftWithStatusFromContentInDraftsDirectory(): void
	{
		Data::write(
			file: static::TMP . '/content/_drafts/a/default.txt',
			data: ['status' => 'listed']
		);

		$page = new PageStatusWithContentTestModel([
			'slug'    => 'a',
			'isDraft' => true
		]);

		$this->assertFalse($page->isDraft());
		$this->assertSame('_drafts/a', $page->diruri());
	}

	public function testIsDraftWithStatusFromVirtualContent(): void
	{
		$page = new PageStatusWithContentTestModel([
			'slug'    => 'a',
			'content' => ['status' => 'draft']
		]);

		$this->assertTrue($page->isDraft());
		$this->assertSame('a', $page->diruri());
	}

	public function testIsListed(): void
	{
		$page = new Page([
			'slug' => 'test',
		]);

		$this->assertFalse($page->isListed());

		$page = new Page([
			'slug' => 'test',
			'num'  => 1
		]);

		$this->assertTrue($page->isListed());
	}

	public function testIsListedInDraftMode(): void
	{
		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true,
			'num'     => 1
		]);

		$this->assertFalse($page->isListed(), 'Drafts can never be listed');
	}

	public function testIsUnlisted(): void
	{
		$page = new Page([
			'slug' => 'test',
		]);

		$this->assertTrue($page->isUnlisted());

		$page = new Page([
			'slug'  => 'test',
			'num'   => 1
		]);

		$this->assertFalse($page->isUnlisted());
	}

	public function testIsUnlistedInDraftMode(): void
	{
		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true,
		]);

		$this->assertFalse($page->isUnlisted(), 'Drafts can never be unlisted');
	}
}
