<?php

namespace Kirby\Text;

function error_log(string $message): bool
{
	return \Kirby\Tests\error_log($message);
}
