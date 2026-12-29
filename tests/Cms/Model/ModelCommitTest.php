<?php

namespace Kirby\Cms;

use Kirby\Cache\Cache;
use Kirby\Exception\LogicException;
use Kirby\Exception\PermissionException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ModelCommit::class)]
class ModelCommitTest extends TestCase
{
	public function testAfter(): void
	{
		$phpunit = $this;
		$calls   = 0;

		$this->app = $this->app->clone([
			'hooks' => [
				'page.test:after' => function (Page $newPage, Page $oldPage) use ($phpunit, &$calls): void {
					$phpunit->assertSame('test-modified', $newPage->slug());
					$phpunit->assertSame('test', $oldPage->slug());
					$calls++;
				}
			]
		]);

		$oldPage = new Page([
			'slug' => 'test',
		]);

		$newPage = new Page([
			'slug' => 'test-modified',
		]);

		$commit = new ModelCommit(
			model: $oldPage,
			action: 'test'
		);

		$result = $commit->after($newPage);

		$this->assertSame($newPage, $result);
		$this->assertSame(1, $calls);
	}

	public function testAfterFlushesCache(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'cache' => [
					'pages' => true
				]
			]
		]);

		$page = new Page([
			'slug' => 'test',
		]);

		// set a dummy cache entry
		$this->app->cache('pages')->set('test', 'test');

		$this->assertSame('test', $this->app->cache('pages')->get('test'), 'Make sure that the cache is actually set');

		$commit = new ModelCommit(
			model: $page,
			action: 'delete'
		);

		$commit->after($page);

		$this->assertSame(null, $this->app->cache('pages')->get('test'));
	}

	public function testAfterHookArgumentsForFileCreate(): void
	{
		$file = new File([
			'parent'   => $this->app->site(),
			'filename' => 'test.txt',
		]);

		$commit = new ModelCommit(
			model: $file,
			action: 'create'
		);

		$args = $commit->afterHookArguments(
			state: $file
		);

		$this->assertSame([
			'file' => $file
		], $args);
	}

	public function testAfterHookArgumentsForFileDelete(): void
	{
		$file = new File([
			'parent'   => $this->app->site(),
			'filename' => 'test.txt',
		]);

		$commit = new ModelCommit(
			model: $file,
			action: 'delete'
		);

		$args = $commit->afterHookArguments(
			state: true
		);

		$this->assertSame([
			'status' => true,
			'file'   => $file
		], $args);
	}

	public function testAfterHookArgumentsForFileUpdate(): void
	{
		$oldFile = new File([
			'parent'   => $this->app->site(),
			'filename' => 'test.txt',
		]);

		$newFile = new File([
			'parent'   => $this->app->site(),
			'filename' => 'test.txt',
		]);

		$commit = new ModelCommit(
			model: $oldFile,
			action: 'update'
		);

		$args = $commit->afterHookArguments(
			state: $newFile
		);

		$this->assertSame([
			'newFile' => $newFile,
			'oldFile' => $oldFile
		], $args);
	}

	public function testAfterHookArgumentsForPageCreate(): void
	{
		$page = new Page([
			'slug' => 'test',
		]);

		$commit = new ModelCommit(
			model: $page,
			action: 'create'
		);

		$args = $commit->afterHookArguments(
			state: $page
		);

		$this->assertSame([
			'page' => $page
		], $args);
	}

	public function testAfterHookArgumentsForPageDelete(): void
	{
		$page = new Page([
			'slug' => 'test',
		]);

		$commit = new ModelCommit(
			model: $page,
			action: 'delete'
		);

		$args = $commit->afterHookArguments(
			state: true
		);

		$this->assertSame([
			'status' => true,
			'page'   => $page
		], $args);
	}

	public function testAfterHookArgumentsForPageDuplicate(): void
	{
		$page = new Page([
			'slug' => 'test',
		]);

		$copy = new Page([
			'slug' => 'test-copy',
		]);

		$commit = new ModelCommit(
			model: $page,
			action: 'duplicate'
		);

		$args = $commit->afterHookArguments(
			state: $copy
		);

		$this->assertSame([
			'duplicatePage' => $copy,
			'originalPage'  => $page
		], $args);
	}

	public function testAfterHookArgumentsForPageUpdate(): void
	{
		$oldPage = new Page([
			'slug' => 'test',
		]);

		$newPage = new Page([
			'slug' => 'test',
		]);

		$commit = new ModelCommit(
			model: $oldPage,
			action: 'update'
		);

		$args = $commit->afterHookArguments(
			state: $newPage
		);

		$this->assertSame([
			'newPage' => $newPage,
			'oldPage' => $oldPage
		], $args);
	}

	public function testAfterHookArgumentsForSiteActions(): void
	{
		$oldSite = new Site([
			'name' => 'Test'
		]);

		$newSite = new Site([
			'name' => 'Test'
		]);

		$commit = new ModelCommit(
			model: $oldSite,
			action: 'update'
		);

		$args = $commit->afterHookArguments(
			state: $newSite
		);

		$this->assertSame([
			'newSite' => $newSite,
			'oldSite' => $oldSite
		], $args);
	}

	public function testAfterHookArgumentsForUserAvatarCreate(): void
	{
		$user = new User([
			'email' => 'test@test.com'
		]);

		$commit = new ModelCommit(
			model: $user,
			action: 'createAvatar'
		);

		$args = $commit->afterHookArguments(
			state: $user
		);

		$this->assertSame([
			'user' => $user
		], $args);
	}

	public function testAfterHookArgumentsForUserAvatarDelete(): void
	{
		$user = new User([
			'email' => 'test@test.com'
		]);

		$commit = new ModelCommit(
			model: $user,
			action: 'deleteAvatar'
		);

		$args = $commit->afterHookArguments(
			state: true
		);

		$this->assertSame([
			'status' => true,
			'user'   => $user
		], $args);
	}

	public function testAfterHookArgumentsForUserAvatarReplace(): void
	{
		$user = new User([
			'email' => 'test@test.com'
		]);

		$commit = new ModelCommit(
			model: $user,
			action: 'replaceAvatar'
		);

		$args = $commit->afterHookArguments(
			state: $user
		);

		$this->assertSame([
			'user' => $user
		], $args);
	}

	public function testAfterHookArgumentsForUserCreate(): void
	{
		$user = new User([
			'email' => 'test@test.com'
		]);

		$commit = new ModelCommit(
			model: $user,
			action: 'create'
		);

		$args = $commit->afterHookArguments(
			state: $user
		);

		$this->assertSame([
			'user' => $user
		], $args);
	}

	public function testAfterHookArgumentsForUserDelete(): void
	{
		$user = new User([
			'email' => 'test@test.com'
		]);

		$commit = new ModelCommit(
			model: $user,
			action: 'delete'
		);

		$args = $commit->afterHookArguments(
			state: true
		);

		$this->assertSame([
			'status' => true,
			'user'   => $user
		], $args);
	}

	public function testAfterHookArgumentsForUserUpdate(): void
	{
		$oldUser = new User([
			'email' => 'test@test.com'
		]);

		$newUser = new User([
			'email' => 'test@test.com'
		]);

		$commit = new ModelCommit(
			model: $oldUser,
			action: 'update'
		);

		$args = $commit->afterHookArguments(
			state: $newUser
		);

		$this->assertSame([
			'newUser' => $newUser,
			'oldUser' => $oldUser
		], $args);
	}

	public function testAfterInvalidatesCache(): void
	{
		$calls = [];

		$this->app = $this->app->clone([
			'options' => [
				'cache' => [
					'pages' => [
						'invalidate' => function (Event $event, Cache $cache, Page $page) use (&$calls) {
							$calls[] = [$this, $event, $cache, $page];
						}
					]
				]
			]
		]);

		$page  = new Page(['slug' => 'test']);
		$cache = $this->app->cache('pages');
		$cache->set('test', 'test');

		$commit = new ModelCommit(
			model: $page,
			action: 'delete'
		);

		$commit->after(true);

		$this->assertCount(1, $calls);
		$this->assertSame($this->app, $calls[0][0]);
		$this->assertSame('page.delete:after', $calls[0][1]->name());
		$this->assertSame($cache, $calls[0][2]);
		$this->assertSame($page, $calls[0][3]);

		// the custom closure replaces the flush
		$this->assertSame('test', $cache->get('test'));
	}

	public function testAfterInvalidatesCacheOnlyWhenActive(): void
	{
		$calls = 0;

		$this->app = $this->app->clone([
			'options' => [
				'cache' => [
					'pages' => [
						'active'     => false,
						'invalidate' => function () use (&$calls) {
							$calls++;
						}
					]
				]
			]
		]);

		$commit = new ModelCommit(
			model: new Page(['slug' => 'test']),
			action: 'delete'
		);

		$commit->after(true);

		$this->assertSame(0, $calls);
	}

	public function testAfterTriggersCacheInvalidateHook(): void
	{
		$calls = [];

		// the pages cache stays inactive
		$this->app = $this->app->clone([
			'hooks' => [
				'cache.invalidate' => function (Event $source) use (&$calls) {
					$calls[] = [$this, $source];
				}
			]
		]);

		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(
			model: $page,
			action: 'delete'
		);

		$commit->after(true);

		$this->assertCount(1, $calls);
		$this->assertSame($this->app, $calls[0][0]);
		$this->assertSame('page.delete:after', $calls[0][1]->name());
		$this->assertSame($page, $calls[0][1]->argument('page'));
	}

	public function testBefore(): void
	{
		$phpunit = $this;
		$calls   = 0;

		$this->app = $this->app->clone([
			'hooks' => [
				'page.test:before' => function (Page $page) use ($phpunit, &$calls): void {
					$phpunit->assertSame('test', $page->slug());
					$calls++;
				}
			]
		]);

		// `::before()` runs the guards, which deny
		// everything for the logged out user
		$this->app->impersonate('kirby');

		$page = new Page([
			'slug' => 'test',
		]);

		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$result = $commit->before(arguments: [
			'page' => $page
		]);

		$this->assertSame([
			'page' => $page
		], $result);

		$this->assertSame(1, $calls);
	}

	public function testHook(): void
	{
		$phpunit = $this;
		$calls   = 0;

		$this->app = $this->app->clone([
			'hooks' => [
				'page.test:before' => function ($a, $b) use ($phpunit, &$calls) {
					$phpunit->assertSame('Argument A', $a);
					$phpunit->assertSame('Argument B', $b);

					$calls++;
					return $a . ' modified';
				}
			]
		]);

		$page = new Page([
			'slug' => 'test',
		]);

		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$arguments = [
			'a' => 'Argument A',
			'b' => 'Argument B'
		];

		$result = $commit->hook(
			hook: 'before',
			arguments: $arguments
		);

		$this->assertSame([
			'arguments' => [
				'a' => 'Argument A modified',
				'b' => 'Argument B',
			],
			'result'  => 'Argument A modified',
		], $result);

		$this->assertSame(1, $calls);
	}

	public function testHookWithImpersonation(): void
	{
		$phpunit = $this;

		$this->app = $this->app->clone([
			'hooks' => [
				'page.test:after' => function () use ($phpunit): void {
					$this->impersonate('kirby');
					$phpunit->assertSame('kirby', $this->user()->id());
				}
			]
		]);

		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(model: $page, action: 'test');
		$commit->hook(hook: 'after', arguments: ['page' => $page]);

		$this->assertNull($this->app->user());
	}

	public function testHookWithImpersonationAndException(): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'page.test:after' => function (): void {
					$this->impersonate('kirby');
					throw new LogicException('Hook failed');
				}
			]
		]);

		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(model: $page, action: 'test');

		try {
			$commit->hook(hook: 'after', arguments: ['page' => $page]);
			$this->fail('The hook exception should not be swallowed');
		} catch (LogicException $e) {
			$this->assertSame('Hook failed', $e->getMessage());
		}

		$this->assertNull($this->app->user());
	}

	public function testHookWithImpersonationByCaller(): void
	{
		$this->app = $this->app->clone([
			'hooks' => [
				'page.test:after' => function (): void {
					$this->impersonate('nobody');
				}
			]
		]);

		$this->app->impersonate('kirby');

		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(model: $page, action: 'test');
		$commit->hook(hook: 'after', arguments: ['page' => $page]);

		$this->assertSame('kirby', $this->app->user()->id());
	}

	public function testHookWithModifiedModel(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'test',
						'content' => [
							'title' => 'Original'
						]
					]
				]
			],
			'hooks' => [
				'page.test:after' => function (Page $page) {
					return $page->update([
						'title' => 'Modified'
					]);
				}
			]
		]);

		// needed to make the update call in the hook work
		$this->app->impersonate('kirby');

		// get the page from the app state
		$page = $this->app->page('test');

		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$state = $commit->hook(
			hook: 'after',
			arguments: [
				'page' => $page
			]
		);

		$this->assertSame('Original', $page->title()->value(), 'The original model should not be modified');
		$this->assertSame('Modified', $state['result']->title()->value(), 'The result should be the modified model');
		$this->assertSame('Modified', $this->app->page('test')->title()->value(), 'The app state should be updated as well');
	}

	public function testHookWithModifiedModelLegacyMethod(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'test',
						'content' => [
							'title' => 'Original'
						]
					]
				]
			],
			'hooks' => [
				'page.test:after' => function (Page $page): void {
					// This is the legacy method to modify
					// the model directly. It should not
					// be used anymore and the model should be
					// returned instead
					$page->update([
						'title' => 'Modified'
					]);
				}
			]
		]);

		// needed to make the update call in the hook work
		$this->app->impersonate('kirby');

		// get the page from the app state
		$page = $this->app->page('test');

		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$state = $commit->hook(
			hook: 'after',
			arguments: [
				'page' => $page
			]
		);

		$this->assertSame('Original', $page->title()->value(), 'The original model should not be modified');
		$this->assertSame('Modified', $state['result']->title()->value(), 'The result should be the modified model');
		$this->assertSame('Modified', $this->app->page('test')->title()->value(), 'The app state should be updated as well');
	}

	public function testHookWithMultipleHandlers(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'test',
						'content' => [
							'title' => 'Original'
						]
					]
				]
			],
			'hooks' => [
				'page.test:after' => [
					function (Page $page) {
						return $page->update([
							'title' => 'Modified Title'
						]);
					},
					function (Page $page) {
						return $page->update([
							'subtitle' => 'Modified Subtitle'
						]);
					}
				]
			]
		]);

		// needed to make the update call in the hook work
		$this->app->impersonate('kirby');

		// get the page from the app state
		$page = $this->app->page('test');

		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$state = $commit->hook(
			hook: 'after',
			arguments: [
				'page' => $page
			]
		);

		// the original model should not be modified
		$this->assertSame('Original', $page->title()->value());
		$this->assertSame(null, $page->subtitle()->value());

		// the result and the app state should be have the updated title and subtitle
		$this->assertSame('Modified Title', $state['result']->title()->value());
		$this->assertSame('Modified Subtitle', $state['result']->subtitle()->value());
		$this->assertSame('Modified Title', $this->app->page('test')->title()->value());
		$this->assertSame('Modified Subtitle', $this->app->page('test')->subtitle()->value());
	}

	public function testHookWithMultipleHandlersAndLegacyMethod(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'test',
						'content' => [
							'title' => 'Original'
						]
					]
				]
			],
			'hooks' => [
				'page.test:after' => [
					function (Page $page): void {
						$page->update([
							'title' => 'Modified Title'
						]);
					},
					function (Page $page): void {
						$page->update([
							'subtitle' => 'Modified Subtitle'
						]);
					}
				]
			]
		]);

		// needed to make the update call in the hook work
		$this->app->impersonate('kirby');

		// get the page from the app state
		$page = $this->app->page('test');

		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$state = $commit->hook(
			hook: 'after',
			arguments: [
				'page' => $page
			]
		);

		// the original model should not be modified
		$this->assertSame('Original', $page->title()->value());
		$this->assertSame(null, $page->subtitle()->value());

		// the result and the app state should be have the updated title and subtitle
		$this->assertSame('Modified Title', $state['result']->title()->value());
		$this->assertSame('Modified Subtitle', $state['result']->subtitle()->value());
		$this->assertSame('Modified Title', $this->app->page('test')->title()->value());
		$this->assertSame('Modified Subtitle', $this->app->page('test')->subtitle()->value());
	}

	public function testValidate(): void
	{
		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(
			model: $page,
			action: 'create'
		);

		$this->expectException(PermissionException::class);

		$commit->validate(arguments: [
			'page' => $page
		]);
	}

	public function testValidateWithModelFromArguments(): void
	{
		// the `before` hook can replace the model, which is why
		// the model from the arguments takes priority over the
		// model of the commit
		$commit = new ModelCommit(
			model: new Page(['slug' => 'a']),
			action: 'create'
		);

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessage('You are not allowed to create "b"');

		$commit->validate(arguments: [
			'page' => new Page(['slug' => 'b'])
		]);
	}

	public function testValidateWithUndefinedAction(): void
	{
		// a role that is allowed to do everything
		// that has a permission rule
		$this->app = $this->app->clone([
			'roles' => [['name' => 'editor', 'permissions' => true]],
			'users' => [['email' => 'editor@getkirby.com', 'role' => 'editor']]
		]);

		$this->app->impersonate('editor@getkirby.com');

		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		// actions without a permission rule are denied,
		// as no role can grant a permission that doesn't exist
		$this->expectException(PermissionException::class);

		$commit->validate(arguments: [
			'page' => $page
		]);
	}

	public function testValidateWithUndefinedActionAndKirbyUser(): void
	{
		$this->app->impersonate('kirby');

		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		// the almighty `kirby` user overrules the default
		$commit->validate(arguments: [
			'page' => $page
		]);

		$this->assertTrue(true);
	}

	public function testValidateWithUndefinedActionAndNobodyUser(): void
	{
		$page   = new Page(['slug' => 'test']);
		$commit = new ModelCommit(
			model: $page,
			action: 'test'
		);

		$this->expectException(PermissionException::class);

		$commit->validate(arguments: [
			'page' => $page
		]);
	}
}
