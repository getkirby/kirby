<?php

namespace Kirby\Text\Tag;

use Kirby\TestCase;
use Kirby\Text\KirbyTag;
use Kirby\Toolkit\Html;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(EmailTag::class)]
class EmailTagTest extends TestCase
{
	protected function setUp(): void
	{
		KirbyTag::$types = ['email' => EmailTag::class];
	}

	public function testAttrNames(): void
	{
		$method = new ReflectionMethod(EmailTag::class, 'attrNames');
		$this->assertSame(['class', 'rel', 'target', 'text', 'title'], $method->invoke(null));
	}

	public function testRender(): void
	{
		$tag  = EmailTag::factory('email', 'mail@company.com?subject=Test', ['class' => 'email']);
		$html = $tag->render();

		$expected = '!^<a class="email" href="mailto:(.*?)">(.*?)</a>$!';
		$this->assertMatchesRegularExpression($expected, $html);

		preg_match($expected, $html, $matches);
		$this->assertSame('mail@company.com?subject=Test', Html::decode($matches[1]));
		$this->assertSame('mail@company.com', Html::decode($matches[2]));
	}

	public function testRenderWithTarget(): void
	{
		$tag  = EmailTag::factory('email', 'mail@company.com', ['target' => '_blank']);
		$html = $tag->render();

		$this->assertStringContainsString(' target="_blank"', $html);
	}
}
