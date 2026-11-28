<?php

namespace Kirby\Email;

use Kirby\Cms\App;
use Kirby\Exception\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Body::class)]
class BodyTest extends TestCase
{
	public function testConstruct(): void
	{
		$body = new Body();

		$this->assertSame('', $body->html());
		$this->assertSame('', $body->text());
	}

	public function testConstructParams(): void
	{
		$data = [
			'html' => '<strong>We will never reply</strong>',
			'text' => 'We will never reply'
		];

		$body = new Body(...$data);

		$this->assertSame($data['html'], $body->html());
		$this->assertSame($data['text'], $body->text());
	}

	public function testIsHtml(): void
	{
		$this->assertFalse(new Body(text: 'We will never reply')->isHtml());
		$this->assertTrue(new Body(html: '<b>We will never reply</b>')->isHtml());
	}

	public function testTemplate(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'templates' => [
				'emails/contact' => static::FIXTURES . '/contact.php'
			]
		]);

		$body = Body::template('contact', ['name' => 'Alex']);
		$this->assertSame('', $body->html());
		$this->assertSame('Cheers, Alex!', $body->text());
	}

	public function testTemplateHtml(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'templates' => [
				'emails/media.html' => static::FIXTURES . '/media.html.php'
			]
		]);

		$body = Body::template('media');
		$this->assertSame('<b>Image:</b> <img src=""/>', $body->html());
		$this->assertSame('', $body->text());
	}

	public function testTemplateHtmlText(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			],
			'templates' => [
				'emails/media.html' => static::FIXTURES . '/media.html.php',
				'emails/media.text' => static::FIXTURES . '/media.text.php',
			]
		]);

		$body = Body::template('media');
		$this->assertSame('<b>Image:</b> <img src=""/>', $body->html());
		$this->assertSame('Image: Description', $body->text());
	}

	public function testTemplateNotFound(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			]
		]);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessageIs('The email template "subscription" cannot be found');

		Body::template('subscription');
	}

	public function testToArray(): void
	{
		$this->assertSame(
			['html' => '', 'text' => ''],
			new Body()->toArray()
		);

		$this->assertSame(
			['html' => '<b>Hi</b>', 'text' => 'Hi'],
			new Body(html: '<b>Hi</b>', text: 'Hi')->toArray()
		);
	}
}
