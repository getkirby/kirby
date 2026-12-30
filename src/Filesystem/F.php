<?php

namespace Kirby\Filesystem;

use Exception;
use IntlDateFormatter;
use Kirby\Cms\Helpers;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Http\Response;
use Kirby\Toolkit\A;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * The `F` class provides methods for
 * dealing with files on the file system
 * level, like creating, reading,
 * deleting, copying or validatings files.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class F
{
	/**
	 * Cache for loaded files when using `load()` with `cache: true`
	 *
	 * @var array<string, mixed>
	 */
	public static array $loadCache = [];

	/**
	 * File types with their extensions
	 *
	 * @var array<string, list<string>>
	 */
	public static array $types = [
		'archive' => [
			'gz',
			'gzip',
			'tar',
			'tgz',
			'zip',
		],
		'audio' => [
			'aif',
			'aiff',
			'flac',
			'm4a',
			'midi',
			'mp3',
			'oga',
			'ogg',
			'opus',
			'wav',
			'weba',
		],
		'code' => [
			'css',
			'js',
			'json',
			'java',
			'htm',
			'html',
			'mjs',
			'php',
			'rb',
			'py',
			'scss',
			'xml',
			'yaml',
			'yml',
		],
		'document' => [
			'csv',
			'doc',
			'docx',
			'dotx',
			'ics',
			'indd',
			'md',
			'mdown',
			'odc',
			'odp',
			'odt',
			'pdf',
			'ppt',
			'pptx',
			'rtf',
			'txt',
			'xl',
			'xls',
			'xlsx',
			'xltx',
		],
		'image' => [
			'ai',
			'avif',
			'bmp',
			'gif',
			'eps',
			'heic',
			'heif',
			'ico',
			'j2k',
			'jp2',
			'jpeg',
			'jpg',
			'jpe',
			'jxl',
			'png',
			'ps',
			'psd',
			'svg',
			'tif',
			'tiff',
			'webp'
		],
		'video' => [
			'avi',
			'flv',
			'm4v',
			'mkv',
			'mov',
			'movie',
			'mpe',
			'mpg',
			'mp4',
			'ogg',
			'ogv',
			'swf',
			'webm',
		],
	];

	/**
	 * @var list<string>
	 */
	public static array $units = [
		'B',
		'KB',
		'MB',
		'GB',
		'TB',
		'PB',
		'EB',
		'ZB',
		'YB'
	];

	/**
	 * Appends new content to an existing file
	 *
	 * @param $content Either a string, an object or an array. Arrays and objects will be serialized.
	 */
	public static function append(string $file, mixed $content): bool
	{
		return static::write($file, $content, true);
	}

	/**
	 * Returns the file content as base64 encoded string
	 */
	public static function base64(string $file): string
	{
		return base64_encode(static::read($file));
	}

	/**
	 * Copy a file to a new location.
	 */
	public static function copy(
		string $source,
		string $target,
		bool $force = false
	): bool {
		if (file_exists($source) === false) {
			return false;
		}

		if (file_exists($target) === true && $force === false) {
			return false;
		}

		$directory = dirname($target);

		// create the parent directory if it does not exist
		if (is_dir($directory) === false) {
			Dir::make($directory, true);
		}

		return copy($source, $target);
	}

	/**
	 * Just an alternative for dirname() to stay consistent
	 *
	 * ```php
	 * $dirname = F::dirname('/var/www/test.txt');
	 * // dirname is /var/www
	 * ```
	 */
	public static function dirname(string $file): string
	{
		return dirname($file);
	}

	/**
	 * Checks if the file exists on disk
	 */
	public static function exists(string $file, string|null $in = null): bool
	{
		try {
			static::realpath($file, $in);
			return true;
		} catch (Exception) {
			return false;
		}
	}

	/**
	 * Gets the extension of a file
	 *
	 * @param $file The filename or path
	 * @param $extension Set an optional extension to overwrite the current one
	 */
	public static function extension(
		string|null $file = null,
		string|null $extension = null
	): string {
		$file ??= '';

		// overwrite the current extension
		if ($extension !== null) {
			return static::name($file) . '.' . $extension;
		}

		// return the current extension
		return Str::lower(pathinfo($file, PATHINFO_EXTENSION));
	}

	/**
	 * Returns all extensions for a certain file type
	 *
	 * @return list<string>
	 */
	public static function extensions(string|null $type = null): array
	{
		if ($type === null) {
			return array_keys(Mime::types());
		}

		return static::$types[$type] ?? [];
	}

	/**
	 * Converts a file extension to a mime type
	 */
	public static function extensionToMime(string $extension): string|null
	{
		return Mime::fromExtension($extension);
	}

	/**
	 * Returns the file type for a passed extension
	 */
	public static function extensionToType(string $extension): string|false
	{
		foreach (static::$types as $type => $extensions) {
			if (in_array($extension, $extensions, true) === true) {
				return $type;
			}
		}

		return false;
	}

	/**
	 * Extracts the filename from a file path
	 *
	 * ```php
	 * $filename = F::filename('/var/www/test.txt');
	 * // filename is test.txt
	 * ```
	 */
	public static function filename(string $name): string
	{
		return pathinfo($name, PATHINFO_BASENAME);
	}

	/**
	 * Invalidate opcode cache for file
	 */
	public static function invalidateOpcodeCache(string $file): bool
	{
		if (
			function_exists('opcache_invalidate') === true &&
			strlen(ini_get('opcache.restrict_api')) === 0
		) {
			return opcache_invalidate($file, true);
		}

		return false;
	}

	/**
	 * Checks if a file is of a certain type
	 *
	 * @param $file Full path to the file
	 * @param $value An extension or mime type
	 */
	public static function is(string $file, string $value): bool
	{
		// check for the extension
		if (in_array($value, static::extensions(), true) === true) {
			return static::extension($file) === $value;
		}

		// check for the mime type
		if (str_contains($value, '/') === true) {
			return static::mime($file) === $value;
		}

		return false;
	}

	/**
	 * Checks if the file is readable
	 */
	public static function isReadable(string $file): bool
	{
		return is_readable($file);
	}

	/**
	 * Checks if the file is writable
	 */
	public static function isWritable(string $file): bool
	{
		if (file_exists($file) === false) {
			return is_writable(dirname($file));
		}

		return is_writable($file);
	}

	/**
	 * Create a (symbolic) link to a file
	 */
	public static function link(
		string $source,
		string $link,
		string $method = 'link'
	): bool {
		Dir::make(dirname($link), true);

		if (is_file($link) === true) {
			return true;
		}

		if (is_file($source) === false) {
			throw new Exception(sprintf('The file "%s" does not exist and cannot be linked', $source));
		}

		try {
			return $method($source, $link) === true;
		} catch (Throwable) {
			return false;
		}
	}

	/**
	 * Loads a file and returns the result or `false` if the
	 * file to load does not exist
	 *
	 * @param $data Optional array of variables to extract in the variable scope
	 */
	public static function load(
		string $file,
		mixed $fallback = null,
		array $data = [],
		bool $allowOutput = true,
		bool $cache = false
	) {
		// return cached result if available
		if (
			$cache === true &&
			array_key_exists($file, static::$loadCache) === true
		) {
			return static::$loadCache[$file];
		}

		if (is_file($file) === false) {
			return $fallback;
		}

		// we use the loadIsolated() method here to prevent the included
		// file from overwriting our $fallback in this variable scope; see
		// https://www.php.net/manual/en/function.include.php#example-124
		$callback = fn () => static::loadIsolated($file, $data);

		// if the loaded file should not produce any output,
		// call the loadIsolated method via the Response class
		// which checks for unintended output and throws an error if detected
		$result = match ($allowOutput) {
			true  => $callback(),
			false => Response::guardAgainstOutput($callback),
		};

		if (
			$fallback !== null &&
			gettype($result) !== gettype($fallback)
		) {
			return $fallback;
		}

		// cache the result if requested
		if ($cache === true) {
			static::$loadCache[$file] = $result;
		}

		return $result;
	}

	/**
	 * A super simple class autoloader
	 * @since 3.7.0
	 */
	public static function loadClasses(
		array $classmap,
		string|null $base = null
	): void {
		// convert all classnames to lowercase
		$classmap = array_change_key_case($classmap);

		spl_autoload_register(
			fn ($class) => Response::guardAgainstOutput(function () use ($class, $classmap, $base) {
				$class = strtolower($class);

				if (isset($classmap[$class]) === false) {
					return false;
				}

				if ($base !== null) {
					include $base . '/' . $classmap[$class];
				} else {
					include $classmap[$class];
				}
			})
		);
	}

	/**
	 * Loads a file with as little as possible in the variable scope
	 *
	 * @param $data Optional array of variables to extract in the variable scope
	 */
	protected static function loadIsolated(string $file, array $data = [])
	{
		// extract the $data variables in this scope to be accessed by the included file;
		// protect $file against being overwritten by a $data variable
		$___file___ = $file;
		extract($data);

		return include $___file___;
	}

	/**
	 * Loads a file using `include_once()` and
	 * returns whether loading was successful
	 */
	public static function loadOnce(
		string $file,
		bool $allowOutput = true
	): bool {
		if (is_file($file) === false) {
			return false;
		}

		$callback = fn () => include_once $file;

		if ($allowOutput === false) {
			Response::guardAgainstOutput($callback);
		} else {
			$callback();
		}

		return true;
	}

	/**
	 * Returns the mime type of a file
	 */
	public static function mime(string $file): string|null
	{
		return Mime::type($file);
	}

	/**
	 * Converts a mime type to a file extension
	 */
	public static function mimeToExtension(
		string|null $mime = null
	): string|false {
		return Mime::toExtension($mime);
	}

	/**
	 * Returns the type for a given mime
	 */
	public static function mimeToType(string $mime): string|false
	{
		return static::extensionToType(Mime::toExtension($mime));
	}

	/**
	 * Get the file's last modification time.
	 *
	 * @param 'date'|'intl'|'strftime'|null $handler Custom date handler or `null`
	 *                                               for the globally configured one
	 * @return ($format is null ? int|false : string|false)
	 */
	public static function modified(
		string $file,
		string|IntlDateFormatter|null $format = null,
		string|null $handler = null
	): string|int|false {
		if (file_exists($file) !== true) {
			return false;
		}

		$modified = filemtime($file);

		return Str::date($modified, $format, $handler);
	}

	/**
	 * Moves a file to a new location
	 *
	 * @param $oldRoot The current path for the file
	 * @param $newRoot The path to the new location
	 * @param $force Force move if the target file exists
	 */
	public static function move(
		string $oldRoot,
		string $newRoot,
		bool $force = false
	): bool {
		// check if the file exists
		if (file_exists($oldRoot) === false) {
			return false;
		}

		if (file_exists($newRoot) === true) {
			if ($force === false) {
				return false;
			}

			// delete the existing file
			static::remove($newRoot);
		}

		$directory = dirname($newRoot);

		// create the parent directory if it does not exist
		if (is_dir($directory) === false) {
			Dir::make($directory, true);
		}

		// atomically moving the file will only work if
		// source and target are on the same filesystem
		if (stat($oldRoot)['dev'] === stat($directory)['dev']) {
			// same filesystem, we can move the file
			return rename($oldRoot, $newRoot) === true;
		}

		// @codeCoverageIgnoreStart
		// not the same filesystem; we need to copy
		// the file and unlink the source afterwards
		if (copy($oldRoot, $newRoot) === true) {
			return unlink($oldRoot) === true;
		}

		// copying failed, ensure the new root isn't there
		// (e.g. if the file could be created but there's no
		// more remaining disk space to write its contents)
		static::remove($newRoot);
		return false;
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Extracts the name from a file path or filename without extension
	 */
	public static function name(string $name): string
	{
		return pathinfo($name, PATHINFO_FILENAME);
	}

	/**
	 * Converts an integer size into a human readable format
	 *
	 * @param $size The file size, a file path or array of paths
	 * @param $locale Locale for number formatting,
	 *               `null` for the current locale,
	 *               `false` to disable number formatting
	 */
	public static function niceSize(
		int|string|array $size,
		string|false|null $locale = null
	): string {
		// file mode
		if (is_string($size) === true || is_array($size) === true) {
			$size = static::size($size);
		}

		// avoid errors for invalid sizes
		if ($size <= 0) {
			return '0 KB';
		}

		// the math magic
		$unit = (int)floor(log($size, 1024));
		$size = round($size / 1024 ** $unit, 2);

		// format the number if requested
		if ($locale !== false) {
			$size = I18n::formatNumber($size, $locale);
		}

		return $size . ' ' . static::$units[$unit];
	}

	/**
	 * Writes the content into the file in place
	 *
	 * @since 5.7.0
	 */
	protected static function put(
		string $file,
		mixed $content,
		bool $append = false
	): bool {
		// create the parent directory if it does not exist yet
		if (Dir::make(dirname($file)) === false) {
			return false;
		}

		if (static::isWritable($file) === false) {
			throw new Exception('The file "' . $file . '" is not writable');
		}

		$flags = $append === true ? FILE_APPEND | LOCK_EX : LOCK_EX;

		return file_put_contents($file, $content, $flags) !== false;
	}

	/**
	 * Reads a specific byte range from a file
	 * @since 5.3.0
	 *
	 * @param $offset The byte offset to start reading from
	 * @param $length The number of bytes to read (`null` = read to end)
	 */
	public static function range(
		string $file,
		int $offset = 0,
		int|null $length = null
	): string|false {
		if (str_contains($file, '://') === true) {
			return false;
		}

		// exit early on empty paths that would trigger a PHP `ValueError`
		if ($file === '') {
			return false;
		}

		return Helpers::handleErrors(
			function () use ($file, $offset, $length): string|false {
				$handle = fopen($file, 'rb');

				if ($handle === false) {
					return false; // @codeCoverageIgnore
				}

				if ($offset > 0) {
					fseek($handle, $offset);
				}

				// `fread()` fails for a length of 0,
				// e.g. for empty files or at the end of the file
				$length ??= filesize($file) - $offset;
				$content  = $length > 0 ? fread($handle, $length) : '';

				fclose($handle);
				return $content;
			},
			fn (int $errno, string $errstr): bool => str_contains($errstr, 'No such file'),
			false
		);
	}

	/**
	 * Reads the content of a file; returns `false`
	 * for URLs and files that don't exist
	 */
	public static function read(string $file): string|false
	{
		if (str_contains($file, '://') === true) {
			return false;
		}

		// exit early on empty paths that would trigger a PHP `ValueError`
		if ($file === '') {
			return false;
		}

		// on Docker Desktop mounts, a file just replaced via `rename()` can
		// fail to open for a few ms although it is still listed: retry
		for ($attempt = 1; $attempt <= 15; $attempt++) {
			// to increase performance, directly try to load the file
			// without checking if it exists; fall back to return `false`
			// if it doesn't exist while letting other warnings through
			$content = Helpers::handleErrors(
				action:    fn (): string|false => file_get_contents($file),
				condition: fn (int $errno, string $errstr): bool => str_contains($errstr, 'No such file'),
				fallback:  false
			);

			if ($content !== false) {
				return $content;
			}

			// a file that is gone or not readable (e.g. permissions)
			// does not come back by waiting
			clearstatcache(true, $file);

			if (is_readable($file) === false) {
				return false;
			}

			usleep(1000);
		}

		return false;
	}

	/**
	 * Returns the absolute path to the file if the file can be found.
	 */
	public static function realpath(
		string $file,
		string|null $in = null
	): string {
		$realpath = realpath($file);

		if ($realpath === false || is_file($realpath) === false) {
			throw new Exception(sprintf('The file does not exist at the given path: "%s"', $file));
		}

		if ($in !== null) {
			$parent = realpath($in);

			if ($parent === false || is_dir($parent) === false) {
				throw new Exception(sprintf('The parent directory does not exist: "%s"', $in));
			}

			// require a path separator boundary so that a
			// sibling file or directory sharing the same
			// name prefix (e.g. `/site2` for the parent `/site`)
			// cannot pass the containment check
			$parent = rtrim($parent, '/\\');

			if (str_starts_with($realpath, $parent . DIRECTORY_SEPARATOR) === false) {
				throw new Exception('The file is not within the parent directory');
			}
		}

		return $realpath;
	}

	/**
	 * Returns the relative path of the file
	 * starting after $in
	 */
	public static function relativepath(
		string $file,
		string|null $in = null
	): string {
		if (empty($in) === true) {
			return basename($file);
		}

		// windows
		$file = str_replace('\\', '/', $file);
		$in   = str_replace('\\', '/', $in);

		// trim trailing slashes
		$file = rtrim($file, '/');
		$in   = rtrim($in, '/');

		if (str_starts_with($file, $in . '/') === false) {
			// make the paths relative by stripping what they have
			// in common and adding `../` tokens at the start
			$fileParts = explode('/', $file);
			$inParts   = explode('/', $in);

			while (
				count($fileParts) &&
				count($inParts) &&
				($fileParts[0] === $inParts[0])
			) {
				array_shift($fileParts);
				array_shift($inParts);
			}

			return str_repeat('../', count($inParts)) . implode('/', $fileParts);
		}

		return '/' . Str::after($file, $in . '/');
	}

	/**
	 * Deletes a file
	 *
	 * ```php
	 * $remove = F::remove('test.txt');
	 * if ($remove) echo 'The file has been removed';
	 * ```
	 */
	public static function remove(string $file): bool
	{
		// a `*` only acts as glob if no file or link has that literal name
		if (
			str_contains($file, '*') === true &&
			file_exists($file) === false &&
			is_link($file) === false
		) {
			foreach (glob($file) as $f) {
				static::remove($f);
			}

			return true;
		}

		// check before resolving the path,
		// which would point to the link target
		if (is_link($file) === true) {
			return static::unlink($file);
		}

		$file = realpath($file);

		if (is_string($file) === false) {
			return true;
		}

		return static::unlink($file);
	}

	/**
	 * Changes the name of the file without
	 * touching the extension
	 *
	 * @param $overwrite Force overwrite existing files
	 */
	public static function rename(
		string $file,
		string $newName,
		bool $overwrite = false
	): string|false {
		// create the new name
		$name = static::safeName(basename($newName));

		// overwrite the root
		$newRoot = rtrim(dirname($file) . '/' . $name . '.' . static::extension($file), '.');

		// nothing has changed
		if ($newRoot === $file) {
			return $newRoot;
		}

		if (static::move($file, $newRoot, $overwrite) !== true) {
			return false;
		}

		return $newRoot;
	}

	/**
	 * Sanitize a file's name (without extension)
	 * @since 4.0.0
	 */
	public static function safeBasename(
		string $string,
		bool $extract = true
	): string {
		// extract only the name part from whole filename string
		if ($extract === true) {
			$string = static::name($string);
		}

		return Str::slug($string, '-', 'a-z0-9@._-');
	}

	/**
	 * Sanitize a file's extension
	 * @since 4.0.0
	 */
	public static function safeExtension(
		string $string,
		bool $extract = true
	): string {
		// extract only the extension part from whole filename string
		if ($extract === true) {
			$string = static::extension($string);
		}

		return Str::slug($string);
	}

	/**
	 * Sanitize a file's full name (filename and extension)
	 * to strip unwanted special characters
	 *
	 * ```php
	 * $safe = F::safeName('über genius.txt');
	 * // safe will be ueber-genius.txt
	 * ```
	 */
	public static function safeName(string $string): string
	{
		$basename  = static::safeBasename($string);
		$extension = static::safeExtension($string);

		if ($extension !== '') {
			$extension = '.' . $extension;
		}

		return $basename . $extension;
	}

	/**
	 * Tries to find similar or the same file by
	 * building a glob based on the path
	 *
	 * @return list<string>
	 */
	public static function similar(string $path, string $pattern = '*'): array
	{
		$dir       = dirname($path);
		$name      = static::name($path);
		$extension = static::extension($path);
		$glob      = $dir . '/' . $name . $pattern . '.' . $extension;
		return glob($glob) ?: [];
	}

	/**
	 * Returns the size of a file or an array of files
	 *
	 * @param $file File path or array of paths
	 */
	public static function size(string|array $file): int
	{
		if (is_array($file) === true) {
			return array_reduce(
				$file,
				fn (int $total, string $path) => $total + static::size($path),
				0
			);
		}

		if ($size = @filesize($file)) {
			return $size;
		}

		return 0;
	}

	/**
	 * Categorize the file
	 *
	 * @param $file Either the file path or extension
	 */
	public static function type(string $file): string|null
	{
		// the input is an extension itself
		$type = static::extensionToType(strtolower($file));

		if ($type !== false) {
			return $type;
		}

		$extension = static::extension($file);

		if ($extension === '' || $extension === 'tmp') {
			// detect the mime type first to get the most reliable extension
			$mime      = static::mime($file);
			$extension = static::mimeToExtension($mime);
		}

		return static::extensionToType($extension) ?: null;
	}

	/**
	 * Returns all extensions of a given file type
	 * or `null` if the file type is unknown
	 *
	 * @return list<string>|null
	 */
	public static function typeToExtensions(string $type): array|null
	{
		return static::$types[$type] ?? null;
	}

	/**
	 * Ensures that a file or link is deleted (with race condition handling)
	 * @since 3.7.4
	 */
	public static function unlink(string $file): bool
	{
		return Helpers::handleErrors(
			fn (): bool => unlink($file),
			// if the file or link was already deleted (race condition),
			fn (int $errno, string $errstr): bool => Str::endsWith($errstr, 'No such file or directory'),
			// consider it a success
			true
		);
	}

	/**
	 * Unzips a zip file
	 */
	public static function unzip(string $file, string $to): bool
	{
		return new Zip($file)->extract($to);
	}

	/**
	 * Updates a file under an exclusive lock; the `$modifier`
	 * callback receives the current file contents
	 *
	 * @since 5.5.0
	 */
	public static function update(
		string $file,
		callable $modifier
	): bool {
		// ensure the parent directory exists so `fopen('c+')`
		// can create the file if it does not yet exist
		if (Dir::make(dirname($file)) === false) {
			return false; // @codeCoverageIgnore
		}

		// `c+` opens read/write, creates the file if missing,
		// and does NOT truncate. So we can read existing
		// contents under the lock before rewriting.
		$handle = @fopen($file, 'c+');

		if ($handle === false) {
			return false;
		}

		try {
			if (flock($handle, LOCK_EX) === false) {
				return false; // @codeCoverageIgnore
			}

			$contents = stream_get_contents($handle);

			// treat an unreadable stream as empty so the
			// modifier is always handed a string
			if ($contents === false) {
				$contents = ''; // @codeCoverageIgnore
			}

			$new = $modifier($contents);

			// the modifier must return the new contents as a
			// string; `null` or any other type aborts the write
			if (is_string($new) === false) {
				return false;
			}

			// rewritten in place on purpose: replacing the file would let
			// a process waiting for this lock write into the replaced one
			rewind($handle);
			ftruncate($handle, 0);

			if (fwrite($handle, $new) === false) {
				return false; // @codeCoverageIgnore
			}

			return fflush($handle);
		} finally {
			// `fclose()` releases the `flock()` automatically
			fclose($handle);
		}
	}

	/**
	 * Returns the file as data uri
	 */
	public static function uri(string $file): string|false
	{
		if ($mime = static::mime($file)) {
			return 'data:' . $mime . ';base64,' . static::base64($file);
		}

		return false;
	}

	/**
	 * Creates a new file. An existing file is replaced in one step via a
	 * temporary file and `rename()`, so a parallel reader never sees it
	 * empty or half-written. Appending and files of another owner or group
	 * change in place. The replacement doesn't wait for `F::update()` locks:
	 * change such files only with `F::update()`.
	 *
	 * @param $file The path for the new file
	 * @param $content Either a string, an object or an array. Arrays and objects will be serialized.
	 * @param $append true: append the content to an existing file if available. false: overwrite.
	 */
	public static function write(
		string $file,
		mixed $content,
		bool $append = false
	): bool {
		if (is_array($content) === true || is_object($content) === true) {
			$content = serialize($content);
		}

		$directory = dirname($file);

		// create the parent directory if it does not exist yet
		if (Dir::make($directory) === false) {
			return false;
		}

		if (static::isWritable($file) === false) {
			throw new Exception('The file "' . $file . '" is not writable');
		}

		// appending changes the file in place, a symlink would turn into a
		// regular file, a stream can only be read once and the temporary
		// file needs a writable directory
		if (
			$append === true ||
			is_link($file) === true ||
			is_resource($content) === true ||
			is_writable($directory) === false
		) {
			return static::put($file, $content, $append);
		}

		// `tempnam()` creates the file with mode 0600, so nobody else can
		// read the content before the final mode is set;
		// the leading dot keeps the file out of the inventory
		$tmp = @tempnam($directory, '.kirby-');

		if ($tmp === false) {
			return static::put($file, $content);
		}

		try {
			// `tempnam()` silently falls back to the system temp directory;
			// a replacement would also lose the owner and group of the file
			// (`@` because another process can delete the file in the meantime)
			if (
				dirname($tmp) !== realpath($directory) ||
				(
					is_file($file) === true &&
					(
						fileowner($tmp) !== @fileowner($file) ||
						filegroup($tmp) !== @filegroup($file)
					)
				)
			) {
				return static::put($file, $content);
			}

			if (file_put_contents($tmp, $content) === false) {
				return false;
			}

			// a replaced file keeps its mode, a new file gets the default mode
			@chmod($tmp, match (is_file($file)) {
				true  => fileperms($file) & 0777,
				false => 0666 & ~umask()
			});

			// `rename()` replaces the target in one step on POSIX filesystems
			if (@rename($tmp, $file) === true) {
				return true;
			}

			// the directory was moved or removed in the meantime:
			// never recreate it with an in-place write
			if (is_dir($directory) === false) {
				return false;
			}

			// e.g. Windows while another process holds the file open
			return static::put($file, $content);
		} finally {
			// nothing left to remove after a successful `rename()`
			if (is_file($tmp) === true) {
				@unlink($tmp);
			}
		}
	}

	/**
	 * Creates a zip archive from a file, a folder or a list
	 * of files and folders, see `Zip::add()` and `Zip::save()`
	 *
	 * @param $source Path or list of paths; string keys set the entry names
	 * @throws NotFoundException If a source does not exist
	 * @throws InvalidArgumentException If an entry name is invalid or used twice
	 * @since 6.1.0
	 */
	public static function zip(
		string|array $source,
		string $to,
		bool $overwrite = false,
		bool $compress = true
	): bool {
		$zip = new Zip($to);

		foreach (A::wrap($source) as $name => $path) {
			$zip->add($path, is_int($name) === true ? null : $name);
		}

		return $zip->save($overwrite, $compress);
	}
}
