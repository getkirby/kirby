<?php

namespace Kirby\Cms;

class CollectionsTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/collections';

	protected function createApp()
	{
		return new App([
			'roots' => [
				'collections' => static::FIXTURES
			]
		]);
	}

	public function testGetAndCall(): void
	{
		$app        = $this->createApp();
		$collection = new Collection();

		// get
		$result = $app->collections()->get('test');
		$this->assertEquals($collection, $result); // cannot use strict assertion (different object)

		// __call
		$result = $app->collections()->test();
		$this->assertEquals($collection, $result); // cannot use strict assertion (different object)
	}

	public function testGetCloned(): void
	{
		$app         = $this->createApp();
		$collections = $app->collections();

		$a = $collections->get('test');
		$this->assertCount(0, $a);

		$a->add('kirby');
		$this->assertCount(1, $a);

		$b = $collections->get('test');
		$this->assertCount(0, $b);
	}

	public function testGetWithData(): void
	{
		$app    = $this->createApp();
		$result = $app->collections()->get('string', [
			'a' => 'a',
			'b' => 'b'
		]);

		$this->assertSame('ab', $result);
	}

	public function testGetWithDifferentData(): void
	{
		$app = $this->createApp();

		$result = $app->collections()->get('string', [
			'a' => 'a',
			'b' => 'b'
		]);
		$this->assertSame('ab', $result);

		$result = $app->collections()->get('string', [
			'a' => 'c',
			'b' => 'd'
		]);
		$this->assertSame('cd', $result);
	}

	public function testGetWithRearrangedData(): void
	{
		$app    = $this->createApp();
		$result = $app->collections()->get('rearranged', [
			'a' => 'a',
			'b' => 'b'
		]);

		$this->assertSame('ab', $result);
	}

	public function testHas(): void
	{
		$app = $this->createApp();
		$this->assertTrue($app->collections()->has('test'));
		$this->assertFalse($app->collections()->has('does-not-exist'));
		$this->assertTrue($app->collections()->has('test'));
	}

	public function testLoad(): void
	{
		$app = $this->createApp();
		$result = $app->collections()->load('test');
		$this->assertInstanceOf(Collection::class, $result());

		$result = $app->collections()->load('nested/test');
		$this->assertSame('a', $result());
	}

	public function testLoadNested(): void
	{
		$app = $this->createApp();
		$result = $app->collections()->load('nested/test');
		$this->assertSame('a', $result());
	}
}
