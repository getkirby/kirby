<?php

namespace Kirby\Text;

use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Reflection\Attributes\Prop;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

class TestKirbyTag extends KirbyTag
{
	#[Prop]
	public string|null $a = null;

	#[Prop]
	public string|null $b = null;

	public function render(): string
	{
		return 'test: ' . $this->value . '-' . $this->a . '-' . $this->b;
	}
}

class CamelKirbyTag extends KirbyTag
{
	#[Prop]
	public string|null $linkClass = null;

	public function render(): string
	{
		return 'camel: ' . $this->value . '-' . $this->linkClass;
	}
}

class AliasKirbyTag extends KirbyTag
{
	#[Prop(aliases: ['caption'])]
	public string|null $text = null;

	public function render(): string
	{
		return 'alias: ' . $this->value . '-' . $this->text;
	}
}

#[CoversClass(KirbyTag::class)]
class KirbyTagTest extends TestCase
{
	protected function setUp(): void
	{
		KirbyTag::$types = [
			'test'   => TestKirbyTag::class,
			'camel'  => CamelKirbyTag::class,
			'alias'  => AliasKirbyTag::class,
			'legacy' => [
				'attr' => ['a'],
				'html' => fn ($tag) => 'legacy'
			],
		];
	}

	public function test__call(): void
	{
		$attr = [
			'a' => 'attrA',
			'b' => 'attrB'
		];

		$data = [
			'a' => 'dataA',
			'c' => 'dataC'
		];

		$tag = KirbyTag::factory('test', 'test value', $attr, $data);

		// data takes precedence over the property
		$this->assertSame('dataA', $tag->a());
		// falls back to the property when no data is set
		$this->assertSame('attrB', $tag->b());
		// data-only value
		$this->assertSame('dataC', $tag->c());
		// neither data nor property
		$this->assertNull($tag->d());
	}

	public function test__callStatic(): void
	{
		$result = KirbyTag::test('test value', [
			'a' => 'attrA',
			'b' => 'attrB'
		]);
		$this->assertSame('test: test value-attrA-attrB', $result);
	}

	public function testAttr(): void
	{
		$tag = KirbyTag::factory('test', 'test value', [
			'a' => 'attrA',
			'b' => 'attrB'
		]);

		// class properties
		$this->assertSame('attrA', $tag->a);
		$this->assertSame('attrB', $tag->b);

		// attr helper (case-insensitive)
		$this->assertSame('attrA', $tag->attr('a', 'fallback'));
		$this->assertSame('attrA', $tag->attr('A', 'fallback'));
		$this->assertSame('attrB', $tag->attr('b', 'fallback'));
	}

	public function testAttrAlias(): void
	{
		$tag = KirbyTag::factory('alias', 'test value', [
			'caption' => 'hello'
		]);

		$this->assertSame('hello', $tag->text);
		$this->assertSame('hello', $tag->attr('text'));
		$this->assertSame('hello', $tag->attr('caption'));
	}

	public function testAttrCamelCase(): void
	{
		$tag = KirbyTag::factory('camel', 'test value', [
			'linkclass' => 'red'
		]);

		// the declared spelling is resolved from any casing
		$this->assertSame('red', $tag->attr('linkClass', 'fallback'));
		$this->assertSame('red', $tag->attr('linkclass', 'fallback'));
		$this->assertSame('red', $tag->attr('LINKCLASS', 'fallback'));
	}

	public function testAttrFallback(): void
	{
		$tag = KirbyTag::factory('test', 'test value', [
			'a' => 'attrA'
		]);

		$this->assertNull($tag->b);
		$this->assertSame('fallback', $tag->attr('b', 'fallback'));
	}

	public function testAttrNames(): void
	{
		$method = new ReflectionMethod(TestKirbyTag::class, 'attrNames');
		$this->assertSame(['a', 'b'], $method->invoke(null));
	}

	public function testAttrNamesWithAliases(): void
	{
		$method = new ReflectionMethod(AliasKirbyTag::class, 'attrNames');
		$this->assertSame(['text', 'caption'], $method->invoke(null));
	}

	public function testConstruct(): void
	{
		$tag = KirbyTag::parse('test: foo a: attrA b: attrB c: attrC');
		$this->assertInstanceOf(TestKirbyTag::class, $tag);
		$this->assertSame('test', $tag->type);
		$this->assertSame('foo', $tag->value);

		// only the attributes the tag type defines are applied
		$this->assertSame('attrA', $tag->a);
		$this->assertSame('attrB c: attrC', $tag->b);

		$this->assertSame(['a' => 'attrA', 'b' => 'attrB c: attrC'], $tag->attrs);
		$this->assertSame([], $tag->data);
		$this->assertSame('foo', $tag->value);
	}

	public function testConstructAliasedTagType(): void
	{
		KirbyTag::$aliases = ['foo' => 'test'];
		$tag = KirbyTag::parse('foo: bar');
		$this->assertInstanceOf(TestKirbyTag::class, $tag);
		$this->assertSame('test', $tag->type);
		$this->assertSame('bar', $tag->value);
	}

	public function testConstructInvalidType(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The "a" attribute of the "test" tag must be of type ?string');

		KirbyTag::factory('test', 'test value', ['a' => ['attrA']]);
	}

	public function testConstructMissingTagType(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Undefined tag type: invalid');
		KirbyTag::parse('invalid: test');
	}

	public function testConstructWithOptionDefaults(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'kirbytext' => [
					'test' => ['b' => 'defaultB']
				]
			]
		]);

		// the attribute keys are mapped onto the declared names
		$tag = new TestKirbyTag('test', 'foo', ['A' => 'attrA']);
		$this->assertSame('attrA', $tag->a);
		$this->assertSame('defaultB', $tag->b);
		$this->assertSame(['b' => 'defaultB', 'a' => 'attrA'], $tag->attrs);
	}

	public function testFactory(): void
	{
		// class-based type
		$tag = KirbyTag::factory('test', 'test value', [
			'a' => 'attrA',
			'b' => 'attrB'
		]);
		$this->assertInstanceOf(TestKirbyTag::class, $tag);
		$this->assertSame('test: test value-attrA-attrB', $tag->render());

		// legacy array type is wrapped in LegacyKirbyTag
		$tag = KirbyTag::factory('legacy', 'test value');
		$this->assertInstanceOf(LegacyKirbyTag::class, $tag);

		// the registry decides the class, not the called class
		$tag = TestKirbyTag::factory('camel', 'test value');
		$this->assertInstanceOf(CamelKirbyTag::class, $tag);
	}

	public function testFactoryCamelCaseAttr(): void
	{
		// a camel-cased prop is filled from any casing
		foreach (['linkClass', 'linkclass', 'LINKCLASS'] as $name) {
			$tag = KirbyTag::factory('camel', 'test value', [$name => 'red']);

			$this->assertSame('red', $tag->linkClass);
			$this->assertSame('camel: test value-red', $tag->render());

			// the attrs array carries the declared spelling
			$this->assertSame(['linkClass' => 'red'], $tag->attrs);
		}
	}

	public function testFile(): void
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'files' => [
							[
								'filename' => 'a.jpg'
							]
						]
					]
				]
			]
		]);

		$page = $app->page('a');
		$file = $page->file('a.jpg');
		$tag  = KirbyTag::factory('test', 'foo');
		$this->assertSame($file, $tag->file('a/a.jpg'));
	}

	public function testFileFromUuid(): void
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'files' => [
							[
								'filename' => 'a.jpg',
								'content' => ['uuid' => 'image-uuid']
							]
						]
					]
				]
			]
		]);

		$page = $app->page('a');
		$file = $page->file('a.jpg');
		$tag  = KirbyTag::factory('test', 'foo');
		$this->assertSame($file, $tag->file('file://image-uuid'));

		// with parent
		$tag = KirbyTag::factory('test', 'foo', [], [
			'parent' => $page,
		]);
		$this->assertSame($file, $tag->file('file://image-uuid'));
	}

	public function testFileInFileParent(): void
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'files' => [
							[
								'filename' => 'a.jpg'
							]
						]
					]
				]
			]
		]);

		$page = $app->page('a');
		$file = $page->file('a.jpg');
		$tag  = KirbyTag::factory('test', 'foo', [], [
			'parent' => $file,
		]);
		$this->assertSame($file, $tag->file('a.jpg'));
	}

	public function testFileInParent(): void
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'files' => [
							[
								'filename' => 'a.jpg'
							]
						]
					]
				]
			]
		]);

		$page = $app->page('a');
		$file = $page->file('a.jpg');
		$tag  = KirbyTag::factory('test', 'foo', [], [
			'parent' => $page,
		]);
		$this->assertSame($file, $tag->file('a.jpg'));
	}

	public function testKirby(): void
	{
		$app = new App();

		$tag = KirbyTag::factory('test', 'b.jpg');
		$this->assertSame($app, $tag->kirby());
	}

	public function testParent(): void
	{
		$app = new App([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'files' => [
							[
								'filename' => 'a.jpg'
							]
						]
					]
				]
			]
		]);

		$page = $app->page('a');
		$tag  = KirbyTag::factory('test', 'b.jpg', [], [
			'parent' => $page,
		]);

		$this->assertSame($page, $tag->parent());
	}

	public static function parseProvider(): array
	{
		return [
			[
				'(test: test value)',
				['some' => 'data'],
				[
					'type'  => 'test',
					'value' => 'test value',
					'data'  => ['some' => 'data'],
					'attrs' => []
				]
			],
			[
				'test: test value',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => []
				]
			],
			[
				'test:',
				[],
				[
					'type'  => 'test',
					'value' => '',
					'attrs' => []
				]
			],
			[
				'test: ',
				[],
				[
					'type'  => 'test',
					'value' => '',
					'attrs' => []
				]
			],
			[
				'test: test value a: attrA b: attrB',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA',
						'b' => 'attrB'
					]
				]
			],
			[
				'test:test value a:attrA b:attrB',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA',
						'b' => 'attrB'
					]
				]
			],
			[
				'test: test value a: attrA b:',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA',
						'b' => ''
					]
				]
			],
			[
				'test: test value a: attrA b: ',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA',
						'b' => ''
					]
				]
			],
			[
				'test: test value a: attrA b: attrB ',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA',
						'b' => 'attrB'
					]
				]
			],
			[
				'test: test value a: attrA c: attrC b: attrB',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA c: attrC',
						'b' => 'attrB'
					]
				]
			],
			[
				'test: test value a: attrA b: attrB c: attrC',
				[],
				[
					'type'  => 'test',
					'value' => 'test value',
					'attrs' => [
						'a' => 'attrA',
						'b' => 'attrB c: attrC'
					]
				]
			],
			[
				'legacy: file://abc a: attrA b: attrB c: attrC',
				[],
				[
					'type'  => 'legacy',
					'value' => 'file://abc',
					'attrs' => [
						'a' => 'attrA b: attrB c: attrC'
					]
				]
			],
		];
	}

	#[DataProvider('parseProvider')]
	public function testParse(
		string $string,
		array $data,
		array $expected
	): void {
		$tag = KirbyTag::parse($string, $data);
		foreach ($expected as $key => $value) {
			$this->assertSame($value, $tag->$key);
		}
	}

	public function testParseAttrAlias(): void
	{
		$tag = KirbyTag::parse('(alias: bar caption: hello)');
		$this->assertSame('hello', $tag->text);
		$this->assertSame(['caption' => 'hello'], $tag->attrs);
	}

	public function testParseCamelCaseAttr(): void
	{
		// the attribute regex is case-insensitive, so a camel-cased
		// prop must be filled whatever the user types
		foreach (['linkClass', 'linkclass', 'LinkClass'] as $name) {
			$tag = KirbyTag::parse('camel: test value ' . $name . ': red');

			$this->assertSame('red', $tag->linkClass);
			$this->assertSame(['linkClass' => 'red'], $tag->attrs);
		}
	}

	public function testParseOnOtherTagClass(): void
	{
		$tag = TestKirbyTag::parse('(camel: test value)');
		$this->assertInstanceOf(CamelKirbyTag::class, $tag);
	}

	public function testParseWithAlias(): void
	{
		KirbyTag::$aliases = ['foo' => 'test'];
		$tag = KirbyTag::parse('(foo: bar a: attrA b: attrB)');
		$this->assertSame('test', $tag->type);
		$this->assertSame('bar', $tag->value);
		$this->assertSame(['a' => 'attrA', 'b' => 'attrB'], $tag->attrs);
		$this->assertSame('attrA', $tag->a);
		$this->assertSame('attrB', $tag->b);
	}

	public function testParseWithAliasOfDefinedType(): void
	{
		// a defined type takes precedence over an alias of the same name
		KirbyTag::$aliases = ['legacy' => 'test'];
		$tag = KirbyTag::parse('(legacy: bar a: attrA b: attrB)');
		$this->assertSame('legacy', $tag->type);
		$this->assertSame(['a' => 'attrA b: attrB'], $tag->attrs);
	}

	public function testRender(): void
	{
		$tag = KirbyTag::factory('test', 'test value', [
			'a' => 'attrA',
			'b' => 'attrB'
		]);
		$this->assertSame('test: test value-attrA-attrB', $tag->render());

		$tag = KirbyTag::factory('test', '', [
			'a' => 'attrA'
		]);
		$this->assertSame('test: -attrA-', $tag->render());
	}

	public function testType(): void
	{
		$tag = KirbyTag::factory('test', 'test value');
		$this->assertSame('test', $tag->type());
	}
}
