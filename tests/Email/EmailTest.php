<?php

namespace Kirby\Email;

use Error;
use Exception;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Files;
use Kirby\Cms\User;
use Kirby\Cms\Users;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Email::class)]
class EmailTest extends TestCase
{
	protected function tearDown(): void
	{
		parent::tearDown();

		Email::$debug  = false;
		Email::$emails = [];
	}

	public function testAttachments(): void
	{
		$email = $this->_email([
			'attachments' => $attachments = [
				'file.txt',
				'image.png'
			]
		]);

		$this->assertSame($attachments, $email->attachments());

		$email = $this->_email(['attachments' => 'file.txt']);
		$this->assertSame(['file.txt'], $email->attachments());

		$email = $this->_email(['attachments' => null]);
		$this->assertSame([], $email->attachments());
	}

	public function testAttachmentsFiles(): void
	{
		$app = new App([
			'roots' => [
				'index'   => '/dev/null',
				'content' => '/content'
			]
		]);

		$file  = new File(['filename' => 'report.pdf', 'parent' => $app->site()]);
		$image = new File(['filename' => 'graph.png', 'parent' => $app->site()]);

		$email = $this->_email([
			'attachments' => [
				$file,
				$image,
				'/amazing/absolute/path.txt'
			]
		]);

		$this->assertSame([
			'/content/report.pdf',
			'/content/graph.png',
			'/amazing/absolute/path.txt'
		], $email->attachments());

		$email = $this->_email([
			'attachments' => new Files([$file, $image])
		]);

		$this->assertSame([
			'/content/report.pdf',
			'/content/graph.png'
		], $email->attachments());

		$email = $this->_email(['attachments' => $file]);
		$this->assertSame(['/content/report.pdf'], $email->attachments());
	}

	public function testAttachmentsInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Attachments must be file paths or file objects');

		$this->_email(['attachments' => [1]]);
	}

	public function testBeforeSend(): void
	{
		$email = $this->_email();
		$this->assertNull($email->beforeSend());

		$email = $this->_email([
			'beforeSend' => $beforeSend = fn ($mailer) => $mailer
		]);

		$this->assertSame($beforeSend, $email->beforeSend());
	}

	public function testBeforeSendOption(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'options' => [
				'email' => [
					'beforeSend' => $option = fn ($mailer) => $mailer
				]
			]
		]);

		$email = $this->_email();
		$this->assertSame($option, $email->beforeSend());

		$email = $this->_email(['beforeSend' => null]);
		$this->assertSame($option, $email->beforeSend());

		$email = $this->_email([
			'beforeSend' => $beforeSend = fn ($mailer) => $mailer
		]);

		$this->assertSame($beforeSend, $email->beforeSend());
	}

	public function testBody(): void
	{
		$email = $this->_email([
			'body' => $body = [
				'text' => 'Plain text, yeah!',
				'html' => 'HTML is even <b>better</b>'
			]
		]);

		$this->assertSame($body['text'], $email->body()->text());
		$this->assertSame($body['html'], $email->body()->html());

		$this->assertTrue($email->isHtml());
	}

	public function testBodyMissing(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Either "body" or "template" is required');

		$this->_email(['body' => null]);
	}

	public function testBodyObject(): void
	{
		$email = $this->_email([
			'body' => $body = new Body(text: 'We will never reply')
		]);

		$this->assertSame($body, $email->body());
	}

	public function testBodyTemplate(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'templates' => [
				'emails/user-info' => static::FIXTURES . '/user-info.php'
			]
		]);

		$user  = new User(['email' => 'ceo@company.com', 'name' => 'Mario']);
		$email = $this->_email([
			'to'       => $user,
			'template' => 'user-info',
			'data'     => ['user' => $user]
		]);

		$this->assertEquals([new Address('ceo@company.com', 'Mario')], $email->to());
		$this->assertSame('Welcome, Mario!', trim($email->body()->text()));
	}

	public function testBodyTemplateWithoutData(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'templates' => [
				'emails/media.text' => static::FIXTURES . '/media.text.php'
			]
		]);

		$email = $this->_email([
			'template' => 'media',
			'data'     => null
		]);

		$this->assertSame('Image: Description', $email->body()->text());
	}

	public function testConstruct(): void
	{
		$email = $this->_email([
			'from'        => $from = 'no-reply@supercompany.com',
			'fromName'    => $fromName = 'Super Company NoReply',
			'to'          => $to = 'someone@gmail.com',
			'replyTo'     => $replyTo = 'reply@supercompany.com',
			'replyToName' => $replyToName = 'Super Company Reply',
			'subject'     => $subject = 'Thank you for your contact request',
			'body'        => $body = 'We will never reply',
			'cc'          => $cc = [
				'marketing@supercompany.com',
				'sales@supercompany.com' => 'Super Company Sales'
			],
			'bcc' => $cc
		]);

		$expectedCc = [
			new Address('marketing@supercompany.com'),
			new Address('sales@supercompany.com', 'Super Company Sales')
		];

		$this->assertEquals(new Address($from, $fromName), $email->from());
		$this->assertEquals([new Address($to)], $email->to());
		$this->assertEquals(new Address($replyTo, $replyToName), $email->replyTo());
		$this->assertSame($subject, $email->subject());
		$this->assertEquals($expectedCc, $email->cc());
		$this->assertEquals($expectedCc, $email->bcc());

		$this->assertSame($body, $email->body()->text());
		$this->assertSame('', $email->body()->html());
		$this->assertFalse($email->isHtml());
	}

	public function testConstructOptional(): void
	{
		$email = $this->_email([
			'attachments' => null,
			'bcc'         => null,
			'cc'          => null,
			'replyTo'     => null,
		]);

		$this->assertSame([], $email->attachments());
		$this->assertSame([], $email->bcc());
		$this->assertSame([], $email->cc());
		$this->assertNull($email->replyTo());

		// empty lists mean no reply-to address
		$this->assertNull($this->_email(['replyTo' => []])->replyTo());
		$this->assertNull($this->_email(['replyTo' => new Users()])->replyTo());
	}

	public function testConstructUnknownProperty(): void
	{
		$this->expectException(Error::class);
		$this->expectExceptionMessageIs('Unknown named parameter $fromNam');

		$this->_email(['fromNam' => 'Super Company']);
	}

	public function testSend(): void
	{
		$sent = [];

		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'components' => [
				'email' => function (App $kirby, Email $email) use (&$sent): bool {
					$sent[] = $email;
					return true;
				}
			]
		]);

		$email = $this->_email();
		$this->assertFalse($email->isSent());
		$this->assertTrue($email->send());
		$this->assertTrue($email->isSent());
		$this->assertSame([$email], $sent);
	}

	public function testSendDebug(): void
	{
		Email::$debug = true;

		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'components' => [
				'email' => fn () => throw new Exception('Should not be called')
			]
		]);

		$email = $this->_email();
		$this->assertTrue($email->send());
		$this->assertTrue($email->isSent());
		$this->assertSame([$email], Email::$emails);
	}

	public function testSendFailed(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'components' => [
				'email' => fn () => false
			]
		]);

		$email = $this->_email();
		$this->assertFalse($email->send());
		$this->assertFalse($email->isSent());

		// a component without return value
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'components' => [
				'email' => function () {
				}
			]
		]);

		$email = $this->_email();
		$this->assertFalse($email->send());
		$this->assertFalse($email->isSent());
	}

	public function testToArray(): void
	{
		$email = $this->_email([
			'fromName' => 'Super Company',
			'cc'       => 'marketing@supercompany.com',
			'replyTo'  => 'reply@supercompany.com'
		]);

		$this->assertSame([
			'attachments' => [],
			'bcc'         => [],
			'body'        => [
				'html' => '',
				'text' => 'We will never reply'
			],
			'cc'          => [
				['email' => 'marketing@supercompany.com', 'name' => null]
			],
			'from'        => [
				'email' => 'no-reply@supercompany.com',
				'name'  => 'Super Company'
			],
			'replyTo'     => [
				'email' => 'reply@supercompany.com',
				'name'  => null
			],
			'subject'     => 'Thank you for your contact request',
			'to'          => [
				['email' => 'someone@gmail.com', 'name' => null]
			]
		], $email->toArray());
	}
}
