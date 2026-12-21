<?php

$kirby = kirby();
$site  = $kirby->site();

return [
	'docs'     => 'k-link-field-preview',
	'file'     => $site->index()->images()->first()?->uuid()?->toString(),
	'page'     => $site->children()->first()?->uuid()?->toString(),
	'overflow' => [
		'file' => $kirby->file('fields/link/this-is-a-file-with-a-very-long-filename-to-test-how-previews-handle-overflow.jpg')?->uuid()?->toString(),
		'page' => $kirby->page('fields/link/a-page-with-a-very-long-title')?->uuid()?->toString()
	]
];
