<?php

namespace Kirby\Content;

use Kirby\Cms\App;
use Kirby\Cms\Language;
use Kirby\Cms\User;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Lock::class)]
class LockTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'test'
					]
				]
			],
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'id'    => 'admin',
				],
				[
					'email' => 'editor@getkirby.com',
					'id'    => 'editor',
				]
			]
		]);
	}

	protected function createChangesVersion(
		Language|string $language = 'default'
	): Version {
		$version = new Version(
			model: $this->app->page('test'),
			id: VersionId::changes()
		);

		$version->create([
			'title' => 'Test'
		], $language);

		return $version;
	}

	protected function createLatestVersion(
		Language|string $language = 'default'
	): Version {
		$latest = new Version(
			model: $this->app->page('test'),
			id: VersionId::latest()
		);

		$latest->create([
			'title' => 'Test'
		], $language);

		return $latest;
	}

	public function testForWithAuthenticatedUser(): void
	{
		$this->app->impersonate('admin');

		$latest  = $this->createLatestVersion();
		$changes = $this->createChangesVersion();
		$lock    = Lock::for($changes);

		$this->assertTrue($lock->isActive());
		$this->assertFalse($lock->isLocked());
		$this->assertSame($this->app->user('admin'), $lock->user());
	}

	public function testForWithDifferentUser(): void
	{
		// create the version with the admin user
		$this->app->impersonate('admin');

		$latest  = $this->createLatestVersion();
		$changes = $this->createChangesVersion();

		// switch to a different user to simulate locked content
		$this->app->impersonate('editor');

		$lock = Lock::for($changes);

		$this->assertTrue($lock->isActive());
		$this->assertTrue($lock->isLocked());
		$this->assertSame($this->app->user('admin'), $lock->user());
	}

	public function testForWithLanguageWildcard(): void
	{
		$this->app = $this->app->clone([
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de'
				]
			]
		]);

		// create the version with the admin user
		$this->app->impersonate('admin');

		$this->createLatestVersion('en');
		$this->createLatestVersion('de');

		$this->createChangesVersion('de');

		// switch to a different user to simulate locked content
		$this->app->impersonate('editor');

		$changes = $this->app->page('test')->version('changes');
		$lock    = Lock::for($changes, '*');

		$this->assertSame('admin', $lock->user()->id());
	}

	public function testForWithLanguageWildcardNoActiveLocked(): void
	{
		$this->app = $this->app->clone([
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de'
				]
			]
		]);

		$this->app->impersonate('admin');

		// admin has an unsaved draft in the current (en) language only;
		// the de version intentionally does not exist
		$this->createLatestVersion('en');
		$this->createChangesVersion('en');

		$changes = $this->app->page('test')->version('changes');
		$lock    = $changes->lock('*');

		// nothing is locked (admin is the current user), so the wildcard
		// must fall back to the current language's lock and not to an
		// arbitrary last-iterated language (de) without a version
		$this->assertFalse($lock->isLocked());
		$this->assertSame('admin', $lock->user()->id());
		$this->assertNotNull($lock->modified());

		// switching the current language to de (no draft there) must be
		// reflected in the fallback as well
		$this->app->setCurrentLanguage('de');
		$lock = $changes->lock('*');

		$this->assertFalse($lock->isLocked());
		$this->assertNull($lock->modified());
	}

	public function testForWithoutUser(): void
	{
		// create the version with the admin user
		$this->app->impersonate('admin');

		$latest = $this->createLatestVersion();
		$lock   = Lock::for($latest);

		$this->assertNull($lock->user());
	}

	public function testIsActive(): void
	{
		// just modified
		$lock = new Lock(
			modified: time()
		);

		$this->assertTrue($lock->isActive());
	}

	public function testIsActiveWithOldModificationTimestamp(): void
	{
		// create a lock that has not been modified for 20 minutes
		$lock = new Lock(
			modified: time() - 60 * 20
		);

		$this->assertFalse($lock->isActive());
	}

	public function testIsActiveWithoutModificationTimestamp(): void
	{
		// a lock without modification time should also be inactive
		$lock = new Lock();
		$this->assertFalse($lock->isActive());
	}

	public function testIsEnabled(): void
	{
		$this->assertTrue(Lock::isEnabled());
	}

	public function testIsEnabledWhenDisabled(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'locking' => false,
				]
			]
		]);

		$this->assertFalse(Lock::isEnabled());
	}

	public function testIsLocked(): void
	{
		$lock = new Lock();
		$this->assertFalse($lock->isLocked());
	}

	public function testIsLockedWhenDisabled(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'locking' => false
				]
			]
		]);

		$this->app->impersonate('admin');

		$lock = new Lock(
			modified: time(),
			user: $this->app->user('editor')
		);

		$this->assertFalse($lock->isLocked());
	}

	public function testIsLockedWithCurrentUser(): void
	{
		$this->app->impersonate('admin');

		$lock = new Lock(
			modified: time(),
			user: $this->app->user('admin')
		);

		$this->assertFalse($lock->isLocked());
	}

	public function testIsLockedWithDifferentUser(): void
	{
		$this->app->impersonate('admin');

		$lock = new Lock(
			modified: time(),
			user: $this->app->user('editor')
		);

		$this->assertTrue($lock->isLocked());
	}

	public function testIsLockedWithDifferentUserAndOldTimestamp(): void
	{
		$this->app->impersonate('admin');

		$lock = new Lock(
			modified: time() - 60 * 20,
			user: $this->app->user('editor')
		);

		$this->assertFalse($lock->isLocked());
	}

	public function testModified(): void
	{
		$lock = new Lock(
			modified: $modified = time()
		);

		$this->assertSame($modified, $lock->modified());
		$this->assertSame(date('c', $modified), $lock->modified('c'));
	}

	public function testToArray(): void
	{
		$this->app->impersonate('kirby');

		$lock = new Lock(
			user: $this->app->user('editor'),
			modified: $modified = time()
		);

		$this->assertSame([
			'isLocked' => true,
			'modified' => date('c', $modified),
			'user'     => [
				'id'    => 'editor',
				'email' => 'editor@getkirby.com'
			]
		], $lock->toArray());
	}

	public function testToArrayWithUnlistableUser(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				[
					'name'        => 'restricted',
					'permissions' => [
						'users' => ['list' => false]
					]
				]
			],
			'users' => [
				[
					'email' => 'admin@getkirby.com',
					'id'    => 'admin',
				],
				[
					'email' => 'editor@getkirby.com',
					'id'    => 'editor',
					'role'  => 'restricted',
				],
			]
		]);

		$this->app->impersonate('editor');

		$lock = new Lock(
			user: $this->app->user('admin'),
			modified: $modified = time()
		);

		$this->assertSame([
			'isLocked' => true,
			'modified' => date('c', $modified),
			'user'     => [
				'id'    => null,
				'email' => null
			]
		], $lock->toArray());
	}

	public function testUser(): void
	{
		$lock = new Lock(
			user: $user = $this->app->user('admin')
		);

		$this->assertSame($user, $lock->user());
	}

	public function testUserWithoutUser(): void
	{
		$lock = new Lock();
		$this->assertNull($lock->user());
	}
}
