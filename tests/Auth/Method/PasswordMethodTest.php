<?php

namespace Kirby\Auth\Method;

use Kirby\Auth\Auth;
use Kirby\Auth\Challenges;
use Kirby\Auth\Method;
use Kirby\Auth\Status;
use Kirby\Cms\User;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Panel\Ui\Component;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

#[CoversClass(Method::class)]
#[CoversClass(PasswordMethod::class)]
class PasswordMethodTest extends TestCase
{
	public function testAuthenticate(): void
	{
		$login = [];
		$user  = $this->createStub(User::class);
		$user->method('loginPasswordless')
			->willReturnCallback(function ($options) use (&$login): void {
				$login[] = $options;
			});

		$validate = null;
		$auth     = $this->createStub(Auth::class);
		$auth->method('validatePassword')
			->willReturnCallback(function (...$args) use (&$validate, $user) {
				$validate = $args;
				return $user;
			});
		$auth->method('createChallenge')
			->willReturnCallback(function (): void {
				throw new RuntimeException('createChallenge should not be called');
			});

		$method = new PasswordMethod(auth: $auth, type: 'password');
		$result = $method->authenticate('marge@simpsons.com', 'springfield123', true);

		$this->assertInstanceOf(User::class, $result);
		$this->assertSame($user, $result);
		$this->assertSame(['marge@simpsons.com', 'springfield123'], $validate);
		$this->assertSame([[
			'createMode' => 'cookie',
			'long'       => true
		]], $login);
	}

	public function testAuthenticateWith2FA(): void
	{
		$status       = $this->createStub(Status::class);
		$user         = $this->createConfiguredStub(User::class, [
			'email' => 'marge@simpsons.com'
		]);
		$validate     = null;
		$challenge    = null;
		$auth         = $this->createStub(Auth::class);
		$auth->method('validatePassword')
			->willReturnCallback(function (...$args) use (&$validate, $user) {
				$validate = $args;
				return $user;
			});
		$auth->method('createChallenge')
			->willReturnCallback(function (...$args) use (&$challenge, $status) {
				$challenge = $args;
				return $status;
			});

		$method = new PasswordMethod(auth: $auth, type: 'password', options: ['2fa' => true]);
		$result = $method->authenticate('marge@simpsons.com', 'springfield123');

		$this->assertSame($status, $result);
		$this->assertSame(['marge@simpsons.com', 'springfield123'], $validate);
		$this->assertSame(['marge@simpsons.com', false, '2fa'], $challenge);
	}

	public function testAuthenticateWithoutEmail(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Missing email');

		$auth   = $this->createStub(Auth::class);
		$method = new PasswordMethod(auth: $auth, type: 'password');
		$method->authenticate(null, 'secret123');
	}

	public function testAuthenticateWithoutPassword(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Missing password');

		$auth   = $this->createStub(Auth::class);
		$method = new PasswordMethod(auth: $auth, type: 'password');
		$method->authenticate('marge@simpsons.com');
	}

	public function testAuthenticateWithoutSecondFactor(): void
	{
		$login = [];
		$user  = $this->createStub(User::class);
		$user->method('loginPasswordless')
			->willReturnCallback(function ($options) use (&$login): void {
				$login[] = $options;
			});

		$validate   = null;
		$challenges = $this->createStub(Challenges::class);
		$challenges->method('hasAvailable')->willReturn(false);

		$auth = $this->createStub(Auth::class);
		$auth->method('validatePassword')
			->willReturnCallback(function (...$args) use (&$validate, $user) {
				$validate = $args;
				return $user;
			});
		$auth->method('challenges')->willReturn($challenges);
		$auth->method('createChallenge')
			->willReturnCallback(function (): void {
				throw new RuntimeException('createChallenge should not be called');
			});

		// 2FA is not enforced and the user has no second factor
		$method = new PasswordMethod(auth: $auth, type: 'password');
		$result = $method->authenticate('marge@simpsons.com', 'springfield123', true);

		$this->assertInstanceOf(User::class, $result);
		$this->assertSame($user, $result);
		$this->assertSame(['marge@simpsons.com', 'springfield123'], $validate);
		$this->assertSame([[
			'createMode' => 'cookie',
			'long'       => true
		]], $login);
	}

	public function testAuthenticateWithSecondFactor(): void
	{
		$status       = $this->createStub(Status::class);
		$user         = $this->createConfiguredStub(User::class, [
			'email' => 'marge@simpsons.com'
		]);
		$validate     = null;
		$challenge    = null;
		$challenges   = $this->createStub(Challenges::class);
		$challenges->method('hasAvailable')->willReturn(true);

		$auth = $this->createStub(Auth::class);
		$auth->method('validatePassword')
			->willReturnCallback(function (...$args) use (&$validate, $user) {
				$validate = $args;
				return $user;
			});
		$auth->method('challenges')->willReturn($challenges);
		$auth->method('createChallenge')
			->willReturnCallback(function (...$args) use (&$challenge, $status) {
				$challenge = $args;
				return $status;
			});

		// 2FA is not enforced, but the user opted into a second factor
		$method = new PasswordMethod(auth: $auth, type: 'password');
		$result = $method->authenticate('marge@simpsons.com', 'springfield123');

		$this->assertSame($status, $result);
		$this->assertSame(['marge@simpsons.com', 'springfield123'], $validate);
		$this->assertSame(['marge@simpsons.com', false, '2fa'], $challenge);
	}

	public function testForm(): void
	{
		$auth   = $this->createStub(Auth::class);
		$method = new PasswordMethod(auth: $auth, type: 'password');
		$form   = $method->form();

		$this->assertInstanceOf(Component::class, $form);

		$rendered = $form->render();
		$this->assertSame('k-login-password-method-form', $rendered['component']);
		$this->assertSame('key', $rendered['props']['submit']['icon']);
		$this->assertSame('Log in', $rendered['props']['submit']['label']);
	}

	public function testIcon(): void
	{
		$auth = $this->createStub(Auth::class);
		$icon = (new PasswordMethod(auth: $auth, type: 'password'))->icon();
		$this->assertSame('key', $icon);
	}

	public function testIsEnabled(): void
	{
		$auth = $this->createStub(Auth::class);
		$this->assertTrue((new PasswordMethod(auth: $auth, type: 'password'))->isEnabled());
	}

	public function testOptions(): void
	{
		$auth   = $this->createStub(Auth::class);
		$method = new PasswordMethod(auth: $auth, type: 'password', options: ['2fa' => true]);

		$this->assertSame(['2fa' => true], $method->options());
	}

	public function testSettings(): void
	{
		$user     = new User(['id' => 'test', 'email' => 'test@getkirby.com']);
		$auth     = $this->createStub(Auth::class);
		$settings = (new PasswordMethod(auth: $auth, type: 'password'))->settings($user);
		$this->assertCount(1, $settings);
	}
}
