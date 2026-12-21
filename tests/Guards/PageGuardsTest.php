<?php

namespace Kirby\Guards;

use Kirby\Cms\ModelTestCase;
use Kirby\Cms\Page;
use Kirby\Cms\User;
use Kirby\Exception\AbilityException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use PHPUnit\Framework\Attributes\CoversClass;

class PageGuardsTestValidators extends PageValidators
{
	protected function ensureToChangeStatus(
		string $status,
		int|null $position = null
	): void {
		// skips the status validation on purpose, so that an
		// unknown status reaches the guards themselves
	}
}

class PageGuardsTestGuards extends PageGuards
{
	public function __construct(
		Page $model,
		User $user
	) {
		parent::__construct(
			model: $model,
			user: $user
		);

		$this->validators = new PageGuardsTestValidators(
			model: $model,
			user: $user
		);
	}
}

#[CoversClass(PageGuards::class)]
class PageGuardsTest extends ModelTestCase
{
	public const TMP = KIRBY_TMP_DIR . '/Guards.PageGuards';

	protected function guards(Page|null $page = null): PageGuards
	{
		return new PageGuards(
			model: $page ?? new Page(['slug' => 'test']),
			user: $this->user()
		);
	}

	protected function movable(): Page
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
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'parent-a',
						'template' => 'parent',
						'children' => [
							[
								'slug'     => 'child',
								'template' => 'child'
							]
						]
					],
					[
						'slug'     => 'parent-b',
						'template' => 'parent'
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		return $this->app->page('parent-a/child');
	}

	public function testChangeNum(): void
	{
		$this->assertNull($this->guards()->ensureExecutable('changeNum', 1));
	}

	public function testChangeNumWithInvalidNum(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.page.num.invalid');

		$this->guards()->ensureExecutable('changeNum', -1);
	}

	public function testChangeStatusToDraft(): void
	{
		$this->assertNull(
			$this->guards()->ensureExecutable('changeStatus', 'draft')
		);
	}

	public function testChangeStatusToDraftWithHomePage(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [['slug' => 'home']]
			]
		]);

		$this->app->impersonate('kirby');

		// the home page has no draft status in its blueprint, so the
		// action can only be reached directly and not via `changeStatus`
		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.page.changeStatus.toDraft.homePage');

		$this->guards($this->app->page('home'))->ensureExecutable('changeStatusToDraft');
	}

	public function testChangeStatusToListed(): void
	{
		$this->assertNull(
			$this->guards()->ensureExecutable('changeStatus', 'listed', 1)
		);
	}

	public function testChangeStatusToListedWithInvalidPosition(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.page.num.invalid');

		$this->guards()->ensureExecutable('changeStatus', 'listed', -1);
	}

	public function testChangeStatusToListedWithListedPage(): void
	{
		// a page that is already listed is only re-sorted,
		// which needs the sort rules instead of the publish rules
		$page = new Page([
			'slug' => 'test',
			'num'  => 1
		]);

		$this->assertNull(
			$this->guards($page)->ensureExecutable('changeStatus', 'listed', 2)
		);
	}

	public function testChangeStatusToListedWithoutPosition(): void
	{
		$guards = $this->guards();

		$this->assertNull($guards->ensureExecutable('changeStatus', 'listed'));
		$this->assertNull($guards->ensureExecutable('changeStatusToListed'));
		$this->assertTrue($guards->isExecutable('changeStatus', 'listed'));
	}

	public function testChangeStatusToListedWithUnsortablePage(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/date' => ['num' => 'date']
			]
		]);

		$this->app->impersonate('kirby');

		$page = new Page([
			'slug'     => 'test',
			'num'      => 1,
			'template' => 'date'
		]);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.page.sort.mode');

		$this->guards($page)->ensureExecutable('changeStatus', 'listed', 2);
	}

	public function testChangeStatusToUnlisted(): void
	{
		$this->assertNull(
			$this->guards()->ensureExecutable('changeStatus', 'unlisted')
		);
	}

	public function testChangeStatusWithInvalidStatus(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.page.status.invalid');

		$this->guards()->ensureExecutable('changeStatus', 'does-not-exist');
	}

	public function testChangeStatusWithUnvalidatedStatus(): void
	{
		// the validators would normally reject an unknown status,
		// but the guards must not fall through to any of the
		// three status branches either
		$guards = new PageGuardsTestGuards(
			model: new Page(['slug' => 'test']),
			user: $this->user()
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.page.status.invalid');

		$guards->ensureExecutable('changeStatus', 'does-not-exist');
	}

	public function testCreate(): void
	{
		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true
		]);

		$this->assertNull($this->guards($page)->ensureExecutable('create'));
	}

	public function testCreateWithDuplicate(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [['slug' => 'test']]
			]
		]);

		$this->app->impersonate('kirby');

		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true
		]);

		$this->expectExceptionCode('error.page.duplicate');

		$this->guards($page)->ensureExecutable('create');
	}

	public function testCreateWithIncompleteDraft(): void
	{
		$page = new Page([
			'slug'      => 'test',
			'isDraft'   => true,
			'blueprint' => [
				'name'   => 'test',
				'fields' => [
					'headline' => [
						'type'     => 'text',
						'required' => true
					]
				]
			]
		]);

		$this->assertNull($this->guards($page)->ensureExecutable('create'));
	}

	public function testCreateWithIncompletePublishedPage(): void
	{
		$page = new Page([
			'slug'      => 'test',
			'isDraft'   => false,
			'blueprint' => [
				'name'   => 'test',
				'fields' => [
					'headline' => [
						'type'     => 'text',
						'required' => true
					]
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.page.changeStatus.incomplete');

		$this->guards($page)->ensureExecutable('create');
	}

	public function testCreateWithPublishedPage(): void
	{
		// creating a page that is not a draft bypasses the
		// normal publish flow and must run its rules as well
		$page = new Page(['slug' => 'test']);

		$this->assertNull($this->guards($page)->ensureExecutable('create'));
	}

	public function testDelete(): void
	{
		$this->assertNull($this->guards()->ensureExecutable('delete'));
	}

	public function testDeleteWithUndeletableChild(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/undeletable' => ['options' => ['delete' => false]]
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'children' => [
							[
								'slug'     => 'a',
								'children' => [
									['slug' => 'b', 'template' => 'undeletable']
								]
							]
						]
					]
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin']
			]
		]);

		$this->app->impersonate('admin@getkirby.com');

		$this->expectException(PermissionException::class);
		$this->expectExceptionCode('error.page.delete.permission');

		$this->guards($this->app->page('test'))->ensureExecutable('delete', true);
	}

	public function testDeleteWithUndeletableChildForOtherUser(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/undeletable' => [
					'options' => [
						'delete' => ['admin' => true, 'editor' => false]
					]
				]
			],
			'roles' => [
				['name' => 'admin'],
				['name' => 'editor']
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'children' => [
							['slug' => 'a', 'template' => 'undeletable']
						]
					]
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin'],
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		// the subpages must be checked against the user of the
		// guards, not against the currently logged in user
		$this->app->impersonate('admin@getkirby.com');

		$guards = new PageGuards(
			model: $this->app->page('test'),
			user: $this->app->user('editor@getkirby.com')
		);

		// the page itself can be deleted by the editor
		$this->assertTrue($guards->isAvailable('delete'));

		$this->expectException(PermissionException::class);
		$this->expectExceptionCode('error.page.delete.permission');

		$guards->ensureExecutable('delete', true);
	}

	public function testDeleteWithUndeletableFile(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'files/undeletable' => ['options' => ['delete' => false]]
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							[
								'filename' => 'a.jpg',
								'content'  => ['template' => 'undeletable']
							]
						]
					]
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin']
			]
		]);

		$this->app->impersonate('admin@getkirby.com');

		$this->expectException(PermissionException::class);
		$this->expectExceptionCode('error.file.delete.permission');

		$this->guards($this->app->page('test'))->ensureExecutable('delete');
	}

	public function testDeleteWithUndeletableFileForOtherUser(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'admin'],
				[
					'name'        => 'editor',
					'permissions' => ['files' => ['delete' => false]]
				]
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							['filename' => 'a.jpg']
						]
					]
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin'],
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		// the files must be checked against the user of the
		// guards, not against the currently logged in user
		$this->app->impersonate('admin@getkirby.com');

		$guards = new PageGuards(
			model: $this->app->page('test'),
			user: $this->app->user('editor@getkirby.com')
		);

		$this->expectException(PermissionException::class);
		$this->expectExceptionCode('error.file.delete.permission');

		$guards->ensureExecutable('delete');
	}

	public function testEnsureToBeCreatable(): void
	{
		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true
		]);

		$this->assertNull($this->guards($page)->ensureToBeCreatable());
	}

	public function testEnsureToBeCreatableWithDuplicate(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [['slug' => 'test']]
			]
		]);

		$this->app->impersonate('kirby');

		$page = new Page([
			'slug'    => 'test',
			'isDraft' => true
		]);

		$this->expectExceptionCode('error.page.duplicate');

		$this->guards($page)->ensureToBeCreatable();
	}

	public function testEnsureToBeCreatableWithIncompletePublishedPage(): void
	{
		// the content is not validated before it has been added
		$page = new Page([
			'slug'      => 'test',
			'isDraft'   => false,
			'blueprint' => [
				'name'   => 'test',
				'fields' => [
					'headline' => [
						'type'     => 'text',
						'required' => true
					]
				]
			]
		]);

		$this->assertNull($this->guards($page)->ensureToBeCreatable());
	}

	public function testMove(): void
	{
		$page = $this->movable();

		$this->assertNull(
			$this->guards($page)->ensureExecutable('move', $this->app->page('parent-b'))
		);
	}

	public function testMoveToSameParent(): void
	{
		$page = $this->movable();

		// nothing changes, so nothing needs to be checked
		$this->assertNull(
			$this->guards($page)->ensureExecutable('move', $this->app->page('parent-a'))
		);
	}

	public function testMoveToSameParentWithTopLevelPage(): void
	{
		$this->movable();

		$this->assertNull(
			$this->guards($this->app->page('parent-a'))->ensureExecutable('move', $this->app->site())
		);
	}

	public function testMoveWithHomePage(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'home'],
					['slug' => 'test']
				]
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.page.move.homePage');

		$this->guards($this->app->page('home'))->ensureExecutable('move', $this->app->page('test'));
	}

	public function testPublish(): void
	{
		$this->assertNull($this->guards()->ensureExecutable('publish'));
	}

	public function testPublishWithErrorPage(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [['slug' => 'error']]
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.page.changeStatus.errorPage');

		$this->guards($this->app->page('error'))->ensureExecutable('publish');
	}

	protected function user(): User
	{
		return $this->app->user() ?? new User(['id' => 'test']);
	}
}
