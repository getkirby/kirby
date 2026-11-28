<?php

namespace Kirby\Email;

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
