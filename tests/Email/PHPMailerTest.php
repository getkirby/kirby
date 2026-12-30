<?php

namespace Kirby\Email;

use Kirby\Exception\InvalidArgumentException;
use PHPMailer\PHPMailer\PHPMailer as Mailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

#[CoversClass(PHPMailer::class)]
class PHPMailerTest extends TestCase
{
	protected function compose(PHPMailer $sender, Email $email): Mailer
	{
		return new ReflectionMethod(PHPMailer::class, 'compose')->invoke($sender, $email);
	}

	public function testCompose(): void
	{
		$email = $this->createEmail([
			'from'        => 'no-reply@supercompany.com',
			'fromName'    => 'Super Company NoReply',
			'to'          => 'someone@gmail.com',
			'replyTo'     => 'reply@supercompany.com',
			'replyToName' => 'Super Company Reply',
			'subject'     => 'Thank you for your contact request',
			'cc'          => [
				'marketing@supercompany.com',
				'sales@supercompany.com' => 'Super Company Sales'
			],
			'bcc' => [
				'support@supercompany.com' => 'Super Company Support'
			],
			'body' => [
				'text' => 'We will never reply',
				'html' => '<strong>We will never reply</strong>',
			],
			'attachments' => [
				static::FIXTURES . '/files/test.jpg'
			]
		]);

		$mailer = $this->compose(new PHPMailer(), $email);

		$this->assertSame('mail', $mailer->Mailer);
		$this->assertSame('no-reply@supercompany.com', $mailer->From);
		$this->assertSame('Super Company NoReply', $mailer->FromName);
		$this->assertSame([['someone@gmail.com', '']], $mailer->getToAddresses());
		$this->assertSame([
			['reply@supercompany.com', 'Super Company Reply']
		], $mailer->getReplyToAddresses());
		$this->assertSame('Thank you for your contact request', $mailer->Subject);
		$this->assertSame('UTF-8', $mailer->CharSet);
		$this->assertSame('text/html', $mailer->ContentType);
		$this->assertSame('<strong>We will never reply</strong>', $mailer->Body);
		$this->assertSame('We will never reply', $mailer->AltBody);
		$this->assertSame([
			['marketing@supercompany.com', ''],
			['sales@supercompany.com', 'Super Company Sales']
		], $mailer->getCcAddresses());
		$this->assertSame([
			['support@supercompany.com', 'Super Company Support']
		], $mailer->getBccAddresses());
		$this->assertSame([
			[
				static::FIXTURES . '/files/test.jpg',
				'test.jpg',
				'test.jpg',
				'base64',
				'image/jpeg',
				false,
				'attachment',
				'test.jpg',
			]
		], $mailer->getAttachments());
	}

	public function testComposeBeforeSend(): void
	{
		$email = $this->createEmail([
			'beforeSend' => function (Mailer $mailer) {
				$mailer->Subject = 'Changed';
				return $mailer;
			}
		]);

		$this->assertSame('Changed', $this->compose(new PHPMailer(), $email)->Subject);

		// without returning the instance
		$email = $this->createEmail([
			'beforeSend' => function (Mailer $mailer): void {
				$mailer->Subject = 'Changed';
			}
		]);

		$this->assertSame('Changed', $this->compose(new PHPMailer(), $email)->Subject);
	}

	public function testComposeBeforeSendInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The "beforeSend" callback must return a PHPMailer\PHPMailer\PHPMailer instance or null');

		$email = $this->createEmail([
			'beforeSend' => fn (Mailer $mailer) => 'yay'
		]);

		$this->compose(new PHPMailer(), $email);
	}

	public function testComposeBeforeSendScope(): void
	{
		$email = $this->createEmail([
			'beforeSend' => function (Mailer $mailer) use (&$scope, &$host): void {
				$scope = $this;
				$host  = $mailer->Host;

				$mailer->Host = 'override.getkirby.com';
			}
		]);

		$mailer = $this->compose(new PHPMailer(type: 'smtp', host: 'mail.getkirby.com'), $email);

		// bound to the email and called with the configured instance
		$this->assertSame($email, $scope);
		$this->assertSame('mail.getkirby.com', $host);
		$this->assertSame('override.getkirby.com', $mailer->Host);
	}

	public function testComposeSmtp(): void
	{
		$sender = new PHPMailer(
			type: 'smtp',
			host: 'mail.getkirby.com',
			port: 465,
			security: 'ssl',
			auth: true,
			username: 'test@test.com',
			password: 'randomString'
		);

		$mailer = $this->compose($sender, $this->createEmail());

		$this->assertSame('smtp', $mailer->Mailer);
		$this->assertSame('mail.getkirby.com', $mailer->Host);
		$this->assertTrue($mailer->SMTPAuth);
		$this->assertSame('test@test.com', $mailer->Username);
		$this->assertSame('randomString', $mailer->Password);
		$this->assertSame('ssl', $mailer->SMTPSecure);
		$this->assertSame(465, $mailer->Port);
	}

	public function testComposeSmtpDefaults(): void
	{
		$mailer = $this->compose(new PHPMailer(type: 'smtp'), $this->createEmail());

		$this->assertSame('smtp', $mailer->Mailer);
		$this->assertSame('localhost', $mailer->Host);
		$this->assertFalse($mailer->SMTPAuth);
		$this->assertSame('', $mailer->Username);
		$this->assertSame('', $mailer->Password);
		$this->assertSame('ssl', $mailer->SMTPSecure);
		$this->assertSame(465, $mailer->Port);
	}

	public static function securityProvider(): array
	{
		return [
			'ssl'             => ['ssl', null, 'ssl', 465],
			'ssl with port'   => ['ssl', 2465, 'ssl', 2465],
			'tls'             => ['tls', null, 'tls', 587],
			'tls with port'   => ['tls', 2525, 'tls', 2525],
			'none'            => [false, null, '', 25],
			'detect'          => [true, null, 'tls', 587],
			'detect from 587' => [true, 587, 'tls', 587],
			'detect from 465' => [true, 465, 'ssl', 465],
		];
	}

	#[DataProvider('securityProvider')]
	public function testComposeSmtpSecurity(
		string|bool $security,
		int|null $port,
		string $expectedSecurity,
		int $expectedPort
	): void {
		$sender = new PHPMailer(
			type: 'smtp',
			port: $port,
			security: $security
		);

		$mailer = $this->compose($sender, $this->createEmail());

		$this->assertSame($expectedSecurity, $mailer->SMTPSecure);
		$this->assertSame($expectedPort, $mailer->Port);
	}

	public function testComposeSmtpSecurityInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Could not automatically detect the "security" protocol from the "port" option, please set it explicitly to "tls" or "ssl".');

		$sender = new PHPMailer(
			type: 'smtp',
			security: true,
			port: 1234
		);

		$this->compose($sender, $this->createEmail());
	}

	public function testComposeText(): void
	{
		$mailer = $this->compose(new PHPMailer(), $this->createEmail());

		$this->assertSame('text/plain', $mailer->ContentType);
		$this->assertSame('We will never reply', $mailer->Body);
		$this->assertSame('', $mailer->AltBody);
	}
}
