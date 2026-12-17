<?php

namespace Kirby\Auth\Challenge;

use Kirby\Auth\Challenge;
use Kirby\Auth\Pending;
use Kirby\Auth\TestCase;
use Kirby\Cms\User;
use Kirby\Email\Email;
use Kirby\Filesystem\F;
use Kirby\Panel\Ui\Component;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Challenge::class)]
#[CoversClass(EmailChallenge::class)]
class EmailChallengeTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/../fixtures';
	public const string TMP = KIRBY_TMP_DIR . '/Auth.EmailChallenge';

	protected static string $password;

	protected User $user;

	public static function setUpBeforeClass(): void
	{
		self::$password = User::hashPassword('123456');
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->app = $this->app->clone([
			'site' => [
				'content' => [
					'title' => 'Test Site'
				]
			],
			'users' => [
				[
					'email' => 'marge@simpsons.com',
					'id'    => 'marge',
				],
				[
					'email'    => 'bart@simpsons.com',
					'language' => 'de'
				]
			]
		]);

		$this->user = $this->app->user('marge');
	}

	public function testCreate(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 7.3 * 60);
		$pending   = $challenge->create();

		$this->assertCount(1, Email::$emails);

		$email = Email::$emails[0];

		$this->assertSame('noreply@getkirby.com', $email->from());
		$this->assertSame('Test Site', $email->fromName());
		$this->assertSame(['marge@simpsons.com' => ''], $email->to());
		$this->assertSame('Your login code', $email->subject());

		$body  = $email->body()->text();
		preg_match('/[0-9]{3} [0-9]{3}/', $body, $code);
		$this->assertNotEmpty($code[0]);
		$code = str_replace(' ', '', $code[0]);
		$this->assertTrue(password_verify($code, $pending->secret()));

		$this->assertStringContainsString('login code', $body);
		$this->assertStringContainsString('7 minutes', $body);

		$pending2 = $challenge->create();
		$this->assertNotSame($pending->secret(), $pending2->secret());
	}

	public function testCreate2FA(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', '2fa', 7.3 * 60);
		$pending   = $challenge->create();

		$this->assertCount(1, Email::$emails);

		$email = Email::$emails[0];

		$this->assertSame('Your login code', $email->subject());

		$body  = $email->body()->text();
		preg_match('/[0-9]{3} [0-9]{3}/', $body, $code);
		$this->assertNotEmpty($code[0]);
		$code = str_replace(' ', '', $code[0]);
		$this->assertTrue(password_verify($code, $pending->secret()));

		$this->assertStringContainsString('login code', $body);
		$this->assertStringContainsString('7 minutes', $body);
	}

	public function testCreateCustom(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'auth.challenge.email.from'     => 'test@example.com',
				'auth.challenge.email.fromName' => 'Test',
				'auth.challenge.email.subject'  => 'Custom subject'
			],
			'templates' => [
				'emails/auth/login' => static::FIXTURES . '/auth.email.text.php'
			]
		]);

		$user = $this->app->user('bart@simpsons.com');
		$challenge = new EmailChallenge($user, 'email', 'login', 7.3 * 60);
		$challenge->create();

		$email = Email::$emails[0];

		$this->assertSame('test@example.com', $email->from());
		$this->assertSame('Test', $email->fromName());
		$this->assertSame('Custom subject', $email->subject());
		$this->assertStringContainsString(
			"bart@simpsons.com\nTest Site\n7\n",
			$email->body()->text()
		);
	}

	public function testCreateCustomHtml(): void
	{
		$this->app = $this->app->clone([
			'templates' => [
				'emails/auth/login'      => static::FIXTURES . '/auth.email.text.php',
				'emails/auth/login.html' => static::FIXTURES . '/auth.email.html.php'
			]
		]);

		$user = $this->app->user('marge@simpsons.com');
		$challenge = new EmailChallenge($user, 'email', 'login', 7.3 * 60);
		$challenge->create();

		$email = Email::$emails[0];

		$this->assertSame('noreply@getkirby.com', $email->from());
		$this->assertSame('Test Site', $email->fromName());
		$this->assertSame('Your login code', $email->subject());
		$this->assertStringContainsString(
			"marge@simpsons.com\nTest Site\n7\n",
			$email->body()->text()
		);
		$this->assertStringContainsString(
			"HTML: marge@simpsons.com\nTest Site\n7\n",
			$email->body()->html()
		);
	}

	public function testCreateCustomTextFromPlugin(): void
	{
		$this->app = $this->app->clone([
			'templates' => [
				'emails/auth/login.text' => static::FIXTURES . '/auth.email.text.php'
			]
		]);

		$user = $this->app->user('marge@simpsons.com');
		$challenge = new EmailChallenge($user, 'email', 'login', 7.3 * 60);
		$challenge->create();

		$this->assertStringContainsString(
			"marge@simpsons.com\nTest Site\n7\n",
			Email::$emails[0]->body()->text()
		);
	}

	public function testCreateCustomTextFromSite(): void
	{
		F::copy(
			static::FIXTURES . '/auth.email.text.php',
			static::TMP . '/site/templates/emails/auth/login.text.php'
		);

		$challenge = new EmailChallenge($this->user, 'email', 'login', 7.3 * 60);
		$challenge->create();

		$this->assertStringContainsString(
			"marge@simpsons.com\nTest Site\n7\n",
			Email::$emails[0]->body()->text()
		);
	}

	public function testCreatePasswordReset(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'password-reset', 7.3 * 60);
		$pending   = $challenge->create();

		$this->assertCount(1, Email::$emails);

		$email = Email::$emails[0];

		$this->assertSame('Your password reset code', $email->subject());

		$body  = $email->body()->text();
		preg_match('/[0-9]{3} [0-9]{3}/', $body, $code);
		$this->assertNotEmpty($code[0]);
		$code = str_replace(' ', '', $code[0]);
		$this->assertTrue(password_verify($code, $pending->secret()));

		$this->assertStringContainsString('password reset code', $body);
		$this->assertStringContainsString('7 minutes', $body);
	}

	public function testCreateResetUserLanguage(): void
	{
		$user = $this->app->user('bart@simpsons.com');
		$challenge = new EmailChallenge($user, 'email', 'password-reset', 7.3 * 60);
		$challenge->create();

		$email = Email::$emails[0];
		$this->assertSame('Dein Anmeldecode', $email->subject());
	}

	public function testForm(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 600);
		$pending   = new Pending();
		$form      = $challenge->form($pending);

		$this->assertInstanceOf(Component::class, $form);

		$rendered = $form->render();
		$this->assertSame('k-login-email-challenge-form', $rendered['component']);
		$this->assertSame('check', $rendered['props']['submit']['icon']);
		$this->assertSame('Log in', $rendered['props']['submit']['label']);
		$this->assertSame('marge@simpsons.com', $rendered['props']['user']);
	}

	public function testIsAvailable(): void
	{
		$this->assertTrue((new EmailChallenge($this->user, 'email', 'login', 600))->isAvailable());
		$this->assertTrue((new EmailChallenge($this->user, 'email', 'password-reset', 600))->isAvailable());
	}

	public function testIsAvailable2FA(): void
	{
		// as a second factor, the challenge is opt-in per user
		$this->assertFalse((new EmailChallenge($this->user, 'email', '2fa', 600))->isAvailable());

		$this->app->impersonate('kirby');
		$user = $this->user->changeSecret('email', true);

		$this->assertTrue((new EmailChallenge($user, 'email', '2fa', 600))->isAvailable());
	}

	public function testIsAvailable2FAEnforced(): void
	{
		// enforced 2FA needs a factor for every user, so email stays
		// available for those who have not opted in
		$this->app = $this->app->clone([
			'options' => [
				'auth' => [
					'methods' => ['password' => ['2fa' => true]]
				]
			]
		]);

		$user = $this->app->user('marge');
		$this->assertTrue((new EmailChallenge($user, 'email', '2fa', 600))->isAvailable());
	}

	public function testIsAvailable2FAWithoutOptIn(): void
	{
		// the opt-in must not be satisfied by any other truthy value
		$this->app->impersonate('kirby');
		$user = $this->user->changeSecret('email', 'yes');

		$this->assertFalse((new EmailChallenge($user, 'email', '2fa', 600))->isAvailable());
	}

	public function testIsEnabled(): void
	{
		$this->assertTrue(EmailChallenge::isEnabled($this->app->auth(), 'email'));
	}

	public function testIsSingleUse(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 600);
		$this->assertFalse($challenge->isSingleUse());
	}

	public function testMode(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'password-reset', 900);
		$this->assertSame('password-reset', $challenge->mode());
	}

	public function testSettings(): void
	{
		$settings = (new EmailChallenge($this->user, 'email', '2fa', 600))->settings();
		$this->assertCount(1, $settings);

		$props = $settings[0]->render()['props'];
		$this->assertSame('email-unread', $props['icon']);
		$this->assertSame(
			$this->user->panel()->url(true) . '/security/challenge/email',
			$props['drawer']
		);
	}

	public function testTimeout(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'password-reset', 900);
		$this->assertSame(900, $challenge->timeout());
	}

	public function testUser(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'password-reset', 900);
		$this->assertSame($this->user, $challenge->user());
	}

	public function testVerify(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 600);
		$data      = new Pending(secret: self::$password);

		$this->assertTrue($challenge->verify('123456', $data));
		$this->assertTrue($challenge->verify('123 456', $data));
		$this->assertTrue($challenge->verify(123456, $data));
	}

	public function testVerifyMismatch(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 600);
		$data      = new Pending(secret: self::$password);

		$this->assertFalse($challenge->verify('654 321', $data));
	}

	public function testVerifyWithInvalidHash(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 600);
		$data      = new Pending(secret: null);

		$this->assertFalse($challenge->verify('1234', $data));
	}

	public function testVerifyWithInvalidInput(): void
	{
		$challenge = new EmailChallenge($this->user, 'email', 'login', 600);
		$data      = new Pending(secret: self::$password);

		$this->assertFalse($challenge->verify(null, $data));
		$this->assertFalse($challenge->verify(['123456'], $data));
	}
}
