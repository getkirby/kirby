<?php

namespace Kirby\Form\Field;

use Kirby\Api\Api;
use Kirby\Cms\Fieldsets;
use Kirby\Cms\Layouts;
use Kirby\Panel\Controller\Dialog\FieldDialogController;
use Kirby\Panel\Controller\Drawer\FieldDrawerController;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(LayoutField::class)]
class LayoutFieldTest extends TestCase
{
	public function testAcceptedFileBlueprints(): void
	{
		$field = $this->field('layout', [
			'fieldsets' => [
				'cover' => [
					'fields' => [
						'image' => [
							'type'    => 'filepicker',
							'uploads' => 'cover'
						]
					]
				]
			],
			'settings' => [
				'fields' => [
					'background' => [
						'type'    => 'filepicker',
						'uploads' => 'background'
					]
				]
			]
		]);

		$this->assertSame(['cover', 'background'], $field->acceptedFileBlueprints());
	}

	public function testAcceptedFileBlueprintsWithoutSettings(): void
	{
		$field = $this->field('layout', [
			'fieldsets' => [
				'cover' => [
					'fields' => [
						'image' => [
							'type'    => 'filepicker',
							'uploads' => 'cover'
						]
					]
				]
			]
		]);

		$this->assertSame(['cover'], $field->acceptedFileBlueprints());
	}

	public function testApi(): void
	{
		$field = $this->field('layout');
		$api   = $field->api();

		$this->assertIsArray($api);
		$this->assertCount(7, $api);
	}

	public function testApiRouteCreate(): void
	{
		// we need to impersonate Kirby to get the correct form
		// without disabled fields for permission reasons
		$this->app->impersonate('kirby');

		$field = $this->field('layout', [
			'settings' => [
				'fields' => [
					'class' => [
						'type' => 'text',
					]
				]
			]
		]);

		$api      = $field->api()[4];
		$response = $api['action']->call(new Api(['requestData' => [
			'body' => [
				'columns' => ['1/2', '1/2'],
				'attrs' => [
					'class' => 'test'
				]
			]
		]]));

		$this->assertSame('test', $response['attrs']['class']);
		$this->assertSame('1/2', $response['columns'][0]['width']);
		$this->assertSame('1/2', $response['columns'][1]['width']);
		$this->assertSame([], $response['columns'][0]['blocks']);
		$this->assertSame([], $response['columns'][1]['blocks']);
	}

	public function testApiRouteCreateWithInvalidInput(): void
	{
		$this->app->impersonate('kirby');

		$field    = $this->field('layout');
		$api      = $field->api()[4];
		$response = $api['action']->call(new Api(['requestData' => [
			'body' => [
				'columns' => '1/2',
				'attrs'   => 'test'
			]
		]]));

		// non-array input falls back to the defaults
		$this->assertSame([], $response['attrs']);
		$this->assertSame('1/1', $response['columns'][0]['width']);
	}

	public function testApiRouteFields(): void
	{
		$field = $this->field('layout', [
			'settings' => [
				'fields' => [
					'list' => [
						'type' => 'pagelist'
					]
				]
			]
		]);

		$api = new Api(['routes' => $field->api()]);

		// nested field routes may return other values than arrays
		$this->assertTrue($api->call(
			'fields/list/delete',
			'DELETE',
			['body' => ['ids' => []]]
		));
	}

	public function testApiRoutePaste(): void
	{
		$value = [
			[
				'columns' => [
					[
						'blocks' => [
							[
								'type'    => 'heading',
								'content' => [
									'text' => 'A nice block',
								]
							]
						]
					]
				]
			]
		];

		$field    = $this->field('layout');
		$api      = $field->api()[5];
		$response = $api['action']->call(new Api(['requestData' => [
			'query' => [
				'json' => json_encode($value)
			]
		]]));

		$this->assertCount(1, $response);
		$this->assertArrayHasKey('id', $response[0]);
		$this->assertArrayHasKey('columns', $response[0]);
		$this->assertIsArray($response[0]['columns']);
		$this->assertArrayHasKey('id', $response[0]['columns'][0]);
		$this->assertArrayHasKey('blocks', $response[0]['columns'][0]);
		$this->assertArrayHasKey('id', $response[0]['columns'][0]['blocks'][0]);
	}

	public function testDefault(): void
	{
		$field = $this->field('layout', [
			'default' => [
				[
					'columns' => [
						[
							'width' => '1/2',
							'blocks' => [
								[
									'type' => 'heading',
									'text' => 'Some title'
								]
							]
						]
					]
				]
			]
		]);

		$default = $field->default();

		$layout = $default[0];
		$column = $layout['columns'][0];
		$block = $column['blocks'][0];

		$this->assertCount(1, $default);
		$this->assertArrayHasKey('id', $layout);
		$this->assertArrayHasKey('id', $column);
		$this->assertArrayHasKey('id', $block);
		$this->assertSame('heading', $block['type']);
		$this->assertSame('Some title', $block['text']);
	}

	public function testDialogs(): void
	{
		$field = $this->field('layout', [
			'settings' => [
				'fields' => [
					'cover' => [
						'type' => 'files'
					]
				]
			]
		]);

		$dialogs = $field->dialogs();

		// keeps the dialogs of the fields in blocks
		$this->assertSame('fieldsets/(:any)/fields/(:any)/(:all?)', $dialogs[0]['pattern']);
		$this->assertSame('fields/(:any)/(:all?)', $dialogs[1]['pattern']);

		$result = $dialogs[1]['action']('cover', 'picker');

		$this->assertInstanceOf(FieldDialogController::class, $result);
		$this->assertInstanceOf(FilePickerField::class, $result->field);
		$this->assertSame('cover', $result->field->name());
		$this->assertSame('picker', $result->path);
	}

	public function testDrawers(): void
	{
		$field = $this->field('layout', [
			'settings' => [
				'fields' => [
					'cover' => [
						'type' => 'files'
					]
				]
			]
		]);

		$drawers = $field->drawers();

		// keeps the drawers of the fields in blocks
		$this->assertSame('fieldsets/(:any)/fields/(:any)/(:all?)', $drawers[0]['pattern']);
		$this->assertSame('fields/(:any)/(:all?)', $drawers[1]['pattern']);

		$result = $drawers[1]['action']('cover', 'test-path');

		$this->assertInstanceOf(FieldDrawerController::class, $result);
		$this->assertInstanceOf(FilePickerField::class, $result->field);
		$this->assertSame('cover', $result->field->name());
		$this->assertSame('test-path', $result->path);
	}

	public function testEmpty(): void
	{
		$field = $this->field('layout', [
			'empty' => $value = 'Custom empty text'
		]);

		$this->assertSame($value, $field->empty());
	}

	public function testExtends(): void
	{
		$this->app->clone([
			'blueprints' => [
				'fields/layout-settings' => [
					'fields' => [
						'id' => [
							'type' => 'text'
						],
						'class' => [
							'type' => 'text'
						],
						'background-color' => [
							'type' => 'text'
						]
					]
				]
			]
		]);

		// no settings
		$field = $this->field('layout');
		$this->assertNull($field->settings());

		// extend with simple string
		$field = $this->field('layout', [
			'settings' => 'fields/layout-settings'
		]);

		$fields = $field->settings()->fields();
		$this->assertCount(3, $fields);
		$this->assertArrayHasKey('id', $fields);
		$this->assertArrayHasKey('class', $fields);
		$this->assertArrayHasKey('background-color', $fields);

		// extend with array
		$field = $this->field('layout', [
			'settings' => [
				'extends' => 'fields/layout-settings'
			]
		]);

		$fields = $field->settings()->fields();
		$this->assertCount(3, $fields);
		$this->assertArrayHasKey('id', $fields);
		$this->assertArrayHasKey('class', $fields);
		$this->assertArrayHasKey('background-color', $fields);
	}

	public function testFieldsets(): void
	{
		$field = $this->field('layout', []);
		$this->assertInstanceOf(Fieldsets::class, $field->fieldsets());
	}

	public function testFillWithLayouts(): void
	{
		$layouts = Layouts::factory([
			[
				'id'      => 'layout',
				'columns' => [
					[
						'id'     => 'column',
						'width'  => '1/1',
						'blocks' => [
							[
								'id'      => 'block',
								'type'    => 'heading',
								'content' => ['text' => 'Heading']
							]
						]
					]
				]
			]
		]);

		$field = $this->field('layout');
		$field->fill($layouts);

		$value = $field->toFormValue();

		$this->assertCount(1, $value);
		$this->assertSame('layout', $value[0]['id']);
		$this->assertSame('column', $value[0]['columns'][0]['id']);
		$this->assertSame('block', $value[0]['columns'][0]['blocks'][0]['id']);
	}

	public function testLayouts(): void
	{
		$field = $this->field('layout', []);
		$this->assertSame([['1/1']], $field->layouts());

		$field = $this->field('layout', [
			'layouts' => $layouts = [
				['1/1'],
				['1/2', '1/2'],
				['1/4', '1/4', '1/4', '1/4'],
			]
		]);

		$this->assertSame($layouts, $field->layouts());
	}

	public function testLayoutsToValues(): void
	{
		$value = [
			[
				'columns' => [
					[
						'blocks' => [
							[
								'type'    => 'heading',
								'content' => [
									'text' => 'A nice block',
								]
							]
						]
					]
				]
			]
		];

		$field = $this->field('layout', [
			'value' => $value
		]);

		$form = $field->layoutsToValues($value);

		$this->assertArrayHasKey('id', $form[0]);
		$this->assertArrayHasKey('columns', $form[0]);
		$this->assertIsArray($form[0]['columns']);
		$this->assertArrayHasKey('id', $form[0]['columns'][0]);
		$this->assertArrayHasKey('blocks', $form[0]['columns'][0]);
		$this->assertArrayHasKey('id', $form[0]['columns'][0]['blocks'][0]);
	}

	public function testMax(): void
	{
		$field = $this->field('layout', []);
		$this->assertNull($field->max());

		$field = $this->field('layout', [
			'max' => 5
		]);
		$this->assertSame(5, $field->max());
	}

	public function testPasteLayouts(): void
	{
		$value = [
			[
				'columns' => [
					[
						'blocks' => [
							[
								'type'    => 'heading',
								'content' => [
									'text' => 'A nice block',
								]
							]
						]
					]
				]
			]
		];

		$field = $this->field('layout', [
			'value' => $value
		]);

		$original = $field->value();
		$layouts  = Layouts::factory($value);
		$pasted   = $field->pasteLayouts($layouts->toArray());

		// layout id
		$this->assertNotEmpty($pasted[0]['id']);
		$this->assertNotSame($original[0]['id'], $pasted[0]['id']);

		// layout column id
		$this->assertNotEmpty($pasted[0]['columns'][0]);
		$this->assertNotSame($original[0]['columns'][0]['id'], $pasted[0]['columns'][0]['id']);

		// block id
		$this->assertNotEmpty($pasted[0]['columns'][0]);
		$this->assertNotSame($original[0]['columns'][0]['blocks'][0]['id'], $pasted[0]['columns'][0]['blocks'][0]['id']);

		// block content
		$this->assertNotEmpty($pasted[0]['id']);
		$this->assertSame($original[0]['columns'][0]['blocks'][0]['content'], $pasted[0]['columns'][0]['blocks'][0]['content']);
	}

	public function testPasteLayoutsWithUnavailableBlock(): void
	{
		$field = $this->field('layout');

		$pasted = $field->pasteLayouts([
			[
				'columns' => [
					[
						'width'  => '1/1',
						'blocks' => [
							['type' => 'not-exists', 'content' => []],
							['type' => 'heading', 'content' => ['text' => 'A']]
						]
					]
				]
			]
		]);

		$blocks = $pasted[0]['columns'][0]['blocks'];

		$this->assertCount(1, $blocks);
		$this->assertSame('heading', $blocks[0]['type']);
	}

	public function testPasteLayoutsWithUnavailableLayout(): void
	{
		$field = $this->field('layout', [
			'layouts' => [
				['1/1']
			]
		]);

		$pasted = $field->pasteLayouts([
			[
				'columns' => [
					['width' => '1/2', 'blocks' => []],
					['width' => '1/2', 'blocks' => []]
				]
			],
			[
				'columns' => [
					['width' => '1/1', 'blocks' => []]
				]
			]
		]);

		$this->assertCount(1, $pasted);
		$this->assertSame('1/1', $pasted[0]['columns'][0]['width']);
	}

	public function testProps(): void
	{
		$field = $this->field('layout');

		$props     = $field->props();
		$fieldsets = $props['fieldsets'];

		unset($props['fieldsets']);
		ksort($props);

		$expected = [
			'autofocus'      => false,
			'disabled'       => false,
			'empty'          => null,
			'fieldsetGroups' => null,
			'group'          => 'blocks',
			'help'           => null,
			'hidden'         => false,
			'label'          => 'Layout',
			'layouts'        => [['1/1']],
			'max'            => null,
			'min'            => null,
			'name'           => 'layout',
			'required'       => false,
			'saveable'       => true,
			'selector'       => null,
			'settings'       => null,
			'translate'      => true,
			'type'           => 'layout',
			'when'           => null,
			'width'          => '1/1',
		];

		$this->assertSame($expected, $props);
		$this->assertSame([
			'code',
			'gallery',
			'heading',
			'image',
			'line',
			'list',
			'markdown',
			'quote',
			'text',
			'video'
		], array_keys($fieldsets));
	}

	public function testReset(): void
	{
		$value = [
			[
				'columns' => [
					[
						'blocks' => [
							[
								'type' => 'heading',
							]
						]
					]
				]
			]
		];

		$field = $this->field('layout');
		$field->fill($value);
		$this->assertCount(1, $field->toFormValue());

		$field->reset();
		$this->assertSame([], $field->toFormValue());
	}

	public function testToStoredValue(): void
	{
		$value = [
			[
				'columns' => [
					[
						'blocks' => [
							[
								'type'    => 'heading',
								'content' => [
									'text' => 'A nice block/heäding',
								]
							]
						]
					]
				],
				'attrs' => [
					'url' => 'https://getkirby.com/',
				]
			]
		];

		$field = $this->field('layout', [
			'settings' => [
				'fields' => [
					'url' => [
						'type' => 'url'
					]
				]
			],
			'value' => $value
		]);

		$store = $field->toStoredValue();
		$this->assertIsString($store);

		// ensure that the Unicode characters and slashes are not encoded
		$this->assertStringContainsString('A nice block/heäding', $store);

		$result = json_decode($store, true);

		$this->assertSame(['url' => 'https://getkirby.com/'], $result[0]['attrs']);
		$this->assertArrayHasKey('id', $result[0]);
		$this->assertArrayHasKey('columns', $result[0]);
		$this->assertIsArray($result[0]['columns']);
		$this->assertSame('heading', $result[0]['columns'][0]['blocks'][0]['type']);
		$this->assertSame('A nice block/heäding', $result[0]['columns'][0]['blocks'][0]['content']['text']);

		// empty tests
		$field->fill(null);
		$this->assertSame('', $field->toStoredValue());

		$field->fill([]);
		$this->assertSame('', $field->toStoredValue());
	}

	public function testToStoredValueWithProtectedOptions(): void
	{
		$app   = $this->appWithProtectedPages();
		$field = $this->field('layout', [
			'model'    => $app->site(),
			'settings' => [
				'fields' => [
					'page' => [
						'type'    => 'select',
						'options' => 'site.children'
					]
				]
			],
			'value' => [
				[
					'attrs'   => ['page' => 'b'],
					'columns' => []
				]
			]
		]);

		// the stored value of a page the user must not list is kept
		$result = json_decode($field->toStoredValue(), true);
		$this->assertSame(['page' => 'b'], $result[0]['attrs']);
		$this->assertTrue($field->isValid());
	}

	public function testValidations(): void
	{
		$field = $this->field('layout', [
			'value' => [
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'A nice heading',
					]
				],
				[
					'type'    => 'video',
					'content' => [
						'url' => 'https://www.youtube.com/watch?v=EDVYjxWMecc',
					]
				]
			],
			'required' => true
		]);

		$this->assertTrue($field->isValid());
	}

	public function testValidationsInvalid(): void
	{
		$field = $this->field('layout', [
			'value' => [
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'A nice heading',
					]
				],
				[
					'type'    => 'video',
					'content' => [
						'url' => 'Invalid URL',
					]
				]
			],
			'required' => true
		]);

		$this->assertFalse($field->isValid());
		$this->assertSame([
			'layout' => 'There\'s an error on the "Video-URL" field in block 2 using the "Video" block type in layout 1'
		], $field->errors());
	}

	public function testValidationsInvalidAfterOtherBlockType(): void
	{
		$field = $this->field('layout', [
			'value' => [
				[
					'type'    => 'video',
					'content' => [
						'url' => 'https://www.youtube.com/watch?v=EDVYjxWMecc',
					]
				],
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'A nice heading',
					]
				],
				[
					'type'    => 'video',
					'content' => [
						'url' => 'Invalid URL',
					]
				]
			]
		]);

		$this->assertSame([
			'layout' => 'There\'s an error on the "Video-URL" field in block 3 using the "Video" block type in layout 1'
		], $field->errors());
	}

	public function testValidationsSettings(): void
	{
		$field = $this->field('layout', [
			'settings' => [
				'fields' => [
					'url' => [
						'type' => 'url'
					]
				]
			],
			'fieldsets' => [
				'heading' => true,
			],
			'value' => [
				[
					'attrs' => [
						'url' => 'Invalid URL',
					]
				]
			]
		]);

		$this->assertFalse($field->isValid());
		$this->assertSame(['layout' => 'There\'s an error in layout 1 settings'], $field->errors());
	}

	public function testValidationsWithInvalidBlockType(): void
	{
		$field = $this->field('layout', [
			'value' => [
				[
					'type' => 'does-not-exist',
				],
			],
		]);

		$this->assertTrue($field->isValid());
		$this->assertSame([], $field->errors());
	}
}
