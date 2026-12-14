<?php

namespace Kirby\Toolkit;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Date::class)]
class DateTest extends TestCase
{
	protected function tearDown(): void
	{
		App::destroy();
	}

	public function test__constructWithDate(): void
	{
		$date = new Date(new Date('2021-12-12'));
		$this->assertSame('2021-12-12', $date->format('Y-m-d'));
	}

	public function test__constructWithDateKeepsTimezoneAndMicroseconds(): void
	{
		$source = new DateTimeImmutable('2026-03-28 12:00:00.123456', new DateTimeZone('Europe/Berlin'));
		$date   = new Date($source);

		$this->assertSame('Europe/Berlin', $date->getTimezone()->getName());
		$this->assertSame('123456', $date->format('u'));
		$this->assertSame('2026-03-29T12:00:00+02:00', $date->modify('+1 day')->format('c'));

		// the repeated hour at the end of DST stays the same moment
		$source = new DateTimeImmutable('2026-10-25 01:30:00', new DateTimeZone('UTC'));
		$date   = new Date($source->setTimezone(new DateTimeZone('Europe/Berlin')));

		$this->assertSame($source->getTimestamp(), $date->getTimestamp());
		$this->assertSame('2026-10-25T02:30:00+01:00', $date->format('c'));
	}

	public function test__constructWithInt(): void
	{
		$date = new Date(strtotime('2021-12-12'));
		$this->assertSame('2021-12-12', $date->format('Y-m-d'));
	}

	public function test__constructWithIntKeepsDefaultTimezone(): void
	{
		$timezone = date_default_timezone_get();
		date_default_timezone_set('Europe/Berlin');

		try {
			$date = new Date(strtotime('2026-03-28 12:00:00'));
			$this->assertSame('Europe/Berlin', $date->getTimezone()->getName());
			$this->assertSame('2026-03-29T12:00:00+02:00', $date->modify('+1 day')->format('c'));
		} finally {
			date_default_timezone_set($timezone);
		}
	}

	public function test__constructWithString(): void
	{
		$date = new Date('2021-12-12');
		$this->assertSame('2021-12-12', $date->format('Y-m-d'));
	}

	public function test__toString(): void
	{
		$date = new Date('2021-12-12 12:12:12');
		$this->assertSame('2021-12-12 12:12:12+00:00', (string)$date);
	}

	public function testCeil(): void
	{
		$date = new Date('2021-12-12 12:12:12');

		$date->ceil('second');
		$this->assertSame('2021-12-12 12:12:13', $date->format('Y-m-d H:i:s'));

		$date->ceil('minute');
		$this->assertSame('2021-12-12 12:13:00', $date->format('Y-m-d H:i:s'));

		$date->ceil('hour');
		$this->assertSame('2021-12-12 13:00:00', $date->format('Y-m-d H:i:s'));

		$date->ceil('day');
		$this->assertSame('2021-12-13 00:00:00', $date->format('Y-m-d H:i:s'));

		$date->ceil('month');
		$this->assertSame('2022-01-01 00:00:00', $date->format('Y-m-d H:i:s'));

		$date->ceil('year');
		$this->assertSame('2023-01-01 00:00:00', $date->format('Y-m-d H:i:s'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid rounding unit: foo');
		$date->ceil('foo');
	}

	public function testCompare(): void
	{
		$date = new Date('2021-12-12');
		$diff = $date->compare('2021-12-10');

		$this->assertInstanceOf('DateInterval', $diff);
		$this->assertSame(1, $diff->invert);
		$this->assertSame(2, $diff->days);
	}

	public function testDay(): void
	{
		$date = new Date('2021-12-12');
		$this->assertSame(12, $date->day());
		$this->assertSame(13, $date->day(13));
		$this->assertSame('2021-12-13', $date->format('Y-m-d'));
	}

	public function testFirstWeekday(): void
	{
		$this->assertSame(1, Date::firstWeekday('de_DE'));
		$this->assertSame(0, Date::firstWeekday('en_US'));

		// invalid locale
		$this->assertSame(1, Date::firstWeekday('xxx'));

		// override via config option
		new App([
			'options' => [
				'date' => [
					'weekday' => 4
				]
			]
		]);

		$this->assertSame(4, Date::firstWeekday('en_US'));

		// out-of-range config option falls back to the locale
		new App([
			'options' => [
				'date' => [
					'weekday' => 7
				]
			]
		]);

		$this->assertSame(0, Date::firstWeekday('en_US'));
	}

	public function testFloor(): void
	{
		$date = new Date('2021-12-12 12:12:12');

		$date->floor('second');
		$this->assertSame('2021-12-12 12:12:12', $date->format('Y-m-d H:i:s'));

		$date->floor('minute');
		$this->assertSame('2021-12-12 12:12:00', $date->format('Y-m-d H:i:s'));

		$date->floor('hour');
		$this->assertSame('2021-12-12 12:00:00', $date->format('Y-m-d H:i:s'));

		$date->floor('day');
		$this->assertSame('2021-12-12 00:00:00', $date->format('Y-m-d H:i:s'));

		$date->floor('month');
		$this->assertSame('2021-12-01 00:00:00', $date->format('Y-m-d H:i:s'));

		$date->floor('year');
		$this->assertSame('2021-01-01 00:00:00', $date->format('Y-m-d H:i:s'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid rounding unit: foo');
		$date->floor('foo');
	}

	public function testFormatWithHandler(): void
	{
		$date = new Date('2020-01-29 01:01');

		// default handler (fallback to `date`)
		$this->assertSame($date->timestamp(), $date->formatWithHandler());
		$this->assertSame('29.01.2020', $date->formatWithHandler('d.m.Y'));

		// default handler (global app object)
		$app = new App([
			'options' => [
				'date' => [
					'handler' => 'intl'
				]
			]
		]);
		$app->setCurrentLanguage('en');
		$this->assertSame($date->timestamp(), $date->formatWithHandler());
		$this->assertSame('29/1/2020 01:01', $date->formatWithHandler('d/M/yyyy HH:mm'));

		// explicit `date` handler
		$this->assertSame($date->timestamp(), $date->formatWithHandler(null, 'date'));
		$this->assertSame('29.01.2020', $date->formatWithHandler('d.m.Y', 'date'));

		// `intl` handler
		$this->assertSame($date->timestamp(), $date->formatWithHandler(null, 'intl'));
		$this->assertSame('29/1/2020 01:01', $date->formatWithHandler('d/M/yyyy HH:mm', 'intl'));

		// passing custom `intl` handler
		$formatter = new IntlDateFormatter(
			'en-US',
			IntlDateFormatter::LONG,
			IntlDateFormatter::SHORT
		);
		// @todo remove str_replace when IntlDateFormatter doesn't result
		// in different spaces depending on the system its running on
		$result = $date->formatWithHandler($formatter);
		$result = str_replace("\xE2\x80\xAF", ' ', $result);
		$this->assertSame('January 29, 2020 at 1:01 AM', $result);

		// `strftime` handler
		$this->assertSame($date->timestamp(), $date->formatWithHandler(null, 'strftime'));
		$this->assertSame('29.01.2020', $date->formatWithHandler('%d.%m.%Y', 'strftime'));
	}

	public function testHour(): void
	{
		$date = new Date('12:12');
		$this->assertSame(12, $date->hour());
		$this->assertSame(13, $date->hour(13));
		$this->assertSame('13:12', $date->format('H:i'));

		// keeps the smaller units
		$date = new Date('10:20:30.123456');
		$date->hour(5);
		$this->assertSame('05:20:30.123456', $date->format('H:i:s.u'));
	}

	public function testIs(): void
	{
		$date = new Date('2021-12-12');
		$this->assertTrue($date->is('2021-12-12'));
		$this->assertFalse($date->is('2021-12-13'));
	}

	public function testIsAfter(): void
	{
		$date = new Date('2021-12-12');
		$this->assertTrue($date->isAfter('2021-12-11'));
		$this->assertFalse($date->isAfter('2021-12-13'));
	}

	public function testIsBefore(): void
	{
		$date = new Date('2021-12-12');
		$this->assertFalse($date->isBefore('2021-12-11'));
		$this->assertTrue($date->isBefore('2021-12-13'));
	}

	public function testIsBetween(): void
	{
		$date = new Date('2021-12-12');
		$this->assertTrue($date->isBetween('2021-12-12', '2021-12-12'));
		$this->assertTrue($date->isBetween('2021-12-11', '2021-12-13'));
		$this->assertFalse($date->isBetween('2021-12-13', '2021-12-14'));
	}

	public function testIsMax(): void
	{
		$date = new Date('2021-12-12');
		$this->assertTrue($date->isMax('2021-12-12'));
		$this->assertFalse($date->isMax('2021-12-11'));
	}

	public function testIsMin(): void
	{
		$date = new Date('2021-12-12');
		$this->assertTrue($date->isMin('2021-12-12'));
		$this->assertFalse($date->isMin('2021-12-13'));
	}

	public function testMicrosecond(): void
	{
		$date = new Date('2021-12-12');
		$date->modify('+500 ms');

		$this->assertSame(500000, $date->microsecond());
	}

	public function testMillisecond(): void
	{
		$date = new Date('2021-12-12');
		$date->modify('+500 ms');

		$this->assertSame(500, $date->millisecond());
	}

	public function testMinute(): void
	{
		$date = new Date('12:12');
		$this->assertSame(12, $date->minute());
		$this->assertSame(13, $date->minute(13));
		$this->assertSame('12:13', $date->format('H:i'));

		// keeps the smaller units
		$date = new Date('10:20:30.123456');
		$date->minute(5);
		$this->assertSame('10:05:30.123456', $date->format('H:i:s.u'));
	}

	public function testMonth(): void
	{
		$date = new Date('2021-12-12');
		$this->assertSame(12, $date->month());
		$this->assertSame(11, $date->month(11));
		$this->assertSame('2021-11-12', $date->format('Y-m-d'));

		// keeps the day within the new month
		$date = new Date('2026-01-31 10:20:30');
		$this->assertSame(2, $date->month(2));
		$this->assertSame('2026-02-28 10:20:30', $date->format('Y-m-d H:i:s'));

		// overflowing months still roll over into the next year
		$date = new Date('2026-01-31');
		$this->assertSame(1, $date->month(13));
		$this->assertSame('2027-01-31', $date->format('Y-m-d'));
	}

	public function testNearest(): void
	{
		$date = new Date('2021-12-12');
		$a    = new Date('2021-12-11');
		$b    = new Date('2021-12-15');
		$c    = new Date('2021-11-11');

		$this->assertSame($a, $date->nearest($a, $b, $c));
	}

	public function testNearestEmpty(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('At least one datetime must be provided');

		new Date('2021-12-12')->nearest();
	}

	public function testNow(): void
	{
		$date = Date::now();

		$this->assertSame(date('Y-m-d H:i:s'), $date->format('Y-m-d H:i:s'));
		$this->assertInstanceOf(Date::class, $date);
	}

	public function testOptional(): void
	{
		$this->assertNull(Date::optional(null));
		$this->assertNull(Date::optional(''));
		$this->assertNull(Date::optional('invalid date'));
		$this->assertInstanceOf(Date::class, Date::optional('2021-12-12'));
		$this->assertSame('2021-12-12', Date::optional(new DateTime('2021-12-12'))->format('Y-m-d'));
		$this->assertSame('2021-12-12', Date::optional(strtotime('2021-12-12'))->format('Y-m-d'));

		// `0` is a valid UNIX timestamp
		$this->assertSame(0, Date::optional(0)->timestamp());
	}

	public static function roundProvider(): array
	{
		$timezones = [
			'UTC',
			'Europe/London',
			'Europe/Berlin',
			'America/New_York',
			'Asia/Tokyo'
		];

		$inputs = [
			'1s: no change'  => ['second', 1, '2020-02-29 16:05:15', '2020-02-29 16:05:15'],
			'5s: no change'  => ['second', 5, '2020-02-29 16:05:15', '2020-02-29 16:05:15'],
			'5s: floor'      => ['second', 5, '2020-02-29 16:05:12', '2020-02-29 16:05:10'],
			'5s: ceil'       => ['second', 5, '2020-02-29 16:05:13', '2020-02-29 16:05:15'],
			'5s: carry'      => ['second', 5, '2020-02-29 16:59:58', '2020-02-29 17:00:00'],
			'1m: no change'  => ['minute', 1, '2020-02-29 16:05:15', '2020-02-29 16:05:00'],
			'1m: ceil sub'   => ['minute', 1, '2020-02-29 16:05:55', '2020-02-29 16:06:00'],
			'15m: no change' => ['minute', 1, '2020-02-29 16:07:15', '2020-02-29 16:07:00'],
			'15m: floor'     => ['minute', 15, '2020-02-29 16:07:15', '2020-02-29 16:00:00'],
			'15m: ceil'      => ['minute', 15, '2020-02-29 16:08:15', '2020-02-29 16:15:00'],
			'15m: ceil sub'  => ['minute', 15, '2020-02-29 16:07:31', '2020-02-29 16:15:00'],
			'15m: carry'     => ['minute', 15, '2020-02-29 23:53:15', '2020-03-01 00:00:00'],
			'1h: no change'  => ['hour', 1, '2020-02-29 16:05:15', '2020-02-29 16:00:00'],
			'1h: ceil sub'   => ['hour', 1, '2020-02-29 16:59:15', '2020-02-29 17:00:00'],
			'4h: no change'  => ['hour', 4, '2020-02-29 16:05:15', '2020-02-29 16:00:00'],
			'4h: floor'      => ['hour', 4, '2020-02-29 17:00:15', '2020-02-29 16:00:00'],
			'4h: ceil'       => ['hour', 4, '2020-02-29 15:08:15', '2020-02-29 16:00:00'],
			'4h: ceil sub'   => ['hour', 4, '2020-02-29 14:07:31', '2020-02-29 16:00:00'],
			'4h: carry'      => ['hour', 4, '2020-02-29 23:53:15', '2020-03-01 00:00:00'],
			'1D: no change'  => ['day', 1, '2020-02-29 09:05:15', '2020-02-29 00:00:00'],
			'1D: ceil sub'   => ['day', 1, '2020-02-29 16:05:15', '2020-03-01 00:00:00'],
			'1M: no change'  => ['month', 1, '2020-02-14 09:05:15', '2020-02-01 00:00:00'],
			'1M: ceil sub'   => ['month', 1, '2020-02-29 16:05:15', '2020-03-01 00:00:00'],
			'1Y: no change'  => ['year', 1, '2020-02-14 09:05:15', '2020-01-01 00:00:00'],
			'1Y: ceil sub'   => ['year', 1, '2020-09-29 16:05:15', '2021-01-01 00:00:00'],

			'kirby/issues/3642' => ['minute', 5, '2021-08-18 10:59:00', '2021-08-18 11:00:00']
		];

		$data = [];

		foreach ($timezones as $timezone) {
			foreach ($inputs as $label => $arguments) {
				$arguments[] = $timezone;
				$data[$label . ' ' . $timezone] = $arguments;
			}
		}

		return $data;
	}

	#[DataProvider('roundProvider')]
	public function testRound(string $unit, int $size, string $input, string $expected, string $timezone)
	{
		$date = new Date($input, new DateTimeZone($timezone));
		$this->assertSame($date, $date->round($unit, $size));
		$this->assertSame($expected, $date->format('Y-m-d H:i:s'));
	}

	public function testRoundedTimestamp(): void
	{
		$result = Date::roundedTimestamp('2021-12-12 12:12:12');
		$this->assertSame('2021-12-12 12:12:12', date('Y-m-d H:i:s', $result));
	}

	public function testRoundedTimestampWithInvalidDate(): void
	{
		$result = Date::roundedTimestamp('invalid date');
		$this->assertNull($result);
	}

	public function testRoundedTimestampWithStep(): void
	{
		$result = Date::roundedTimestamp('2021-12-12 12:12:12', [
			'unit' => 'minute',
			'size' => 5
		]);

		$this->assertSame('2021-12-12 12:10:00', date('Y-m-d H:i:s', $result));
	}

	public static function roundUnsupportedSizeProvider(): array
	{
		return [
			['second', 7],
			['minute', 7],
			['hour', 5],
			['day', 2],
			['month', 2],
			['year', 2],
		];
	}

	#[DataProvider('roundUnsupportedSizeProvider')]
	public function testRoundUnsupportedSize(string $unit, int $size): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid rounding size for ' . $unit);

		$date = new Date('2020-01-01');
		$date->round($unit, $size);
	}

	public function testRoundUnsupportedUnit(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid rounding unit: foo');

		$date = new Date('2020-01-01');
		$date->round('foo', 1);
	}

	public function testSecond(): void
	{
		$date = new Date('12:12:12');
		$this->assertSame(12, $date->second());
		$this->assertSame(13, $date->second(13));
		$this->assertSame('12:12:13', $date->format('H:i:s'));

		// keeps the smaller units
		$date = new Date('10:20:30.123456');
		$date->second(5);
		$this->assertSame('10:20:05.123456', $date->format('H:i:s.u'));
	}

	public function testSet(): void
	{
		$date = new Date('2021-12-12');

		// overwrite with timestamp
		$timestamp = strtotime('2021-12-13');
		$date->set($timestamp);
		$this->assertSame('2021-12-13', $date->format('Y-m-d'));

		// overwrite with string
		$date->set('2021-12-13');
		$this->assertSame('2021-12-13', $date->format('Y-m-d'));

		// overwrite with date object
		$date->set(new Date('2021-12-13'));
		$this->assertSame('2021-12-13', $date->format('Y-m-d'));

		// keeps the microseconds
		$date->set('2021-12-13 12:00:00.123456');
		$this->assertSame('12:00:00.123456', $date->format('H:i:s.u'));
	}

	public function testStepConfig(): void
	{
		$config = Date::stepConfig();

		$this->assertSame([
			'size' => 1,
			'unit' => 'day'
		], $config);
	}

	public function testStepConfigWithArray(): void
	{
		$config = Date::stepConfig([
			'size' => 5,
			'unit' => 'Hour'
		]);

		$this->assertSame([
			'size' => 5,
			'unit' => 'hour'
		], $config);
	}

	public function testStepConfigWithCustomDefault(): void
	{
		$config = Date::stepConfig(null, $default = [
			'size' => 5,
			'unit' => 'month'
		]);

		$this->assertSame($default, $config);
	}

	public function testStepConfigWithInt(): void
	{
		$config = Date::stepConfig(5);

		$this->assertSame([
			'size' => 5,
			'unit' => 'day'
		], $config);
	}

	public function testStepConfigWithInvalidInput(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid input');

		Date::stepConfig(new Date());
	}

	public function testStepConfigWithPartialArray(): void
	{
		// array with only size must fall back to default unit
		$this->assertSame(
			['size' => 5, 'unit' => 'day'],
			Date::stepConfig(['size' => 5])
		);

		// array with only unit must fall back to default size
		$this->assertSame(
			['size' => 1, 'unit' => 'month'],
			Date::stepConfig(['unit' => 'Month'])
		);

		// empty array = full defaults
		$this->assertSame(
			['size' => 1, 'unit' => 'day'],
			Date::stepConfig([])
		);
	}

	public function testStepConfigWithString(): void
	{
		$config = Date::stepConfig('Minute');

		$this->assertSame([
			'size' => 1,
			'unit' => 'minute'
		], $config);
	}

	public function testTime(): void
	{
		$date = new Date('2021-12-12 12:12:12');
		$this->assertSame('12:12:12', $date->time());
	}

	public function testTimestamp(): void
	{
		$date = new Date('2021-12-12');
		$timestamp = strtotime('2021-12-12');

		$this->assertSame($timestamp, $date->timestamp());
	}

	public function testTimezone(): void
	{
		$date = new Date();
		$this->assertInstanceOf('DateTimeZone', $date->timezone());
	}

	public function testToday(): void
	{
		$date = Date::today();
		$timestamp = strtotime('today');
		$this->assertSame($timestamp, $date->timestamp());
	}

	public function testToStringModeDate(): void
	{
		// with timezone
		$date = new Date('2021-12-12');
		$this->assertSame('2021-12-12+00:00', $date->toString('date'));

		// without timezone
		$this->assertSame('2021-12-12', $date->toString('date', false));
	}

	public function testToStringModeDatetime(): void
	{
		// with timezone
		$date = new Date('2021-12-12 12:12:12');
		$this->assertSame('2021-12-12 12:12:12+00:00', $date->toString());
		$this->assertSame('2021-12-12 12:12:12+00:00', $date->toString('datetime'));

		// without timezone
		$this->assertSame('2021-12-12 12:12:12', $date->toString('datetime', false));
	}

	public function testToStringModeTime(): void
	{
		// with timezone
		$date = new Date('12:12:12');
		$this->assertSame('12:12:12+00:00', $date->toString('time'));

		// without timezone
		$this->assertSame('12:12:12', $date->toString('time', false));
	}

	public function testToStringWithInvalidMode(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid mode');

		$date = new Date('12:12:12');
		$date->toString('foo');
	}

	public function testYear(): void
	{
		$date = new Date('2021-12-12');
		$this->assertSame(2021, $date->year());
		$this->assertSame(2022, $date->year(2022));
		$this->assertSame('2022-12-12', $date->format('Y-m-d'));

		// keeps the day within the month
		$date = new Date('2024-02-29');
		$this->assertSame(2025, $date->year(2025));
		$this->assertSame('2025-02-28', $date->format('Y-m-d'));
	}
}
