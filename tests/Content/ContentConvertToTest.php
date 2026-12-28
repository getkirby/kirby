<?php

namespace Kirby\Content;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Content::class)]
class ContentConvertToTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpSingleLanguage();
	}

	public function testConvertToForFile(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'test.jpg',
						'content'  => [
							'alt'      => 'Test',
							'template' => 'content-a'
						]
					]
				]
			],
			'blueprints' => [
				'files/content-a' => [],
				'files/content-b' => []
			],
		]);

		$file    = $app->file('test.jpg');
		$content = $file->content();

		$new = $content->convertTo('content-b');

		$expected = [
			'alt'      => 'Test',
			'template' => 'content-b'
		];

		$this->assertSame($expected, $new, 'The template should be changed in the new content array');
	}

	public function testConvertToForFileWithPreservedValues(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'test.jpg',
						'content'  => [
							'alt'      => 'Test',
							'template' => 'content-b'
						]
					]
				]
			],
			'blueprints' => [
				'files/content-a' => [
					'fields' => [
						'alt' => [
							'type' => 'text'
						]
					]
				],
				'files/content-b' => []
			],
		]);

		$new = $app->file('test.jpg')->content()->convertTo('content-a');

		$this->assertSame('Test', $new['alt']);
		$this->assertSame('content-a', $new['template']);
	}

	public function testConvertToForPage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'content-a',
						'content'  => [
							'stays'   => 'is there',
							'changes' => 'should go',
							'removed' => 'keep this'
						]
					]
				]
			],
			'blueprints' => [
				'pages/content-a' => [
					'fields' => [
						'stays' => [
							'type' => 'text'
						],
						'changes' => [
							'type' => 'text'
						],
						'removed' => [
							'type' => 'text'
						]
					]
				],
				'pages/content-b' => [
					'title'  => 'Article',
					'fields' => [
						'stays' => [
							'type' => 'text'
						],
						'changes' => [
							'type' => 'radio'
						]
					]
				]
			],
		]);

		$page    = $app->page('test');
		$content = $page->content();

		$this->assertTrue($content->has('stays'));
		$this->assertSame('is there', $content->get('stays')->value());
		$this->assertTrue($content->has('changes'));
		$this->assertSame('should go', $content->get('changes')->value());
		$this->assertTrue($content->has('removed'));
		$this->assertSame('keep this', $content->get('removed')->value());

		$new = $content->convertTo('content-b');

		$this->assertArrayHasKey('stays', $new);
		$this->assertSame('is there', $new['stays']);
		$this->assertArrayHasKey('changes', $new);
		$this->assertNull($new['changes']);
		$this->assertArrayHasKey('removed', $new);
		$this->assertSame('keep this', $new['removed']);
	}

	public function testConvertToForPageWithAlias(): void
	{
		// a deprecated type name and the type it points
		// to are the same type and keep the content
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'content-a',
						'content'  => [
							'related' => '- page://abc'
						]
					]
				]
			],
			'blueprints' => [
				'pages/content-a' => [
					'fields' => [
						'related' => [
							'type' => 'pages'
						]
					]
				],
				'pages/content-b' => [
					'fields' => [
						'related' => [
							'type' => 'pagepicker'
						]
					]
				]
			],
		]);

		$new = $app->page('test')->content()->convertTo('content-b');

		$this->assertSame('- page://abc', $new['related']);
	}

	public function testConvertToForPageWithPreservedValues(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'content-b',
						'content'  => [
							'text'    => 'A only',
							'empty'   => '',
							'foreign' => 'A only',
							'changed' => 'A only'
						]
					]
				]
			],
			'blueprints' => [
				'pages/content-a' => [
					'fields' => [
						'text' => [
							'type' => 'text'
						],
						'empty' => [
							'type'    => 'text',
							'default' => 'Default'
						],
						'foreign' => [
							'type'    => 'number',
							'default' => 5
						],
						'changed' => [
							'type'    => 'text',
							'default' => 'Default'
						]
					]
				],
				'pages/content-b' => [
					'fields' => [
						'changed' => [
							'type' => 'textarea'
						]
					]
				]
			],
		]);

		$new = $app->page('test')->content()->convertTo('content-a');

		$this->assertSame('A only', $new['text']);
		$this->assertSame('Default', $new['empty']);
		$this->assertEquals(5, $new['foreign']);
		$this->assertSame('Default', $new['changed']);
	}

	public function testConvertToForPageWithSectionOfSameName(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'content-a',
						'content'  => [
							'gallery' => '- a.jpg'
						]
					]
				]
			],
			'blueprints' => [
				'pages/content-a' => [
					'fields' => [
						'gallery' => [
							'type' => 'files'
						]
					]
				],
				'pages/content-b' => [
					'sections' => [
						'gallery' => [
							'type' => 'files'
						]
					]
				]
			],
		]);

		$new = $app->page('test')->content()->convertTo('content-b');

		$this->assertSame('- a.jpg', $new['gallery'], 'The content must be kept for a section with the same name');
	}
}
