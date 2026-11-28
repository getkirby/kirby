<?php

namespace Kirby\Email;

use Kirby\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';

	protected function createEmail(array $props = []): Email
	{
		return new Email(...[
			'from'    => 'no-reply@supercompany.com',
			'to'      => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'body'    => 'We will never reply',
			...$props
		]);
	}
}
