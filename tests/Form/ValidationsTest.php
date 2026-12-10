<?php

namespace Kirby\Form;

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Form\Field\InputField;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

class ValidationsField extends InputField
{
	use Mixin\Max;
	use Mixin\Maxlength;
	use Mixin\Min;
	use Mixin\Minlength;
	use Mixin\Options;
	use Mixin\Pattern;

	protected mixed $value = null;

	public function __construct(
		int|null $max = null,
		int|null $maxlength = null,
		int|null $min = null,
		int|null $minlength = null,
		array|string|null $options = null,
		string|null $pattern = null,
		mixed ...$args
	) {
		parent::__construct(...$args);

		$this->max       = $max;
		$this->maxlength = $maxlength;
		$this->min       = $min;
		$this->minlength = $minlength;
		$this->options   = $options;
		$this->pattern   = $pattern;
	}
}

#[CoversClass(Validations::class)]
class ValidationsTest extends TestCase
{
	protected function setUp(): void
	{
		new App([
			'roots' => [
				'index' => '/dev/null'
			]
		]);
	}

	public function testBooleanInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.validation.boolean');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);
		Validations::boolean($field, 'nope');
	}

	public function testBooleanValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);

		$this->expectNotToPerformAssertions();

		Validations::boolean($field, true);
	}

	public function testDateInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a valid date');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);
		Validations::date($field, 'somewhen');
	}

	public function testDateValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);

		$this->expectNotToPerformAssertions();

		Validations::date($field, '2012-12-12');
	}

	public function testEmailInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a valid email address');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);
		Validations::email($field, 'test[at]getkirby.com');
	}

	public function testEmailValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);

		$this->expectNotToPerformAssertions();

		Validations::email($field, 'test@getkirby.com');
	}

	public function testMaxInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a value equal to or lower than 5');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			max: 5,
			model: $page
		);

		Validations::max($field, 6);
	}

	public function testMaxLengthInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a shorter value. (max. 5 characters)');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			maxlength: 5,
			model: $page
		);

		Validations::maxlength($field, 'testest');
	}

	public function testMaxLengthValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			maxlength: 5,
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::maxlength($field, 'test');
	}

	public function testMaxValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			model: $page,
			max: 5
		);

		$this->expectNotToPerformAssertions();

		Validations::max($field, 4);
	}

	public function testMinInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a value equal to or greater than 5');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			min: 5,
			model: $page
		);

		Validations::min($field, 4);
	}

	public function testMinLengthInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a longer value. (min. 5 characters)');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			minlength: 5,
			model: $page
		);

		Validations::minlength($field, 'test');
	}

	public function testMinLengthValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			minlength: 5,
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::minlength($field, 'testest');
	}

	public function testMinValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			min: 5,
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::min($field, 6);
	}

	public function testOptionInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.validation.option');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			options: [
				['value' => 'a'],
				['value' => 'b']
			],
			model: $page
		);

		Validations::option($field, 'c');
	}

	public function testOptionsInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.validation.option');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			options: [
				['value' => 'a'],
				['value' => 'b']
			],
			model: $page
		);

		Validations::options($field, ['a', 'c']);
	}

	public function testOptionsValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			options: [
				['value' => 'a'],
				['value' => 'b']
			],
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::options($field, ['a', 'b']);
	}

	public function testOptionsWithNumericValues(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			options: [
				['value' => 36],
				['value' => 38.5]
			],
			model: $page
		);

		Validations::options($field, ['36', '38.5']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Please select a valid option');

		Validations::options($field, ['36', '40']);
	}

	public function testOptionValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			options: [
				['value' => 'a'],
				['value' => 'b']
			],
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::option($field, 'a');
	}

	public function testOptionWithNumericValues(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			options: [
				['value' => 1],
				['value' => 2.5]
			],
			model: $page
		);

		Validations::option($field, '1');
		Validations::option($field, '2.5');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Please select a valid option');

		Validations::option($field, '3');
	}

	public function testPatternInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The value does not match the expected pattern');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			pattern: '^#?([a-fA-F0-9]{6}|[a-fA-F0-9]{3})$',
			model: $page
		);

		Validations::pattern($field, '#MMM');
	}

	public function testPatternInvalidMatchButMore(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			pattern: '\d{3,4}',
			model: $page
		);

		Validations::pattern($field, '123');
		Validations::pattern($field, '1234');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The value does not match the expected pattern');

		Validations::pattern($field, '12345');
	}

	public function testPatternMultibyte(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			pattern: '.{2,4}',
			model: $page
		);

		Validations::pattern($field, 'äöü');
		Validations::pattern($field, 'äöüß');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The value does not match the expected pattern');

		Validations::pattern($field, 'äöüßä');
	}

	public static function patternNonAsciiProvider(): array
	{
		return [
			// like in the browser, `\d` and `\w` only match ASCII
			['\d+', '12', true],
			['\d+', '١٢', false],
			['\d+', '１２', false],
			['\w+', 'cafe', true],
			['\w+', 'привет', false],
			['x\bπ', 'xπ', true],
			// like in the browser, `\s` matches Unicode spaces
			['a\sb', "a\u{A0}b", true],
			['[a\s]+', "a\u{3000}a", true],
			['\S+', "a\u{A0}b", false],
			['[^\s]+', "a\u{A0}b", false],
			['\\\\s', '\s', true],
			['ä+', 'ÄÄ', true],
			// invalid UTF-8 never matches
			['.+', "caf\xC3", false],
		];
	}

	#[DataProvider('patternNonAsciiProvider')]
	public function testPatternNonAscii(
		string $pattern,
		string $value,
		bool $expected
	): void {
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			pattern: $pattern,
			model: $page
		);

		if ($expected === false) {
			$this->expectException(InvalidArgumentException::class);
			$this->expectExceptionMessage('The value does not match the expected pattern');
		} else {
			$this->expectNotToPerformAssertions();
		}

		Validations::pattern($field, $value);
	}

	public function testPatternSlashes(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			pattern: 'https?://.+',
			model: $page
		);

		Validations::pattern($field, 'https://getkirby.com');

		// already escaped slashes
		$field = new ValidationsField(
			pattern: 'a\/b',
			model: $page
		);

		Validations::pattern($field, 'a/b');

		// escaped backslash followed by a slash
		$field = new ValidationsField(
			pattern: 'a\\\\/b',
			model: $page
		);

		Validations::pattern($field, 'a\/b');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The value does not match the expected pattern');

		Validations::pattern($field, 'a/b');
	}

	public function testPatternValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			pattern: '^#?([a-fA-F0-9]{6}|[a-fA-F0-9]{3})$',
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::pattern($field, '#fff');
		Validations::pattern($field, '#222');
		Validations::pattern($field, '#afafaf');
		Validations::pattern($field, '#34b3cd');
	}

	public function testRequiredInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.validation.required');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			required: true,
			model: $page
		);

		Validations::required($field, '');
	}

	public function testRequiredValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(
			required: true,
			model: $page
		);

		$this->expectNotToPerformAssertions();

		Validations::required($field, 'something');
	}

	public function testTimeInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a valid time');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);
		Validations::time($field, '99:99');
	}

	public function testTimeValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);

		$this->expectNotToPerformAssertions();

		Validations::time($field, '10:12');
	}

	public function testUrlEmpty(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);

		$this->expectNotToPerformAssertions();

		Validations::url($field, null);
		Validations::url($field, '');
	}

	public function testUrlInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Please enter a valid URL');

		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);
		Validations::url($field, 'getkirby.com');
	}

	public function testUrlValid(): void
	{
		$page  = new Page(['slug' => 'test']);
		$field = new ValidationsField(model: $page);

		$this->expectNotToPerformAssertions();

		Validations::url($field, 'https://getkirby.com');
	}
}
