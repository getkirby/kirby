<?php

namespace Kirby\Cms;

use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Page::class)]
class PageMoveTest extends ModelTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.PageMove';

	public function testIsMovableTo(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/parent' => [
					'fields' => [
						'subpages' => [
							'type'       => 'pagelist',
							'blueprints' => 'child'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parentA = Page::create([
			'slug'     => 'parent-a',
			'template' => 'parent'
		]);

		$parentB = Page::create([
			'slug'     => 'parent-b',
			'template' => 'parent'
		]);

		$child = Page::create([
			'parent'   => $parentA,
			'slug'     => 'child',
			'template' => 'child'
		]);

		$this->assertTrue($child->isMovableTo($parentB));
	}

	public function testIsMovableToWithInvalidParent(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'parent',
						'children' => [['slug' => 'child']]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parent = $this->app->page('parent');

		// a page cannot be moved into one of its own children
		$this->assertFalse($parent->isMovableTo($parent->children()->first()));
	}

	public function testMove(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/parent' => [
					'fields' => [
						'subpages' => [
							'type'       => 'pagelist',
							'blueprints' => 'child'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parentA = Page::create([
			'slug'     => 'parent-a',
			'template' => 'parent'
		]);

		$parentB = Page::create([
			'slug'     => 'parent-b',
			'template' => 'parent'
		]);

		$child = Page::create([
			'parent'   => $parentA,
			'slug'     => 'child',
			'template' => 'child'
		]);

		$moved = $child->move($parentB);

		$this->assertTrue($moved->parent()->is($parentB));
	}

	public function testMoveListedPage(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/parent' => [
					'fields' => [
						'subpages' => [
							'type'       => 'pagelist',
							'blueprints' => 'child'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parentA = Page::create([
			'slug'     => 'parent-a',
			'template' => 'parent'
		]);

		$parentB = Page::create([
			'slug'     => 'parent-b',
			'template' => 'parent'
		]);

		foreach (['a', 'b', 'c'] as $slug) {
			Page::create([
				'parent'   => $parentA,
				'slug'     => $slug,
				'template' => 'child'
			])->changeStatus('listed');
		}

		foreach (['x', 'y'] as $slug) {
			Page::create([
				'parent'   => $parentB,
				'slug'     => $slug,
				'template' => 'child'
			])->changeStatus('listed');
		}

		$moved = $parentA->find('b')->move($parentB);

		$this->assertSame(3, $moved->num());
		$this->assertSame(['1_a', '2_c'], Dir::dirs($parentA->root()));
		$this->assertSame(['1_x', '2_y', '3_b'], Dir::dirs($parentB->root()));
		$this->assertSame(['1_a', '2_c'], $parentA->children()->pluck('dirname'));
		$this->assertSame(['1_x', '2_y', '3_b'], $parentB->children()->pluck('dirname'));
	}

	public function testMoveListedPageIntoSibling(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'subpages' => [
							'type' => 'pagelist'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$a = Page::create(['slug' => 'a'])->changeStatus('listed');
		$b = Page::create(['slug' => 'b'])->changeStatus('listed');

		Page::create(['slug' => 'c', 'parent' => $b])->changeStatus('listed');

		$moved = $a->move($b);

		$this->assertSame('1_b/2_a', $moved->diruri());
		$this->assertSame(['1_b'], Dir::dirs(static::TMP . '/content'));
		$this->assertSame(['1_c', '2_a'], Dir::dirs(static::TMP . '/content/1_b'));
	}

	public function testMoveListedPageWithCustomNum(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/parent' => [
					'fields' => [
						'subpages' => [
							'type'       => 'pagelist',
							'blueprints' => 'child'
						]
					]
				],
				'pages/child' => [
					'num' => 'zero'
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parentA = Page::create([
			'slug'     => 'parent-a',
			'template' => 'parent'
		]);

		$parentB = Page::create([
			'slug'     => 'parent-b',
			'template' => 'parent'
		]);

		foreach (['a', 'b'] as $slug) {
			Page::create([
				'parent'   => $parentA,
				'slug'     => $slug,
				'template' => 'child'
			])->changeStatus('listed');
		}

		$moved = $parentA->find('a')->move($parentB);

		$this->assertSame(0, $moved->num());
		$this->assertSame(['0_b'], Dir::dirs($parentA->root()));
		$this->assertSame(['0_a'], Dir::dirs($parentB->root()));
	}

	public function testMoveRemovesTheOldMediaFolder(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/parent' => [
					'fields' => [
						'subpages' => [
							'type'       => 'pagelist',
							'blueprints' => 'child'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parentA = Page::create([
			'slug'     => 'parent-a',
			'template' => 'parent'
		]);

		$parentB = Page::create([
			'slug'     => 'parent-b',
			'template' => 'parent'
		]);

		$child = Page::create([
			'parent'   => $parentA,
			'slug'     => 'child',
			'template' => 'child'
		]);

		// simulate published media for the page and one of its subpages
		$grandchild = Page::create([
			'parent'   => $child,
			'slug'     => 'grandchild',
			'template' => 'child'
		]);

		F::write($media = $child->mediaRoot() . '/1234-5678/test.jpg', '');
		F::write($mediaOfGrandchild = $grandchild->mediaRoot() . '/1234-5678/test.jpg', '');

		$this->assertFileExists($media);
		$this->assertFileExists($mediaOfGrandchild);

		$moved = $child->move($parentB);

		$this->assertFileDoesNotExist($media);
		$this->assertFileDoesNotExist($mediaOfGrandchild);
		$this->assertDirectoryDoesNotExist($child->mediaRoot());
		$this->assertNotSame($child->mediaRoot(), $moved->mediaRoot());
	}

	public function testMoveWhenTheParentIsTheSame(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/parent' => [
					'fields' => [
						'subpages' => [
							'type'       => 'pagelist',
							'blueprints' => 'child'
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$parent = Page::create([
			'slug'     => 'parent',
			'template' => 'parent'
		]);

		$child = Page::create([
			'parent'   => $parent,
			'slug'     => 'child',
			'template' => 'child'
		]);

		$moved = $child->move($parent);

		$this->assertSame($child, $moved);
		$this->assertSame($child->parent(), $moved->parent());
	}
}
