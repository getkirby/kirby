<?php

namespace Kirby\Email;

use Kirby\Exception\InvalidArgumentException;
use PHPMailer\PHPMailer\PHPMailer as Mailer;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(PHPMailer::class)]
class PHPMailerTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';

	protected function createEmail($props = [], $mailer = PHPMailer::class)
	{
		return parent::createEmail($props, $mailer);
	}

	protected function compose(PHPMailer $email): Mailer
	{
		return new ReflectionMethod(PHPMailer::class, 'compose')->invoke($email);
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
				static::FIXTURES . '/test.jpg'
			]
		]);

		$mailer = $this->compose($email);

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
				static::FIXTURES . '/test.jpg',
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

		$this->assertSame('Changed', $this->compose($email)->Subject);

		// without returning the instance
		$email = $this->createEmail([
			'beforeSend' => function (Mailer $mailer): void {
				$mailer->Subject = 'Changed';
			}
		]);

		$this->assertSame('Changed', $this->compose($email)->Subject);
	}

	public function testComposeBeforeSendInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('"beforeSend" option return should be instance of PHPMailer\PHPMailer\PHPMailer class');

		$email = $this->createEmail([
			'beforeSend' => fn (Mailer $mailer) => 'yay'
		]);

		$this->compose($email);
	}

	public function testComposeSmtp(): void
	{
		$mailer = $this->compose($this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'host'     => 'mail.getkirby.com',
				'port'     => 465,
				'security' => 'ssl',
				'auth'     => true,
				'username' => 'test@test.com',
				'password' => 'randomString',
			]
		]));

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
		$mailer = $this->compose($this->createEmail([
			'transport' => [
				'type' => 'smtp'
			]
		]));

		$this->assertSame('smtp', $mailer->Mailer);
		$this->assertNull($mailer->Host);
		$this->assertFalse($mailer->SMTPAuth);
		$this->assertNull($mailer->Username);
		$this->assertNull($mailer->Password);
		$this->assertSame('ssl', $mailer->SMTPSecure);
		$this->assertSame(465, $mailer->Port);
	}

	public function testComposeSmtpSecurity(): void
	{
		// no port: STARTTLS on its default port
		$mailer = $this->compose($this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true
			]
		]));

		$this->assertSame('tls', $mailer->SMTPSecure);
		$this->assertSame(587, $mailer->Port);

		$mailer = $this->compose($this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true,
				'port'     => 587
			]
		]));

		$this->assertSame('tls', $mailer->SMTPSecure);
		$this->assertSame(587, $mailer->Port);

		$mailer = $this->compose($this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true,
				'port'     => 465
			]
		]));

		$this->assertSame('ssl', $mailer->SMTPSecure);
		$this->assertSame(465, $mailer->Port);
	}

	public function testComposeSmtpSecurityInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Could not automatically detect the "security" protocol from the "port" option, please set it explicitly to "tls" or "ssl".');

		$this->compose($this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true,
				'port'     => 1234
			]
		]));
	}

	public function testComposeText(): void
	{
		$mailer = $this->compose($this->createEmail());

		$this->assertSame('text/plain', $mailer->ContentType);
		$this->assertSame('We will never reply', $mailer->Body);
		$this->assertSame('', $mailer->AltBody);
	}
}
