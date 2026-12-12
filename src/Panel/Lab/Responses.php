<?php

namespace Kirby\Panel\Lab;

use Exception;
use Kirby\Exception\FormValidationException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Http\Response;

/**
 * Example responses for test requests
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.2.0
 *
 * @internal
 * @codeCoverageIgnore
 */
class Responses
{
	public static function errorResponseByType(string|null $type = null): Response|Exception
	{
		return match ($type) {
			'form' => new FormValidationException(
				fallback: 'Your changes could not be saved',
				details: [
					'title' => [
						'label'  => 'Title',
						'issues' => [
							'The field is required',
						],
					],
					'text' => [
						'label'  => 'Text',
						'issues' => [
							'The text must not be shorter than 10 characters',
							'The text must not be longer than 140 characters',
						],
					],
					'email' => [
						'label'  => 'Email',
						'issues' => [
							'Enter a valid email address',
						],
					],
				]
			),
			'details' => new InvalidArgumentException(
				fallback: 'Exception with details',
				details: [
					'a' => [
						'label'   => 'Detail A',
						'message' => [
							'This is a message for Detail A',
						],
					],
					'b' => [
						'label'   => 'Detail B',
						'message' => [
							'This is the first message for Detail B',
							'This is the second message for Detail B',
						],
					],
				]
			),
			'html'         => new Response('<h1>Hello</h1>', 'html'),
			'invalid-json' => new Response('invalid json', 'json'),
			default        => new Exception('This is a custom backend error'),
		};
	}

	/**
	 * Long page that shows its viewport width,
	 * to load in iframes
	 * @since 6.1.0
	 */
	public static function page(): Response
	{
		$text     = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Cras mattis consectetur purus sit amet fermentum. Donec ullamcorper nulla non metus auctor fringilla. Maecenas faucibus mollis interdum.';
		$sections = '';

		foreach (range(1, 24) as $number) {
			$sections .= '<section><h2>Section ' . $number . '</h2><p>' . $text . '</p></section>';
		}

		return new Response(<<<HTML
			<!DOCTYPE html>
			<html lang="en">
			<head>
				<meta charset="utf-8">
				<meta name="viewport" content="width=device-width, initial-scale=1">
				<title>Lab page</title>
				<style>
					body { margin: 0; font: 1rem/1.5 system-ui, sans-serif }
					header { position: sticky; top: 0; padding: 1rem 2rem; background: #000; color: #fff }
					main { display: grid; grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr)); gap: 2rem; padding: 2rem }
					section { padding: 1.5rem; background: #f0f0f0; border-radius: .5rem }
					h2 { margin-top: 0 }
				</style>
			</head>
			<body>
				<header>Viewport: <output></output></header>
				<main>{$sections}</main>
				<script>
					const output = document.querySelector('output');
					const update = () => output.value = innerWidth + 'px';
					addEventListener('resize', update);
					update();
				</script>
			</body>
			</html>
			HTML, 'html');
	}

	/**
	 * Successful responses that take long enough
	 * for loading states to become visible
	 * @since 6.1.0
	 */
	public static function requestResponseByType(string|null $type = null): array
	{
		usleep(1000000);

		return match ($type) {
			'data'   => ['status' => 'ok'],
			'event'  => ['event' => 'lab.request'],
			'reload' => ['message' => 'The view has been reloaded', 'reload' => true],
			default  => ['message' => 'The request has been sent'],
		};
	}
}
