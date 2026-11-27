<?php

namespace Kirby\Form\Field;

use DateTime;
use DateTimeImmutable;
use Kirby\Toolkit\Date;
use Kirby\Toolkit\I18n;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DateField::class)]
#[CoversClass(DateTimeField::class)]
class DateFieldTest extends TestCase
{
	public function testDisplay(): void
	{
		$field = $this->field('date');
		$this->assertSame('YYYY-MM-DD', $field->display());

		$field = $this->field('date', ['display' => 'dd.mm.yyyy']);
		$this->assertSame('DD.MM.YYYY', $field->display());

		$field = $this->field('date', ['display' => 'D. [de] MMMM yyyy']);
		$this->assertSame('D. [de] MMMM YYYY', $field->display());

		$field = $this->field('date', ['display' => '[Am] dd. MMMM']);
		$this->assertSame('[Am] DD. MMMM', $field->display());

		$field = $this->field('date', ['display' => 'dd[mm']);
		$this->assertSame('DD[MM', $field->display());
	}

	public function testDisplayWithTranslation(): void
	{
		$props = [
			'display' => [
				'en' => 'MM/DD/YYYY',
				'de' => 'DD.MM.YYYY'
			]
		];

		I18n::$locale = 'en';
		$this->assertSame('MM/DD/YYYY', $this->field('date', $props)->display());

		I18n::$locale = 'de';
		$this->assertSame('DD.MM.YYYY', $this->field('date', $props)->display());
	}

	public function testMax(): void
	{
		// a date-only field cuts it down to its own precision
		$field = $this->field('date', [
			'max' => '2020-10-31 08:15'
		]);

		$this->assertSame('2020-10-31', $field->max());

		// with a time part, the full precision is kept
		$field = $this->field('date', [
			'time' => true,
			'max'  => '2020-10-31 08:15'
		]);

		$this->assertSame('2020-10-31 08:15:00', $field->max());

		// with a time part, a date without a time includes all of its day
		$field = $this->field('date', [
			'time' => true,
			'max'  => '2020-10-31'
		]);

		$this->assertSame('2020-10-31 23:59:59', $field->max());

		// an explicit midnight stays exact
		$field = $this->field('date', [
			'time' => true,
			'max'  => '2020-10-31 00:00:00'
		]);

		$this->assertSame('2020-10-31 00:00:00', $field->max());

		// a relative date stays the moment it resolves to
		$field = $this->field('date', [
			'time' => true,
			'max'  => 'today'
		]);

		$this->assertSame(date('Y-m-d') . ' 00:00:00', $field->max());

		// without a boundary
		$field = $this->field('date');

		$this->assertNull($field->max());
	}

	public function testMin(): void
	{
		// a date-only field cuts it down to its own precision
		$field = $this->field('date', [
			'min' => '2020-10-01 09:00'
		]);

		$this->assertSame('2020-10-01', $field->min());

		// with a time part, the full precision is kept
		$field = $this->field('date', [
			'time' => true,
			'min'  => '2020-10-01 09:00'
		]);

		$this->assertSame('2020-10-01 09:00:00', $field->min());

		// without a boundary
		$field = $this->field('date');

		$this->assertNull($field->min());
	}

	public function testMinMax(): void
	{
		// empty
		$field = $this->field('date', [
			'min'   => '2020-10-01',
			'max'   => '2020-10-31'
		]);

		$this->assertTrue($field->isValid());
		$this->assertFalse($field->isInvalid());

		// no limits
		$field = $this->field('date', [
			'value' => '2020-10-10'
		]);

		$this->assertTrue($field->isValid());
		$this->assertFalse($field->isInvalid());

		// valid
		$field = $this->field('date', [
			'min'   => '2020-10-01',
			'value' => '2020-10-10',
			'max'   => '2020-10-31'
		]);

		$this->assertTrue($field->isValid());
		$this->assertFalse($field->isInvalid());

		// same day valid
		$field = $this->field('date', [
			'min'   => '2020-10-10',
			'value' => '2020-10-10',
			'max'   => '2020-10-10'
		]);

		$this->assertTrue($field->isValid());
		$this->assertFalse($field->isInvalid());

		// min & max failed
		$field = $this->field('date', [
			'min'   => '2020-10-01',
			'max'   => '2020-10-02',
			'value' => '2020-10-03'
		]);

		$this->assertFalse($field->isValid());
		$this->assertTrue($field->isInvalid());
		$this->assertSame([
			'minMax' => 'Please enter a date between 2020-10-01 and 2020-10-02',
		], $field->errors());

		// min & max failed (with time)
		$field = $this->field('date', [
			'time'  => true,
			'min'   => '2020-10-01 10:04',
			'max'   => '2020-10-02 08:15',
			'value' => '2020-10-03 12:34'
		]);

		$this->assertFalse($field->isValid());
		$this->assertTrue($field->isInvalid());
		$this->assertSame([
			'minMax' => 'Please enter a date between 2020-10-01 10:04:00 and 2020-10-02 08:15:00',
		], $field->errors());

		// min failed
		$field = $this->field('date', [
			'min'   => '2020-10-01',
			'value' => '2020-09-10'
		]);

		$this->assertFalse($field->isValid());
		$this->assertTrue($field->isInvalid());
		$this->assertSame([
			'minMax' => 'Please enter a date after 2020-10-01',
		], $field->errors());

		// max failed
		$field = $this->field('date', [
			'max'   => '2020-10-31',
			'value' => '2020-11-10'
		]);

		$this->assertFalse($field->isValid());
		$this->assertTrue($field->isInvalid());
		$this->assertSame([
			'minMax' => 'Please enter a date before 2020-10-31',
		], $field->errors());

		// max without a time valid all day (with time)
		$field = $this->field('date', [
			'time'  => true,
			'max'   => '2020-10-31',
			'value' => '2020-10-31 18:00'
		]);

		$this->assertTrue($field->isValid());

		// max without a time failed on the next day (with time)
		$field = $this->field('date', [
			'time'  => true,
			'max'   => '2020-10-31',
			'value' => '2020-11-01 00:00'
		]);

		$this->assertSame([
			'minMax' => 'Please enter a date before 2020-10-31 23:59:59',
		], $field->errors());
	}

	public function testProps(): void
	{
		$field = $this->field('date');
		$props = $field->props();

		ksort($props);

		$expected = [
			'after'       => null,
			'autofocus'   => false,
			'before'      => null,
			'calendar'    => true,
			'disabled'    => false,
			'display'     => 'YYYY-MM-DD',
			'format'      => 'Y-m-d',
			'help'        => null,
			'hidden'      => false,
			'icon'        => 'calendar',
			'label'       => 'Date',
			'max'         => null,
			'min'         => null,
			'name'        => 'date',
			'required'    => false,
			'saveable'    => true,
			'step'        => ['size' => 1, 'unit' => 'day'],
			'time'        => false,
			'translate'   => true,
			'type'        => 'date',
			'when'        => null,
			'width'       => '1/1',
		];

		$this->assertSame($expected, $props);
	}

	public function testReset(): void
	{
		$field = $this->field('date');
		$field->fill('2012-12-12');
		$this->assertSame('2012-12-12 00:00:00', $field->toFormValue());

		$field->reset();
		$this->assertSame('', $field->toFormValue());
	}

	public function testRoundToStepWithoutTime(): void
	{
		$field = $this->field('date');

		$field->fill('2026-10-01 14:35');
		$this->assertSame('2026-10-01', $field->toStoredValue());

		$field->fill('2026-10-01 23:59:59');
		$this->assertSame('2026-10-01', $field->toStoredValue());

		$field = $this->field('date', ['default' => 'now']);
		$this->assertSame(date('Y-m-d') . ' 00:00:00', $field->default());
	}

	public function testRoundToStepWithTime(): void
	{
		$field = $this->field('date', ['time' => true]);

		$field->fill('2026-10-01 23:58');
		$this->assertSame('2026-10-02 00:00:00', $field->toStoredValue());
	}

	/**
	 * @link https://github.com/getkirby/kirby/issues/3642
	 */
	public function testTimeWithDefaultNow(): void
	{
		$field = $this->field('date', [
			'time'    => true,
			'default' => 'now',
		]);

		$now = (new Date())->round('minute', 5)->toString(timezone: false);
		$this->assertSame($now, $field->default());
	}

	public function testTimeWithTimes(): void
	{
		$field = $this->field('date', [
			'time' => ['times' => false]
		]);

		$this->assertFalse($field->time()['times']);
	}

	public function testTimeWithTranslatedDisplay(): void
	{
		$props = [
			'time' => [
				'display' => [
					'en' => 'hh:mm a',
					'de' => 'HH:mm'
				]
			]
		];

		I18n::$locale = 'en';
		$this->assertSame('hh:mm a', $this->field('date', $props)->time()['display']);

		I18n::$locale = 'de';
		$this->assertSame('HH:mm', $this->field('date', $props)->time()['display']);
	}

	public function testToStoredValue(): void
	{
		// default value
		$field = $this->field('date', [
			'value' => '12.12.2012',
		]);

		$this->assertSame('2012-12-12', $field->toStoredValue());

		// empty value
		$field = $this->field('date', [
			'value'  => null,
		]);

		$this->assertSame('', $field->toStoredValue());
	}

	public static function valueProvider(): array
	{
		return [
			['12.12.2012', date('Y-m-d H:i:s', strtotime('2012-12-12'))],
			['2016-11-21', date('Y-m-d H:i:s', strtotime('2016-11-21'))],
			['2016-11-21 12:12:12', date('Y-m-d H:i:s', strtotime('2016-11-21 12:10:00')), 5],
			[new DateTime('2016-11-21 12:12:12'), date('Y-m-d H:i:s', strtotime('2016-11-21 12:10:00')), 5],
			[new DateTimeImmutable('2016-11-21'), date('Y-m-d H:i:s', strtotime('2016-11-21'))],
			['something', ''],
			[null, ''],
		];
	}

	#[DataProvider('valueProvider')]
	public function testValue($input, $expected, $step = null): void
	{
		$field = $this->field('date', [
			'value' => $input,
			'time'  => ['step' => $step]
		]);

		$this->assertSame($expected, $field->value());
	}
}
