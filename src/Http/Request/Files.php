<?php

namespace Kirby\Http\Request;

/**
 * The Files object sanitizes
 * the input coming from the $_FILES
 * global. Especially for multiple uploads
 * for the same key, it will produce a more
 * usable array.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Files
{
	use Data;

	/**
	 * Sanitized array of all received files
	 *
	 * @var array<string, array>
	 */
	protected array $files = [];

	/**
	 * Creates a new Files object
	 * Pass your own array to mock
	 * uploads.
	 */
	public function __construct(array|null $files = null)
	{
		$files ??= $_FILES;

		foreach ($files as $key => $file) {
			// already normalized lists of multiple uploads have no `name`
			$names = $file['name'] ?? null;

			if (is_array($names) === true) {
				foreach ($names as $i => $name) {
					$this->files[$key][] = [
						'name'     => $name,
						'type'     => $file['type'][$i]      ?? null,
						'tmp_name' => $file['tmp_name'][$i]  ?? null,
						'error'    => $file['error'][$i]     ?? null,
						'size'     => $file['size'][$i]      ?? null,
					];
				}
			} else {
				$this->files[$key] = $file;
			}
		}
	}

	/**
	 * The data method returns the files
	 * array. This is only needed to make
	 * the Data trait work for the Files::get($key)
	 * method.
	 */
	public function data(): array
	{
		return $this->files;
	}
}
