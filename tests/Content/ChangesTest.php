<?php

namespace Kirby\Content;

use Kirby\Cache\Cache;
use Kirby\Cms\App;
use Kirby\Cms\Pages;
use Kirby\Cms\Users;
use Kirby\TestCase;
use Kirby\Uuid\Uuids;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Changes::class)]
class ChangesTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Content.Changes';

	protected function setUp(): void
	{
		parent::setUpTmp();

		$this->app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'site' => [
				'children' => [
					[
						'slug' => 'test',
						'content' => [
							'uuid' => 'test'
						],
						'files' => [
							[
								'filename' => 'test.jpg',
								'content'  => [
									'uuid' => 'test'
								],
							]
						]
					]
				]
			],
			'users' => [
				[
					'id' => 'test',
				]
			]
		]);

		$this->app->impersonate('kirby');

		Uuids::populate();
	}

	protected function tearDown(): void
	{
		parent::tearDownTmp();
	}

	public function testCache(): void
	{
		$cache = $this->app->cache('changes');

		$this->assertInstanceOf(Cache::class, $cache);
	}

	public function testCacheKey(): void
	{
		$changes = new Changes();

		$page = $this->app->page('test');
		$file = $this->app->file('test/test.jpg');
		$user = $this->app->user('test');

		$this->assertSame('pages', $changes->cacheKey($page));
		$this->assertSame('files', $changes->cacheKey($file));
		$this->assertSame('sites', $changes->cacheKey($this->app->site()));
		$this->assertSame('users', $changes->cacheKey($user));
	}

	public function testFiles(): void
	{
		$this->app->cache('changes')->set('files', $cache = [
			'file://test'
		]);

		$changes = new Changes();

		// in cache, but changes don't exist in reality
		$this->assertCount(0, $changes->files());
		$this->assertSame([], $this->app->cache('changes')->get('files'));

		// in cache and changes exist in reality. We need to save
		// at least a single field here. Otherwise, the content file
		// is not going to be created and the changes will not be detected.
		$this->app->file('test/test.jpg')->version('latest')->save([
			'alt' => 'Test'
		]);

		$this->app->file('test/test.jpg')->version('changes')->save([
			'alt' => 'Test'
		]);

		$this->assertSame($cache, $this->app->cache('changes')->get('files'));
		$this->assertCount(1, $changes->files());
		$this->assertSame('test/test.jpg', $changes->files()->first()->id());
	}

	public function testGenerateCache(): void
	{
		$changes = new Changes();

		$file = $this->app->file('test/test.jpg');
		$file->version('latest')->save(['foo' => 'bar']);
		$file->version('changes')->save(['foo' => 'bar']);

		$page = $this->app->page('test');
		$page->version('latest')->save(['foo' => 'bar']);
		$page->version('changes')->save(['foo' => 'bar']);

		$user = $this->app->user('test');
		$user->version('latest')->save(['foo' => 'bar']);
		$user->version('changes')->save(['foo' => 'bar']);

		$site = $this->app->site();
		$site->version('latest')->save(['foo' => 'bar']);
		$site->version('changes')->save(['foo' => 'bar']);

		$this->app->cache('changes')->flush();

		$this->assertFalse($changes->cacheExists());
		$this->assertSame([], $changes->read('files'));
		$this->assertSame([], $changes->read('pages'));
		$this->assertSame([], $changes->read('sites'));
		$this->assertSame([], $changes->read('users'));

		$changes->generateCache();

		$this->assertTrue($changes->cacheExists());
		$this->assertSame(['file://test'], $changes->read('files'));
		$this->assertSame(['page://test'], $changes->read('pages'));
		$this->assertSame(['site://'], $changes->read('sites'));
		$this->assertSame(['user://test'], $changes->read('users'));
	}

	public function testPages(): void
	{
		$this->app->cache('changes')->set('pages', $cache = [
			'page://test'
		]);

		$changes = new Changes();

		// in cache, but changes don't exist in reality
		$this->assertCount(0, $changes->pages());
		$this->assertInstanceOf(Pages::class, $changes->pages());
		$this->assertSame([], $this->app->cache('changes')->get('pages'));

		// in cache and changes exist in reality
		$this->app->page('test')->version('latest')->save([]);
		$this->app->page('test')->version('changes')->save([]);

		$this->assertSame($cache, $this->app->cache('changes')->get('pages'));
		$this->assertCount(1, $changes->pages());
		$this->assertInstanceOf(Pages::class, $changes->pages());
		$this->assertSame('test', $changes->pages()->first()->id());

		// no cache entry, read returns []
		$this->app->cache('changes')->flush();
		$changes = new Changes();
		$result  = $changes->pages();
		$this->assertInstanceOf(Pages::class, $result);
		$this->assertCount(0, $result);
	}

	public function testRead(): void
	{
		$this->app->cache('changes')->set('files', [
			'file://test'
		]);

		$this->app->cache('changes')->set('pages', [
			'page://test'
		]);

		$this->app->cache('changes')->set('users', [
			'user://test'
		]);

		$changes = new Changes();

		$this->assertSame(['file://test'], $changes->read('files'));
		$this->assertSame(['page://test'], $changes->read('pages'));
		$this->assertSame(['user://test'], $changes->read('users'));
	}

	public function testSite(): void
	{
		$this->app->cache('changes')->set('sites', $cache = [
			'site://'
		]);

		$changes = new Changes();

		$this->assertNull($changes->site());
		$this->assertSame([], $this->app->cache('changes')->get('sites'));

		$this->app->site()->version('latest')->save([]);
		$this->app->site()->version('changes')->save([]);

		$this->assertSame($cache, $this->app->cache('changes')->get('sites'));
		$this->assertSame($this->app->site(), $changes->site());

		$this->app->cache('changes')->flush();
		$changes = new Changes();
		$this->assertNull($changes->site());
	}

	public function testTrack(): void
	{
		$changes = new Changes();

		$this->assertCount(0, $changes->read('files'));
		$this->assertCount(0, $changes->read('pages'));
		$this->assertCount(0, $changes->read('users'));

		$changes->track($this->app->page('test'));
		$changes->track($this->app->file('test/test.jpg'));
		$changes->track($this->app->user('test'));

		$this->assertCount(1, $files = $changes->read('files'));
		$this->assertCount(1, $pages = $changes->read('pages'));
		$this->assertCount(1, $users = $changes->read('users'));

		$this->assertSame('file://test', $files[0]);
		$this->assertSame('page://test', $pages[0]);
		$this->assertSame('user://test', $users[0]);
	}

	public function testTrackDisabledUuids(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'uuid' => false
				]
			]
		]);

		$changes = new Changes();

		$this->assertCount(0, $changes->read('files'));
		$this->assertCount(0, $changes->read('pages'));
		$this->assertCount(0, $changes->read('users'));

		$changes->track($this->app->page('test'));
		$changes->track($this->app->file('test/test.jpg'));
		$changes->track($this->app->user('test'));

		$this->assertCount(1, $files = $changes->read('files'));
		$this->assertCount(1, $pages = $changes->read('pages'));
		$this->assertCount(1, $users = $changes->read('users'));

		$this->assertSame('test/test.jpg', $files[0]);
		$this->assertSame('test', $pages[0]);
		$this->assertSame('test', $users[0]);
	}

	public function testUnlock(): void
	{
		$file = $this->app->file('test/test.jpg');
		$page = $this->app->page('test');
		$site = $this->app->site();
		$user = $this->app->user('test');

		// changes of another user
		$file->version('changes')->save(['alt' => 'Test']);

		// changes of the current user
		$this->app->impersonate('test');

		$page->version('changes')->save(['title' => 'Test']);
		$site->version('changes')->save(['title' => 'Test']);
		$user->version('changes')->save(['name' => 'Test']);

		$this->assertSame('test', $page->version('changes')->read()['lock']);
		$found = (new Changes())->pages()->first();

		(new Changes())->unlock();

		$this->assertSame('kirby', $file->version('changes')->read()['lock']);
		$this->assertArrayNotHasKey('lock', $page->version('changes')->read());
		$this->assertArrayNotHasKey('lock', $site->version('changes')->read());
		$this->assertArrayNotHasKey('lock', $user->version('changes')->read());

		// the changes are kept
		$this->assertSame('Test', $page->version('changes')->read()['title']);
	}

	public function testUnlockWithoutCache(): void
	{
		$page = $this->app->page('test');

		$this->app->impersonate('test');
		$page->version('changes')->save(['title' => 'Test']);

		$this->app->cache('changes')->flush();

		(new Changes())->unlock();

		$this->assertArrayNotHasKey('lock', $page->version('changes')->read());
	}

	public function testUntrack(): void
	{
		$changes = new Changes();

		$changes->track($this->app->page('test'));
		$changes->track($this->app->file('test/test.jpg'));
		$changes->track($this->app->user('test'));

		$this->assertCount(1, $changes->read('files'));
		$this->assertCount(1, $changes->read('pages'));
		$this->assertCount(1, $changes->read('users'));

		$changes->untrack($this->app->page('test'));
		$changes->untrack($this->app->file('test/test.jpg'));
		$changes->untrack($this->app->user('test'));

		$this->assertCount(0, $changes->read('files'));
		$this->assertCount(0, $changes->read('pages'));
		$this->assertCount(0, $changes->read('users'));
	}

	public function testUntrackDisabledUuids(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'uuid' => false
				]
			]
		]);

		$changes = new Changes();

		$changes->track($this->app->page('test'));
		$changes->track($this->app->file('test/test.jpg'));
		$changes->track($this->app->user('test'));

		$this->assertCount(1, $changes->read('files'));
		$this->assertCount(1, $changes->read('pages'));
		$this->assertCount(1, $changes->read('users'));

		$changes->untrack($this->app->page('test'));
		$changes->untrack($this->app->file('test/test.jpg'));
		$changes->untrack($this->app->user('test'));

		$this->assertCount(0, $changes->read('files'));
		$this->assertCount(0, $changes->read('pages'));
		$this->assertCount(0, $changes->read('users'));
	}

	public function testUpdate(): void
	{
		$changes = new Changes();

		$changes->update('files', [
			$this->app->file('test/test.jpg')->uuid()->toString(),
		]);

		$changes->update('pages', [
			$this->app->page('test')->uuid()->toString(),
		]);

		$changes->update('users', [
			$this->app->user('test')->uuid()->toString()
		]);

		$this->assertCount(1, $changes->read('files'));
		$this->assertCount(1, $changes->read('pages'));
		$this->assertCount(1, $changes->read('users'));

		$changes->update('files', []);
		$changes->update('pages', []);
		$changes->update('users', []);

		$this->assertCount(0, $changes->read('files'));
		$this->assertCount(0, $changes->read('pages'));
		$this->assertCount(0, $changes->read('users'));
	}

	public function testUsers(): void
	{
		$this->app->cache('changes')->set('users', $cache = [
			'user://test'
		]);

		$changes = new Changes();

		// in cache, but changes don't exist in reality
		$this->assertCount(0, $changes->users());
		$this->assertInstanceOf(Users::class, $changes->users());
		$this->assertSame([], $this->app->cache('changes')->get('users'));

		// in cache and changes exist in reality
		$this->app->user('test')->version('latest')->save([]);
		$this->app->user('test')->version('changes')->save([]);

		$this->assertSame($cache, $this->app->cache('changes')->get('users'));
		$this->assertCount(1, $changes->users());
		$this->assertInstanceOf(Users::class, $changes->users());
		$this->assertSame('test', $changes->users()->first()->id());

		// no cache entry, read returns []
		$this->app->cache('changes')->flush();
		$changes = new Changes();
		$result  = $changes->users();
		$this->assertInstanceOf(Users::class, $result);
		$this->assertCount(0, $result);
	}
}
