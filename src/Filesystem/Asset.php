<?php

namespace Kirby\Filesystem;

use Kirby\Cms\App;
use Kirby\Cms\FileModifications;
use Kirby\Cms\HasMethods;
use Kirby\Exception\BadMethodCallException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\Str;

/**
 * Anything in your public path can be converted
 * to an Asset object to use the same handy file
 * methods as for any other Kirby files. Pass a
 * relative path to the class to create the asset.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class Asset extends File
{
	use FileModifications;
	use HasMethods;

	/**
	 * Relative file path
	 */
	protected string $path;

	/**
	 * Creates a new Asset object for the given path.
	 */
	public function __construct(string $path)
	{
		// protect against path traversal outside the index root:
		// we cannot use `F::realpath(in: $indexRoot)` because the asset file
		// may not actually exist; we also cannot make the check depend on the
		// existence of the file because that would leak information about
		// whether the requested file exists on the server;
		// `../` and `..\` sequences are fishy enough to prevent them entirely
		if (Str::contains(Str::replace($path, '\\', '/'), '../') === true) {
			throw new InvalidArgumentException(
				message: 'Received unexpected asset path'
			);
		}

		parent::__construct(
			root: $this->kirby()->root('index') . '/' . $path,
			url:  $this->kirby()->url('base') . '/' . $path
		);

		// set relative file path
		$this->path = dirname($path);

		if ($this->path === '.') {
			$this->path = '';
		}
	}

	/**
	 * Magic caller for asset methods
	 *
	 * @throws BadMethodCallException
	 */
	public function __call(string $method, array $arguments = []): mixed
	{
		// asset methods
		if ($this->hasMethod($method) === true) {
			return $this->callMethod($method, $arguments);
		}

		throw new BadMethodCallException(
			message: 'The method: "' . $method . '" does not exist'
		);
	}

	/**
	 * Returns a unique id for the asset
	 */
	public function id(): string
	{
		/** @var string */
		return $this->root();
	}

	/**
	 * Returns the app instance
	 */
	public function kirby(): App
	{
		return App::instance();
	}

	/**
	 * Returns the absolute path to the media folder
	 * for the file and its versions
	 * @since 5.0.0
	 */
	public function mediaDir(): string
	{
		return dirname($this->mediaRoot());
	}

	/**
	 * Create a unique media hash
	 */
	public function mediaHash(): string
	{
		return crc32($this->filename()) . '-' . $this->modified();
	}

	/**
	 * Returns the relative path starting at the media folder
	 */
	public function mediaPath(string|null $filename = null): string
	{
		$filename ??= $this->filename();
		return 'assets/' . $this->path() . '/' . $this->mediaHash() . '/' . $filename;
	}

	/**
	 * Returns the absolute path to the file in the public media folder
	 */
	public function mediaRoot(string|null $filename = null): string
	{
		return $this->kirby()->root('media') . '/' . $this->mediaPath($filename);
	}

	/**
	 * Returns the absolute Url to a thumb in the public media folder;
	 * the original is never copied there, see `::url()` and `::versionedUrl()`
	 */
	public function mediaUrl(string $filename): string
	{
		return $this->kirby()->url('media') . '/' . $this->mediaPath($filename);
	}

	/**
	 * Returns the path of the file from the web root,
	 * excluding the filename
	 */
	public function path(): string
	{
		return $this->path;
	}

	/**
	 * Returns the absolute Url with the modification time
	 * as query, so that browsers load changed files again
	 * @since 7.0.0
	 */
	public function versionedUrl(): string
	{
		/** @var string */
		$url = $this->url();

		if ($this->exists() === false) {
			return $url;
		}

		return $url . '?' . $this->modified();
	}
}
