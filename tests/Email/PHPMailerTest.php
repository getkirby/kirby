<?php

namespace Kirby\Email;

use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PHPMailer::class)]
class PHPMailerTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/files';

	protected function createEmail($props = [], $mailer = PHPMailer::class)
	{
		return parent::createEmail($props, $mailer);
	}

	public function testBeforeSendInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"beforeSend" option return should be instance of PHPMailer\PHPMailer\PHPMailer class');

		$email = $this->createEmail([
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'beforeSend' => function (\PHPMailer\PHPMailer\PHPMailer $mailer): string {
				return 'yay';
			}
		], PHPMailer::class);

		$this->assertFalse($email->isSent());
		$email->send(true);
	}

	public function testProperties(): void
	{
		$phpunit = $this;
		$fixtures = static::FIXTURES;
		$beforeSend = false;

		$email = $this->createEmail([
			'from' => 'no-reply@supercompany.com',
			'fromName' => 'Super Company NoReply',
			'to' => 'someone@gmail.com',
			'replyTo' => 'reply@supercompany.com',
			'replyToName' => 'Super Company Reply',
			'subject' => 'Thank you for your contact request',
			'cc' => [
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
			],
			'beforeSend' => function (\PHPMailer\PHPMailer\PHPMailer $mailer) use ($phpunit, &$beforeSend, $fixtures): void {
				$phpunit->assertInstanceOf('PHPMailer\PHPMailer\PHPMailer', $mailer);
				$phpunit->assertSame('mail', $mailer->Mailer);
				$phpunit->assertSame('no-reply@supercompany.com', $mailer->From);
				$phpunit->assertSame('Super Company NoReply', $mailer->FromName);
				$phpunit->assertSame([['someone@gmail.com', '']], $mailer->getToAddresses());
				$phpunit->assertSame([
					['reply@supercompany.com', 'Super Company Reply']
				], $mailer->getReplyToAddresses());
				$phpunit->assertSame('text/html', $mailer->ContentType);
				$phpunit->assertSame('<strong>We will never reply</strong>', $mailer->Body);
				$phpunit->assertSame('We will never reply', $mailer->AltBody);
				$phpunit->assertSame([
					['marketing@supercompany.com', ''],
					['sales@supercompany.com', 'Super Company Sales']
				], $mailer->getCcAddresses());
				$phpunit->assertSame([
					['support@supercompany.com', 'Super Company Support']
				], $mailer->getBccAddresses());
				$phpunit->assertSame([
					[
						$fixtures . '/test.jpg',
						'test.jpg',
						'test.jpg',
						'base64',
						'image/jpeg',
						false,
						'attachment',
						'test.jpg',
					]
				], $mailer->getAttachments());

				$beforeSend = true;
			}
		], PHPMailer::class);

		$this->assertFalse($beforeSend);
		$this->assertFalse($email->isSent());
		$email->send(true);
		$this->assertTrue($email->isSent());
		$this->assertTrue($beforeSend);
	}

	public function testSend(): void
	{
		$email = $this->createEmail([
			'to' => 'test@test.com'
		]);
		$this->assertFalse($email->isSent());
		$email->send(true);
		$this->assertTrue($email->isSent());
	}

	public function testSMTPTransportDefaults(): void
	{
		$phpunit = $this;
		$beforeSend = false;

		$email = $this->createEmail([
			'transport' => [
				'type' => 'smtp'
			],
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'beforeSend' => function (\PHPMailer\PHPMailer\PHPMailer $mailer) use ($phpunit, &$beforeSend): void {
				$phpunit->assertInstanceOf('PHPMailer\PHPMailer\PHPMailer', $mailer);
				$phpunit->assertSame('smtp', $mailer->Mailer);
				$phpunit->assertNull($mailer->Host);
				$phpunit->assertFalse($mailer->SMTPAuth);
				$phpunit->assertNull($mailer->Username);
				$phpunit->assertNull($mailer->Password);
				$phpunit->assertSame('ssl', $mailer->SMTPSecure);
				$phpunit->assertNull($mailer->Port);

				$beforeSend = true;
			}
		], PHPMailer::class);

		$this->assertFalse($beforeSend);
		$this->assertFalse($email->isSent());
		$email->send(true);
		$this->assertTrue($email->isSent());
		$this->assertTrue($beforeSend);
	}

	public function testSMTPTransportSecurity1(): void
	{
		$phpunit = $this;
		$beforeSend = false;

		$email = $this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true
			],
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'beforeSend' => function (\PHPMailer\PHPMailer\PHPMailer $mailer) use ($phpunit, &$beforeSend): void {
				$phpunit->assertInstanceOf('PHPMailer\PHPMailer\PHPMailer', $mailer);
				$phpunit->assertSame('smtp', $mailer->Mailer);
				$phpunit->assertSame('tls', $mailer->SMTPSecure);
				$phpunit->assertSame(587, $mailer->Port);

				$beforeSend = true;
			}
		], PHPMailer::class);

		$this->assertFalse($beforeSend);
		$this->assertFalse($email->isSent());
		$email->send(true);
		$this->assertTrue($email->isSent());
		$this->assertTrue($beforeSend);
	}

	public function testSMTPTransportSecurity2(): void
	{
		$phpunit = $this;
		$beforeSend = false;

		$email = $this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true,
				'port'     => 587
			],
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'beforeSend' => function (\PHPMailer\PHPMailer\PHPMailer $mailer) use ($phpunit, &$beforeSend): void {
				$phpunit->assertInstanceOf('PHPMailer\PHPMailer\PHPMailer', $mailer);
				$phpunit->assertSame('smtp', $mailer->Mailer);
				$phpunit->assertSame('tls', $mailer->SMTPSecure);
				$phpunit->assertSame(587, $mailer->Port);

				$beforeSend = true;
			}
		], PHPMailer::class);

		$this->assertFalse($beforeSend);
		$this->assertFalse($email->isSent());
		$email->send(true);
		$this->assertTrue($email->isSent());
		$this->assertTrue($beforeSend);
	}

	public function testSMTPTransportSecurity3(): void
	{
		$phpunit = $this;
		$beforeSend = false;

		$email = $this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true,
				'port'     => 465
			],
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'beforeSend' => function (\PHPMailer\PHPMailer\PHPMailer $mailer) use ($phpunit, &$beforeSend): void {
				$phpunit->assertInstanceOf('PHPMailer\PHPMailer\PHPMailer', $mailer);
				$phpunit->assertSame('smtp', $mailer->Mailer);
				$phpunit->assertSame('ssl', $mailer->SMTPSecure);
				$phpunit->assertSame(465, $mailer->Port);

				$beforeSend = true;
			}
		], PHPMailer::class);

		$this->assertFalse($beforeSend);
		$this->assertFalse($email->isSent());
		$email->send(true);
		$this->assertTrue($email->isSent());
		$this->assertTrue($beforeSend);
	}

	public function testSMTPTransportSecurityInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Could not automatically detect the "security" protocol from the "port" option, please set it explicitly to "tls" or "ssl".');

		$email = $this->createEmail([
			'transport' => [
				'type'     => 'smtp',
				'security' => true,
				'port'     => 1234
			],
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request'
		], PHPMailer::class);

		$this->assertFalse($email->isSent());
		$email->send(true);
	}
}
