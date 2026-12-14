<?php

namespace Kirby\Toolkit;

use DateInterval;
use DateTime;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use IntlCalendar;
use IntlDateFormatter;
use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Stringable;

/**
 * Extension for PHP's `DateTime` class
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     3.6.2
 */
class Date extends DateTime implements Stringable
{
	/**
	 * @param $datetime Datetime string, UNIX timestamp or object
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function __construct(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	) {
		// keep the exact moment and the named timezone (incl. DST rules);
		// an RFC 2822 string would only keep a fixed offset
		if (is_int($datetime) === true) {
			parent::__construct('@' . $datetime);
			$this->setTimezone(new DateTimeZone(date_default_timezone_get()));
			return;
		}

		if ($datetime instanceof DateTimeInterface) {
			parent::__construct($datetime->format('Y-m-d H:i:s.u P'));
			$this->setTimezone($datetime->getTimezone());
			return;
		}

		parent::__construct($datetime, $timezone);
	}

	/**
	 * Returns the datetime in `YYYY-MM-DD hh:mm:ss` format with timezone
	 */
	public function __toString(): string
	{
		return $this->toString('datetime');
	}

	/**
	 * Rounds the datetime value up to next value of the specified unit
	 *
	 * @param 'year'|'month'|'day'|'hour'|'minute'|'second' $unit
	 * @return $this
	 *
	 * @throws InvalidArgumentException If the unit name is invalid
	 */
	public function ceil(string $unit): static
	{
		static::validateUnit($unit);

		$this->floor($unit);
		$this->modify('+1 ' . $unit);
		return $this;
	}

	/**
	 * Returns the interval between the provided and the object's datetime
	 *
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function compare(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	): DateInterval {
		return $this->diff(new static($datetime, $timezone));
	}

	/**
	 * Gets or sets the day value
	 *
	 * @return int<1, 31>
	 */
	public function day(int|null $day = null): int
	{
		if ($day === null) {
			return (int)$this->format('d');
		}

		$this->setDate(
			$this->year(),
			$this->month(),
			$day
		);

		return $this->day();
	}

	/**
	 * Returns the first day of the week (0 = Sunday ... 6 = Saturday)
	 * for the given locale (or as defined via config option)
	 *
	 * @since 4.5.0
	 *
	 * @return int<0, 6>
	 */
	public static function firstWeekday(string $locale): int
	{
		$weekday = App::instance(lazy: true)?->option('date.weekday');

		if (is_int($weekday) === true && $weekday >= 0 && $weekday <= 6) {
			return $weekday;
		}

		// returns Monday as default first day of week
		// if `IntlCalendar` class not available
		// @codeCoverageIgnoreStart
		if (class_exists(IntlCalendar::class) === false) {
			return 1;
		}
		// @codeCoverageIgnoreEnd

		$calendar = IntlCalendar::createInstance(null, $locale);

		/** @var int<1, 7>|false $day */
		$day = $calendar->getFirstDayOfWeek();

		// if any error occurs, return Monday
		if ($day === false) {
			return 1; // @codeCoverageIgnore
		}

		// convert to 0-6 index numbering
		return $day - 1;
	}

	/**
	 * Rounds the datetime value down to the specified unit
	 *
	 * @param 'year'|'month'|'day'|'hour'|'minute'|'second' $unit
	 * @return $this
	 *
	 * @throws InvalidArgumentException If the unit name is invalid
	 */
	public function floor(string $unit): static
	{
		static::validateUnit($unit);

		$formats = [
			'year'   => 'Y-01-01',
			'month'  => 'Y-m-01',
			'day'    => 'Y-m-d',
			'hour'   => 'Y-m-d H:00:00',
			'minute' => 'Y-m-d H:i:00',
			'second' => 'Y-m-d H:i:s'
		];

		$flooredDate = $this->format($formats[$unit]);
		$this->set($flooredDate, $this->timezone());

		return $this;
	}

	/**
	 * Formats the datetime value with a custom handler
	 * or with the globally configured one
	 *
	 * @param 'date'|'intl'|'strftime'|null $handler Date handler, `null` for the configured one
	 * @return ($format is null ? int : string|false)
	 */
	public function formatWithHandler(
		string|IntlDateFormatter|null $format = null,
		string|null $handler = null
	): string|int|false {
		return Str::date($this->timestamp(), $format, $handler);
	}

	/**
	 * Gets or sets the hour value
	 *
	 * @return int<0, 23>
	 */
	public function hour(int|null $hour = null): int
	{
		if ($hour === null) {
			return (int)$this->format('H');
		}

		$this->setTime(
			$hour,
			$this->minute(),
			$this->second(),
			$this->microsecond()
		);

		return $this->hour();
	}

	/**
	 * Checks if the object's datetime is the same as the given datetime
	 *
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function is(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	): bool {
		return $this == new static($datetime, $timezone);
	}

	/**
	 * Checks if the object's datetime is after the given datetime
	 *
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function isAfter(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	): bool {
		return $this > new static($datetime, $timezone);
	}

	/**
	 * Checks if the object's datetime is before the given datetime
	 *
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function isBefore(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	): bool {
		return $this < new static($datetime, $timezone);
	}

	/**
	 * Checks if the object's datetime is between the given datetimes
	 */
	public function isBetween(
		string|int|DateTimeInterface $min,
		string|int|DateTimeInterface $max
	): bool {
		return $this->isMin($min) === true && $this->isMax($max) === true;
	}

	/**
	 * Checks if the object's datetime is at or before the given datetime
	 *
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function isMax(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	): bool {
		return $this <= new static($datetime, $timezone);
	}

	/**
	 * Checks if the object's datetime is at or after the given datetime
	 *
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function isMin(
		string|int|DateTimeInterface $datetime = 'now',
		DateTimeZone|null $timezone = null
	): bool {
		return $this >= new static($datetime, $timezone);
	}

	/**
	 * Gets the microsecond value
	 *
	 * @return int<0, 999999>
	 */
	public function microsecond(): int
	{
		return (int)$this->format('u');
	}

	/**
	 * Gets the millisecond value
	 *
	 * @return int<0, 999>
	 */
	public function millisecond(): int
	{
		return (int)$this->format('v');
	}

	/**
	 * Gets or sets the minute value
	 *
	 * @return int<0, 59>
	 */
	public function minute(int|null $minute = null): int
	{
		if ($minute === null) {
			return (int)$this->format('i');
		}

		$this->setTime(
			$this->hour(),
			$minute,
			$this->second(),
			$this->microsecond()
		);

		return $this->minute();
	}

	/**
	 * Gets or sets the month value
	 *
	 * @return int<1, 12>
	 */
	public function month(int|null $month = null): int
	{
		if ($month === null) {
			return (int)$this->format('m');
		}

		// keep the day within the new month (e.g. Jan 31 → Feb 28)
		$day = $this->day();

		$this->setDate($this->year(), $month, 1);
		$this->setDate(
			$this->year(),
			$this->month(),
			min($day, (int)$this->format('t'))
		);

		return $this->month();
	}

	/**
	 * Returns the datetime which is nearest to the object's datetime
	 *
	 * @template T of string|int|DateTimeInterface
	 * @param T ...$datetime Datetime strings, UNIX timestamps or objects
	 * @return T
	 */
	public function nearest(
		string|int|DateTimeInterface ...$datetime
	): string|int|DateTimeInterface {
		if ($datetime === []) {
			throw new InvalidArgumentException(
				message: 'At least one datetime must be provided'
			);
		}

		$timestamp = $this->timestamp();
		$nearest   = $datetime[0];
		$minDiff   = PHP_INT_MAX;

		foreach ($datetime as $item) {
			$itemObject    = new static($item, $this->timezone());
			$itemTimestamp = $itemObject->timestamp();
			$diff          = abs($timestamp - $itemTimestamp);

			if ($diff < $minDiff) {
				$minDiff = $diff;
				$nearest = $item;
			}
		}

		return $nearest;
	}

	/**
	 * Returns an instance of the current datetime
	 */
	public static function now(DateTimeZone|null $timezone = null): static
	{
		return new static('now', $timezone);
	}

	/**
	 * Tries to create an instance from the given string
	 * or fails silently by returning `null` on error
	 */
	public static function optional(
		string|int|DateTimeInterface|null $datetime = null,
		DateTimeZone|null $timezone = null
	): static|null {
		if ($datetime === null || $datetime === '') {
			return null;
		}

		try {
			return new static($datetime, $timezone);
		} catch (Exception) {
			return null;
		}
	}

	/**
	 * Rounds the date to the nearest value of the given unit
	 *
	 * @param 'year'|'month'|'day'|'hour'|'minute'|'second' $unit
	 * @param $size Rounding step starting at `0` of the specified unit
	 * @return $this
	 *
	 * @throws InvalidArgumentException If the unit name or size is invalid
	 */
	public function round(string $unit, int $size = 1): static
	{
		static::validateUnit($unit);

		// round to a step of 1 first
		$floor   = (clone $this)->floor($unit);
		$ceil    = (clone $this)->ceil($unit);
		$nearest = $this->nearest($floor, $ceil);
		$this->set($nearest);

		if ($size === 1) {
			return $this;
		}

		if (
			in_array($unit, ['day', 'month', 'year'], true) && $size !== 1 ||
			$unit === 'hour' && 24 % $size !== 0 ||
			in_array($unit, ['second', 'minute'], true) && 60 % $size !== 0
		) {
			throw new InvalidArgumentException(
				message: 'Invalid rounding size for ' . $unit
			);
		}

		$value = $this->{$unit}();
		$value = round($value / $size) * $size;
		$this->{$unit}($value);

		return $this;
	}

	/**
	 * Rounds the minutes of the given date
	 * by the defined step
	 * @since 3.7.0
	 *
	 * @param int|array{unit?: string, size?: int}|null $step
	 */
	public static function roundedTimestamp(
		string|null $date = null,
		int|array|null $step = null
	): int|null {
		if ($date = static::optional($date)) {
			if ($step !== null) {
				$step = static::stepConfig($step, [
					'unit' => 'minute',
					'size' => 1
				]);
				$date->round($step['unit'], $step['size']);
			}

			return $date->timestamp();
		}

		return null;
	}

	/**
	 * Gets or sets the second value
	 *
	 * @return int<0, 59>
	 */
	public function second(int|null $second = null): int
	{
		if ($second === null) {
			return (int)$this->format('s');
		}

		$this->setTime(
			$this->hour(),
			$this->minute(),
			$second,
			$this->microsecond()
		);

		return $this->second();
	}

	/**
	 * Overwrites the datetime value with a different one
	 *
	 * @param $datetime Datetime string, UNIX timestamp or object
	 * @param $timezone Optional default timezone if `$datetime` is string
	 */
	public function set(
		string|int|DateTimeInterface $datetime,
		DateTimeZone|null $timezone = null
	): void {
		$datetime = new static($datetime, $timezone);
		$this->setTimestamp($datetime->timestamp());
		$this->setTime(
			$this->hour(),
			$this->minute(),
			$this->second(),
			$datetime->microsecond()
		);
	}

	/**
	 * Normalizes the step configuration array for rounding
	 *
	 * @param array|string|int|null $input Full array with `size` and/or `unit` keys, `unit`
	 *                                     string, `size` int or `null` for the default
	 * @param $default Default values to use if one or both values are not provided
	 */
	public static function stepConfig(
		// no type hint to use InvalidArgumentException at the end
		$input = null,
		array $default = ['size' => 1, 'unit' => 'day']
	): array {
		if ($input === null) {
			return $default;
		}

		if (is_array($input) === true) {
			$merged = [...$default, ...$input];
			$merged['unit'] = strtolower($merged['unit']);
			return $merged;
		}

		if (is_int($input) === true) {
			return [...$default, 'size' => $input];
		}

		if (is_string($input) === true) {
			return [...$default, 'unit' => strtolower($input)];
		}

		throw new InvalidArgumentException(message: 'Invalid input');
	}

	/**
	 * Returns the time in `hh:mm:ss` format
	 *
	 * @return non-empty-string
	 */
	public function time(): string
	{
		return $this->format('H:i:s');
	}

	/**
	 * Returns the UNIX timestamp
	 */
	public function timestamp(): int
	{
		return $this->getTimestamp();
	}

	/**
	 * Returns the timezone object
	 */
	public function timezone(): DateTimeZone|false
	{
		return $this->getTimezone();
	}

	/**
	 * Returns an instance of the beginning of the current day
	 */
	public static function today(DateTimeZone|null $timezone = null): static
	{
		return new static('today', $timezone);
	}

	/**
	 * Returns the date, time or datetime in `YYYY-MM-DD hh:mm:ss` format
	 * with optional timezone
	 *
	 * @param 'date'|'time'|'datetime' $mode
	 * @param $timezone Whether the timezone is printed as well
	 * @return non-empty-string
	 *
	 * @throws InvalidArgumentException If the mode is invalid
	 */
	public function toString(
		string $mode = 'datetime',
		bool $timezone = true
	): string {
		$format = match ($mode) {
			'date'     => 'Y-m-d',
			'time'     => 'H:i:s',
			'datetime' => 'Y-m-d H:i:s',
			default    => throw new InvalidArgumentException(
				message: 'Invalid mode'
			)
		};

		if ($timezone === true) {
			$format .= 'P';
		}

		return $this->format($format);
	}

	/**
	 * Ensures that the provided string is a valid unit name
	 *
	 * @throws InvalidArgumentException
	 */
	protected static function validateUnit(string $unit): void
	{
		$units = ['year', 'month', 'day', 'hour', 'minute', 'second'];

		if (in_array($unit, $units, true) === false) {
			throw new InvalidArgumentException(
				message: 'Invalid rounding unit: ' . $unit
			);
		}
	}

	/**
	 * Gets or sets the year value
	 */
	public function year(int|null $year = null): int
	{
		if ($year === null) {
			return (int)$this->format('Y');
		}

		// keep the day within the month (e.g. Feb 29 → Feb 28)
		$day = $this->day();

		$this->setDate($year, $this->month(), 1);
		$this->setDate(
			$year,
			$this->month(),
			min($day, (int)$this->format('t'))
		);

		return $this->year();
	}
}
