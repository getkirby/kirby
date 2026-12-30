<?php

namespace Kirby\Filesystem;

use Exception;
use FilesystemIterator;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * The `Zip` class creates and extracts zip archives
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
class Zip
{
	/**
	 * Entry name => content of the files added with `::addContent()`
	 */
	protected array $contents = [];

	/**
	 * Entry name => absolute path of everything to archive
	 */
	protected array $entries = [];

	public function __construct(
		protected string $root
	) {
	}

	/**
	 * Adds a file or folder (with all its contents);
	 * the name `''` puts a folder's contents at the root.
	 * Symlinks inside folders and the archive itself are skipped.
	 *
	 * @return $this
	 * @throws NotFoundException If the path does not exist
	 * @throws InvalidArgumentException If an entry name is invalid or used twice
	 */
	public function add(string $path, string|null $name = null): static
	{
		$root = realpath($path);

		if ($root === false) {
			throw new NotFoundException(
				message: 'The file or folder "' . $path . '" does not exist'
			);
		}

		// a symlink keeps its own name, not its target's
		$name    = trim($name ?? basename(is_link($path) === true ? $path : $root), '/');
		$paths   = [$name => $root];
		$entries = [];
		$target  = realpath($this->root);

		if (is_dir($root) === true) {
			$paths += $this->folder($root, $name);
		}

		foreach ($paths as $entry => $path) {
			$entry = ltrim((string)$entry, '/');

			// an older version of the archive itself,
			// e.g. when it is saved inside the archived folder
			if ($path === $target) {
				continue;
			}

			// the folder itself when its contents go to the root
			if ($entry === '' && is_dir($path) === true) {
				continue;
			}

			$this->validate($entry);

			$entries[$entry] = $path;
		}

		// only add once all entries are valid
		$this->entries += $entries;

		return $this;
	}

	/**
	 * Adds a file with the given content,
	 * e.g. one that only exists in memory
	 *
	 * @return $this
	 * @throws InvalidArgumentException If the entry name is invalid or used twice
	 */
	public function addContent(string $name, string $content): static
	{
		$name = trim($name, '/');

		$this->validate($name);
		$this->contents[$name] = $content;

		return $this;
	}

	/**
	 * @throws Exception If the ZipArchive class is not available
	 */
	protected function archive(): ZipArchive
	{
		if (class_exists('ZipArchive') === false) {
			throw new Exception('The ZipArchive class is not available');
		}

		return new ZipArchive();
	}

	/**
	 * Extracts the archive into a folder;
	 * `false` if it could not be opened or extracted
	 */
	public function extract(string $to): bool
	{
		$zip = $this->archive();

		if ($zip->open($this->root) !== true) {
			return false;
		}

		// e.g. fails when the target folder isn't writable
		$result = @$zip->extractTo($to);
		$zip->close();

		return $result;
	}

	/**
	 * Lists everything inside a folder as entry name => path,
	 * skipping symlinks and the files in `Dir::$ignore`
	 */
	protected function folder(string $root, string $name): array
	{
		$paths = [];
		$files = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
				fn ($file): bool =>
					$file->isLink() === false &&
					in_array($file->getFilename(), Dir::$ignore, true) === false
			),
			RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ($files as $file) {
			$path = substr($file->getPathname(), strlen($root) + 1);
			$paths[$name . '/' . str_replace('\\', '/', $path)] = $file->getPathname();
		}

		return $paths;
	}

	/**
	 * Writes the archive with everything added so far;
	 * `false` if nothing was added or writing failed
	 *
	 * @param $compress `false` stores the files uncompressed, which is
	 *                 much faster for already compressed media
	 */
	public function save(bool $overwrite = false, bool $compress = true): bool
	{
		if ($this->entries === [] && $this->contents === []) {
			return false;
		}

		$zip  = $this->archive();
		$mode = $overwrite === true ? ZipArchive::OVERWRITE : ZipArchive::EXCL;

		Dir::make(dirname($this->root));

		if ($zip->open($this->root, ZipArchive::CREATE | $mode) !== true) {
			return false;
		}

		foreach ($this->entries as $entry => $path) {
			$entry = (string)$entry;

			if (is_dir($path) === true) {
				$zip->addEmptyDir($entry);
				continue;
			}

			$zip->addFile($path, $entry);

			if ($compress === false) {
				$zip->setCompressionName($entry, ZipArchive::CM_STORE);
			}
		}

		foreach ($this->contents as $entry => $content) {
			$entry = (string)$entry;

			$zip->addFromString($entry, $content);

			if ($compress === false) {
				$zip->setCompressionName($entry, ZipArchive::CM_STORE);
			}
		}

		// the files are only read now, so writing can still fail
		return @$zip->close();
	}

	/**
	 * @throws InvalidArgumentException If the entry name is invalid or used twice
	 */
	protected function validate(string $entry): void
	{
		if (
			// ZipArchive cuts names off at a NUL byte
			str_contains($entry, "\0") === true ||
			// zip only allows `/`, but some tools also split at `\`
			str_contains($entry, '\\') === true ||
			// some tools drop a drive letter: `C:/a.txt` → `a.txt`
			preg_match('/^[a-z]:/i', $entry) === 1 ||
			isset($this->contents[$entry]) === true ||
			isset($this->entries[$entry]) === true ||
			// `a//b` and `a/./b` would overwrite `a/b` on extraction
			array_intersect(explode('/', $entry), ['', '.', '..']) !== []
		) {
			throw new InvalidArgumentException(
				message: 'The archive entry "' . $entry . '" is invalid or used twice'
			);
		}
	}
}
