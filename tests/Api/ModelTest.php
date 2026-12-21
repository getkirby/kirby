<?php

namespace Kirby\Api;

use Exception;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

class ModelTest extends TestCase
{
	public function testConstruct(): void
	{
		$model = new Model(new Api([]), [], []);

		$this->assertInstanceOf(Model::class, $model);
	}

	public function testConstructInvalidModel(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Invalid model type "stdClass" expected: "nonexists"');

		new Model(new Api([]), new stdClass(), ['type' => 'nonexists']);
	}

	public function testConstructInvalidModelWithString(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid model type "string" expected: "stdClass"');

		new Model(new Api([]), 'foo', ['type' => stdClass::class]);
	}

	public function testConstructMissingModel(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Missing model data');

		new Model(new Api([]), null, []);
	}

	public function testSelectInvalidKeys(): void
	{
		$model = new Model(new Api([]), [], []);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Invalid select keys');
		$model->select(0);
	}

	public function testSelection(): void
	{
		$api = new Api([
			'models' => [
				'test' => [
					'fields' => [
						'key'   => fn ($model) => strtolower($model),
						'value' => fn ($model) => $model
					]
				]
			]
		]);

		// invalid select
		$model = new Model($api, [
			'foo' => 'A',
			'bar' => 'B',
			'baz' => 'C',
		], [
			'model'  => 'test',
			'select' => ['key']
		]);

		$selection = $model->selection();

		$this->assertSame(['key' => [
			'view'   => null,
			'select' => null
		]], $selection);

		// string select
		$model = new Model($api, [
			'foo' => 'A',
			'bar' => 'B',
			'baz' => 'C',
		], [
			'model'  => 'test',
			'select' => ['key' => 'value']
		]);

		$selection = $model->selection();

		$this->assertSame(['key' => [
			'view'   => 'value',
			'select' => null
		]], $selection);

		// array select
		$model = new Model($api, [
			'foo' => 'A',
			'bar' => 'B',
			'baz' => 'C',
		], [
			'model'  => 'test',
			'select' => ['key' => ['key', 'value']]
		]);

		$selection = $model->selection();

		$this->assertSame(['key' => [
			'view'   => null,
			'select' => ['key', 'value']
		]], $selection);

		// invalid view select
		$model = new Model($api, [
			'foo' => 'A',
			'bar' => 'B',
			'baz' => 'C',
		], [
			'model'  => 'test',
			'select' => ['key' => 'any']
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('Invalid sub view: "any"');

		$selection = $model->selection();
	}

	public static function toResponseProvider(): array
	{
		return [
			'select string' => [['select' => 'value'], ['value' => 'A']],
			'select array'  => [['select' => ['key']], ['key' => 'a']],
			'select empty'  => [['select' => ''], ['key' => 'a', 'value' => 'A']],
			'view'          => [['view' => 'compact'], ['key' => 'a']],
			'view empty'    => [['view' => ''], ['key' => 'a', 'value' => 'A']],
			'view array'    => [['view' => ['compact']], ['key' => 'a', 'value' => 'A']],
		];
	}

	#[DataProvider('toResponseProvider')]
	public function testToResponse(array $query, array $expected): void
	{
		$api   = new Api(['requestData' => ['query' => $query]]);
		$model = new Model($api, 'A', [
			'fields' => [
				'key'   => fn ($model) => strtolower($model),
				'value' => fn ($model) => $model
			],
			'views' => [
				'compact' => ['key']
			]
		]);

		$this->assertSame($expected, $model->toResponse()['data']);
	}

	public function testViewWithMissingView(): void
	{
		$model = new Model(new Api([]), [], [
			'views' => [
				'compact' => ['id']
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The view "foo" does not exist');

		$model->view('foo');
	}
}
