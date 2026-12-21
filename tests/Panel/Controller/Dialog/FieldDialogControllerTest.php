<?php

namespace Kirby\Panel\Controller\Dialog;

use Exception;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Field\InputField;
use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FieldDialogController::class)]
class FieldDialogControllerTest extends TestCase
{
	protected function field(): InputField
	{
		return new class () extends InputField {
			protected mixed $value = null;

			public function dialogs(): array
			{
				return [
					[
						'pattern' => 'a',
						'load'    => fn () => ['dialog-a' => 'load'],
						'submit'  => fn () => ['dialog-a' => 'submit'],
					],
					[
						'pattern' => 'b',
						'load'    => fn () => ['dialog-b' => 'load'],
						'submit'  => fn () => ['dialog-b' => 'submit'],
					]
				];
			}
		};
	}

	public function testFactory(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'test']
				]
			],
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'test' => 'text'
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$controller = FieldDialogController::factory(
			model: 'pages/test',
			filename: 'test',
			field: 'test'
		);

		$this->assertInstanceOf(FieldDialogController::class, $controller);
		$page = $this->app->page('test');

		$this->assertSame($page, $controller->field->model());
		$this->assertSame('test', $controller->field->name());
		$this->assertSame('test', $controller->path);
	}

	public function testFactoryForFile(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'files'    => [
							['filename' => 'test.jpg']
						]
					]
				]
			],
			'blueprints' => [
				'files/default' => [
					'fields' => [
						'test' => 'text'
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$controller = FieldDialogController::factory(
			model: 'pages/test',
			filename: 'test.jpg',
			field: 'test',
			path: 'test'
		);

		$this->assertInstanceOf(FieldDialogController::class, $controller);
		$file = $this->app->page('test')->file('test.jpg');
		$this->assertSame($file, $controller->field->model());
		$this->assertSame('test', $controller->field->name());
		$this->assertSame('test', $controller->path);
	}

	public function testFactoryWithInaccessibleField(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'admin'],
				['name' => 'editor']
			],
			'users' => [
				['id' => 'admin', 'email' => 'admin@getkirby.com', 'role' => 'admin'],
				['id' => 'editor', 'email' => 'editor@getkirby.com', 'role' => 'editor']
			],
			'site' => [
				'children' => [
					['slug' => 'test']
				]
			],
			'blueprints' => [
				'pages/default' => [
					'fields' => [
						'test' => ['type' => 'text', 'permissions' => ['editor' => false]]
					]
				]
			]
		]);

		$this->app->impersonate('editor@getkirby.com');

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The field could not be found');

		FieldDialogController::factory(
			model: 'pages/test',
			filename: 'test',
			field: 'test'
		);
	}

	public function testLoad(): void
	{
		$field = $this->field();

		$controller = new FieldDialogController($field, 'a');
		$response   = $controller->load();
		$this->assertSame(['dialog-a' => 'load'], $response);

		$controller = new FieldDialogController($field, 'b');
		$response   = $controller->load();
		$this->assertSame(['dialog-b' => 'load'], $response);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No route found for path: "c" and request method: "GET"');

		$controller = new FieldDialogController($field, 'c');
		$controller->load();
	}

	public function testRoutes(): void
	{
		$field      = $this->field();
		$controller = new FieldDialogController($field);
		$routes     = $controller->routes();

		$this->assertCount(4, $routes);
		$this->assertSame(['dialog-a' => 'load'], $routes[0]['action']());
		$this->assertSame('GET', $routes[0]['method']);
		$this->assertSame(['dialog-a' => 'submit'], $routes[1]['action']());
		$this->assertSame('POST', $routes[1]['method']);
		$this->assertSame(['dialog-b' => 'load'], $routes[2]['action']());
		$this->assertSame('GET', $routes[2]['method']);
		$this->assertSame(['dialog-b' => 'submit'], $routes[3]['action']());
		$this->assertSame('POST', $routes[3]['method']);
	}

	public function testSubmit(): void
	{
		$field = $this->field();

		$controller = new FieldDialogController($field, 'a');
		$response   = $controller->submit();
		$this->assertSame(['dialog-a' => 'submit'], $response);

		$controller = new FieldDialogController($field, 'b');
		$response   = $controller->submit();
		$this->assertSame(['dialog-b' => 'submit'], $response);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No route found for path: "c" and request method: "POST"');

		$controller = new FieldDialogController($field, 'c');
		$controller->submit();
	}
}
