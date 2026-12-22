<?php

return [
	'docs' => 'k-files-field-preview',
	'ids'  => kirby()->site()->index()->images()->limit(3)->values(
		fn ($file) => $file->uuid()?->toString() ?? $file->id()
	)
];
