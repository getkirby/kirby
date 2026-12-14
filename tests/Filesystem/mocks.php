<?php

namespace Kirby\Filesystem;

class Functions
{
	public static array $mocks = [];
}

function mock($method, $args)
{
	\Kirby\Tests\ensureTesting($method);

	if (isset(Functions::$mocks[$method]) === true) {
		return (Functions::$mocks[$method])(...$args);
	}

	return call_user_func_array('\\' . $method, $args);
}

function file_get_contents($file, ...$args)
{
	return mock('file_get_contents', [$file, ...$args]);
}

function file_put_contents($file, $content, ...$args)
{
	return mock('file_put_contents', [$file, $content, ...$args]);
}

function fileowner($file)
{
	return mock('fileowner', [$file]);
}

function rename($old, $new)
{
	return mock('rename', [$old, $new]);
}

function tempnam($directory, $prefix)
{
	return mock('tempnam', [$directory, $prefix]);
}

function copy($old, $new)
{
	return mock('copy', [$old, $new]);
}

function unlink($file)
{
	return mock('unlink', [$file]);
}

function scandir($dir)
{
	return mock('scandir', [$dir]);
}
