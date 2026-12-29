<?php

return function ($page): array {
	return [
		'test' => 'TEST: ' . $page->title()
	];
};
