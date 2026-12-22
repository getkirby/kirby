<?php

return [
	'docs' => 'k-pages-field-preview',
	'ids'  => kirby()->site()->children()->limit(3)->values(
		fn ($page) => $page->uuid()?->toString() ?? $page->id()
	)
];
