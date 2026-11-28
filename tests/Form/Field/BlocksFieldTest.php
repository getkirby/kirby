<?php

namespace Kirby\Form\Field;

use Kirby\Api\Api;
use Kirby\Cms\App;
use Kirby\Cms\Blocks;
use Kirby\Cms\Page;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Field;
use Kirby\Form\Fields;
use Kirby\Panel\Controller\Dialog\FieldDialogController;
use Kirby\Panel\Controller\Drawer\FieldDrawerController;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(BlocksField::class)]
class BlocksFieldTest extends TestCase
{
	public function testAcceptedFileBlueprints(): void
	{
		$field = $this->field('blocks', [
			'fieldsets' => [
				'a' => [
					'fields' => [
						'image' => [
							'type'    => 'filepicker',
							'uploads' => 'a'
						]
					]
				],
				'b' => [
					'fields' => [
						'text' => [
							'type' => 'text'
						]
					]
				],
				'c' => [
					'fields' => [
						'images' => [
							'type'   => 'structure',
							'fields' => [
								'image' => [
									'type'    => 'filepicker',
									'uploads' => 'c'
								]
							]
						]
					]
				]
			]
		]);

		$this->assertSame(['a', 'c'], $field->acceptedFileBlueprints());
	}

	public function testApi(): void
	{
		$field  = $this->field('blocks');
		$api    = $field->api();

		$this->assertIsArray($api);
		$this->assertCount(4, $api);
	}

	public function testApiFieldset(): void
	{
		$field    = $this->field('blocks');
		$api      = $field->api()[2];
		$response = $api['action']('text');

		$this->assertSame(['text' => ''], $response['content']);
		$this->assertArrayHasKey('id', $response);
		$this->assertFalse($response['isHidden']);
		$this->assertSame('text', $response['type']);
	}

	public function testApiFieldsetField(): void
	{
		$field    = $this->field('blocks');
		$api      = $field->api()[3];
		$response = $api['action']->call(new Api([
			'requestMethod' => 'GET',
			'requestData'   => [
				'query' => [
					'items' => 'missing.jpg'
				]
			]
		]), 'image', 'image', 'items');

		// the request data reaches the route of the nested field
		$this->assertCount(1, $response);
		$this->assertSame('missing.jpg', $response[0]['id']);
	}

	public function testApiPaste(): void
	{
		$field    = $this->field('blocks');
		$api      = $field->api()[1];
		$response = $api['action']->call(new Api(['requestData' => [
			'query' => [
				'html' => '<p>Test</p>'
			]
		]]));

		$this->assertCount(1, $response);
		$this->assertSame(['text' => '<p>Test</p>'], $response[0]['content']);
		$this->assertFalse($response[0]['isHidden']);
		$this->assertSame('text', $response[0]['type']);
	}

	public function testApiPasteFieldsets(): void
	{
		$field    = $this->field('blocks', ['fieldsets' => ['heading']]);
		$api      = $field->api()[1];
		$response = $api['action']->call(new Api(['requestData' => [
			'query' => [
				'html' => '<h1>Hello World</h1><p>Test</p><h6>Sincerely</h6>'
			]
		]]));

		$this->assertCount(2, $response);
		$this->assertSame(['level' => 'h1', 'text' => 'Hello World'], $response[0]['content']);
		$this->assertSame('heading', $response[0]['type']);
		$this->assertSame(['level' => 'h6', 'text' => 'Sincerely'], $response[1]['content']);
		$this->assertSame('heading', $response[1]['type']);
	}

	public function testApiUUID(): void
	{
		$field    = $this->field('blocks');
		$api      = $field->api()[0];
		$response = $api['action']();

		$this->assertIsArray($response);
		$this->assertArrayHasKey('uuid', $response);
	}

	public function testDefault(): void
	{
		$field = $this->field('blocks', [
			'default' => [
				[
					'type' => 'heading',
					'text' => 'Some title'
				]
			]
		]);

		$default = $field->default();
		$this->assertCount(1, $default);
		$this->assertSame('heading', $default[0]['type']);
		$this->assertSame('Some title', $default[0]['text']);
		$this->assertArrayHasKey('id', $default[0]);

		$field = $this->field('blocks', ['default' => null]);
		$this->assertNull($field->default());
	}

	public function testDialogs(): void
	{
		$field = $this->field('blocks', []);

		$result = $field->dialogs()[0]['action']('text', 'text', 'test-path');

		$this->assertInstanceOf(FieldDialogController::class, $result);
		$this->assertInstanceOf(Field::class, $result->field);
		$this->assertSame('text', $result->field->name());
		$this->assertSame('test-path', $result->path);
	}

	public function testDrawers(): void
	{
		$field = $this->field('blocks', []);

		$result = $field->drawers()[0]['action']('text', 'text', 'test-path');

		$this->assertInstanceOf(FieldDrawerController::class, $result);
		$this->assertInstanceOf(Field::class, $result->field);
		$this->assertSame('text', $result->field->name());
		$this->assertSame('test-path', $result->path);
	}

	public function testEmpty(): void
	{
		$field = $this->field('blocks', [
			'empty' => $value = 'Custom empty text'
		]);

		$this->assertSame($value, $field->empty());
	}

	public function testFillWithBlocks(): void
	{
		$blocks = Blocks::factory([
			[
				'id'      => 'a',
				'type'    => 'heading',
				'content' => ['level' => 'h3', 'text' => 'Heading']
			],
			[
				'id'      => 'b',
				'type'    => 'text',
				'content' => ['text' => 'Text']
			]
		]);

		$field = $this->field('blocks');
		$field->fill($blocks);

		$value = $field->toFormValue();

		$this->assertCount(2, $value);
		$this->assertSame('a', $value[0]['id']);
		$this->assertSame('h3', $value[0]['content']['level']);
		$this->assertSame('b', $value[1]['id']);
		$this->assertSame('Text', $value[1]['content']['text']);
	}

	public function testGroups(): void
	{
		$field = $this->field('blocks', [
			'group'     => 'test',
			'fieldsets' => [
				'text' => [
					'label'     => 'Text',
					'type'      => 'group',
					'fieldsets' => [
						'text'    => true,
						'heading' => true
					]
				],
				'media' => [
					'label' => 'Media',
					'type'  => 'group',
					'fieldsets' => [
						'image' => true,
						'video' => true
					]
				]
			]
		]);

		$group  = $field->group();
		$groups = $field->fieldsets()->groups();

		$this->assertSame('test', $group);

		$this->assertArrayHasKey('text', $groups);
		$this->assertArrayHasKey('media', $groups);

		$this->assertSame(['text', 'heading'], $groups['text']['sets']);
		$this->assertSame(['image', 'video'], $groups['media']['sets']);
	}

	public function testMax(): void
	{
		$field = $this->field('blocks', [
			'value' => [
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'a'
					]
				],
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'b'
					]
				],
			],
			'max' => 1
		]);

		$this->assertSame(1, $field->max());
		$this->assertFalse($field->isValid());
		$this->assertSame($field->errors()['blocks'], 'You must not add more than one block');
	}

	public function testMin(): void
	{
		$field = $this->field('blocks', [
			'value' => [
				[
					'type'    => 'heading',
					'content' => ['text' => 'a']
				],
			],
			'min' => 2
		]);

		$this->assertSame(2, $field->min());
		$this->assertFalse($field->isValid());
		$this->assertSame($field->errors()['blocks'], 'You must add at least 2 blocks');
	}

	public function testPretty(): void
	{
		$value = [
			[
				'id'	  => 'uuid',
				'type'    => 'heading',
				'content' => [
					'text' => 'A nice block/heäding'
				]
			],
		];

		$expected = [
			[
				'content' => [
					'level' => '',
					'text'  => 'A nice block/heäding'
				],
				'id'       => 'uuid',
				'isHidden' => false,
				'type'     => 'heading',
			],
		];

		$field = $this->field('blocks', [
			'pretty' => true,
			'value'  => $value
		]);

		$pretty = json_encode($expected, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$this->assertTrue($field->pretty());
		$this->assertSame($pretty, $field->toStoredValue());
	}

	public function testProps(): void
	{
		$field = $this->field('blocks');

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
			'label'          => 'Blocks',
			'max'            => null,
			'min'            => null,
			'name'           => 'blocks',
			'required'       => false,
			'saveable'       => true,
			'translate'      => true,
			'type'           => 'blocks',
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

	public function testRequired(): void
	{
		$field = $this->field('blocks', [
			'required' => true
		]);

		$this->assertTrue($field->required());
	}

	public function testRequiredInvalid(): void
	{
		$field = $this->field('blocks', [
			'required' => true
		]);

		$this->assertFalse($field->isValid());
	}

	public function testRequiredValid(): void
	{
		$field = $this->field('blocks', [
			'value' => [
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'A nice heading'
					]
				],
			],
			'required' => true
		]);

		$this->assertTrue($field->isValid());
	}

	public function testReset(): void
	{
		$field = $this->field('blocks');

		$field->fill([
			[
				'type'    => 'heading',
				'content' => [
					'text' => 'a'
				]
			],
			[
				'type'    => 'heading',
				'content' => [
					'text' => 'b'
				]
			],
		]);

		$this->assertCount(2, $field->toFormValue());

		$field->reset();

		$this->assertSame([], $field->toFormValue());
	}

	public function testToStoredValue(): void
	{
		$value = [
			[
				'id'	  => 'uuid',
				'type'    => 'heading',
				'content' => [
					'text' => 'A nice block/heäding'
				]
			],
		];

		$expected = [
			[
				'content' => [
					'level' => '',
					'text'  => 'A nice block/heäding'
				],
				'id'       => 'uuid',
				'isHidden' => false,
				'type'     => 'heading',
			],
		];

		$field = $this->field('blocks', [
			'value' => $value
		]);

		$this->assertSame(
			json_encode($expected, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
			$field->toStoredValue()
		);

		// empty tests
		$field->fill(null);
		$this->assertSame('', $field->toStoredValue());

		$field->fill([]);
		$this->assertSame('', $field->toStoredValue());
	}

	public function testToStoredValueWithProtectedOptions(): void
	{
		$app    = $this->appWithProtectedPages();
		$select = [
			'type'    => 'select',
			'options' => 'site.children'
		];

		$field = $this->field('blocks', [
			'model'     => $app->site(),
			'fieldsets' => [
				'link' => [
					'fields' => [
						'page'  => $select,
						'pages' => [
							'type'   => 'structure',
							'fields' => ['page' => $select]
						]
					]
				]
			],
			'value' => [
				[
					'type'    => 'link',
					'content' => [
						'page'  => 'b',
						'pages' => [['page' => 'c']]
					]
				]
			]
		]);

		// the Panel only gets the pages the user may list ...
		$fields = $field->fieldset('link')->toArray()['tabs']['content']['fields'];
		$this->assertSame(['a'], array_column($fields['page']['options'], 'value'));

		// ... but the stored values of the other pages are kept
		$content = json_decode($field->toStoredValue(), true)[0]['content'];
		$this->assertSame('b', $content['page']);
		$this->assertSame('c', $content['pages'][0]['page']);
		$this->assertTrue($field->isValid());
	}

	public function testTranslateField(): void
	{
		$app = new App([
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de',
				]
			]
		]);

		// we need an authenticated user to make sure
		// that the fields are not disabled by default
		$app->impersonate('kirby');

		$props = [
			'fieldsets' => [
				'heading' => [
					'fields' => [
						'text' => [
							'type' => 'text',
							'translate' => false,
						]
					]
				]
			]
		];

		// default language
		$app->setCurrentLanguage('en');
		$field = $this->field('blocks', $props);
		$text  = $field->fieldset('heading')->toArray()['tabs']['content']['fields']['text'];

		$this->assertFalse($text['translate']);
		$this->assertFalse($text['disabled']);

		// secondary language
		$app = $app->clone();
		$app->setCurrentLanguage('de');

		$field = $this->field('blocks', $props);
		$text  = $field->fieldset('heading')->toArray()['tabs']['content']['fields']['text'];

		$this->assertFalse($text['translate']);
		$this->assertTrue($text['disabled']);
	}

	public function testTranslateFieldset(): void
	{
		$app = new App([
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de',
				]
			]
		]);

		$props = [
			'fieldsets' => [
				'heading' => [
					'translate' => false,
					'fields'    => [
						'text' => [
							'type' => 'text'
						]
					]
				]
			]
		];

		// default language
		$app->setCurrentLanguage('en');
		$field = $this->field('blocks', $props);

		$this->assertFalse($field->fieldset('heading')->translate());
		$this->assertFalse($field->fieldset('heading')->disabled());

		// secondary language
		$app = $app->clone();
		$app->setCurrentLanguage('de');

		$field = $this->field('blocks', $props);
		$this->assertFalse($field->fieldset('heading')->translate());
		$this->assertTrue($field->fieldset('heading')->disabled());

		// invalid fieldset calling
		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The fieldset not-exists could not be found');

		$field->fieldset('not-exists');
	}

	public function testValidations(): void
	{
		$field = $this->field('blocks', [
			'fieldsets' => [
				'heading' => true,
				'video'   => true,
				'note'    => [
					'label'  => 'Note',
					'fields' => [
						'notice' => [
							'type' => 'info'
						],
						'text' => [
							'type' => 'text'
						]
					]
				]
			],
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
				],
				[
					'type'    => 'note',
					'content' => [
						'text' => 'A nice note',
					]
				]
			],
			'required' => true
		]);

		$this->assertTrue($field->isValid());
	}

	public function testValidationsInvalid(): void
	{
		$field = $this->field('blocks', [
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
			'blocks' => 'There\'s an error on the "Video-URL" field in block 2 using the "Video" block type'
		], $field->errors());
	}

	public function testValidationsInvalidAfterOtherBlockType(): void
	{
		$field = $this->field('blocks', [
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
			'blocks' => 'There\'s an error on the "Video-URL" field in block 3 using the "Video" block type'
		], $field->errors());
	}

	public function testValidationsWithInvalidBlockType(): void
	{
		$field = $this->field('blocks', [
			'value' => [
				[
					'type' => 'not-exists',
				]
			]
		]);

		$this->assertTrue($field->isValid());
		$this->assertSame([], $field->errors());
	}

	public function testValueInvalidType(): void
	{
		$field = $this->field('blocks', [
			'value' => [
				[
					'type'    => 'heading',
					'content' => [
						'text' => 'a'
					]
				],
				[
					'type'    => 'not-exists',
					'content' => [
						'text' => 'b'
					]
				],
				[
					'type'    => 'text',
					'content' => [
						'text' => 'c'
					]
				],
			]
		]);

		$this->assertCount(3, $field->value());
		$this->assertSame('heading', $field->value()[0]['type']);
		$this->assertSame('not-exists', $field->value()[1]['type']);
		$this->assertSame(['text' => 'b'], $field->value()[1]['content']);
		$this->assertSame('text', $field->value()[2]['type']);
	}

	public function testWhen(): void
	{
		$page = new Page(['slug' => 'test']);

		$fields = new Fields([
			'foo' => [
				'type'  => 'text',
				'model' => $page,
				'value' => 'a'
			],
			'bar' => [
				'type'  => 'blocks',
				'model' => $page,
				'value' => []
			]
		]);

		// default
		$field = $this->field('blocks', [
			'model' => $page,
		], $fields);

		$this->assertSame([], $field->errors());

		// passed
		$field = $this->field('blocks', [
			'model' => $page,
			'required' => true,
			'when' => [
				'foo' => 'x'
			]
		], $fields);

		$this->assertSame([], $field->errors());

		// failed
		$field = $this->field('blocks', [
			'model' => $page,
			'required' => true,
			'when' => [
				'foo' => 'a'
			]
		], $fields);

		$expected = [
			'required' => 'Please enter something',
		];

		$this->assertSame($expected, $field->errors());
	}
}
