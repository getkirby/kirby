<?php

namespace Kirby\Data;

use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\TestCase;
use Kirby\Toolkit\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

#[CoversClass(Yaml::class)]
#[CoversClass(YamlSymfony::class)]
class YamlSymfonyTest extends TestCase
{
	protected function setUp(): void
	{
		new App(['options' => ['yaml.handler' => 'symfony']]);
	}

	protected function tearDown(): void
	{
		new App([]);
	}

	public function testDecodeDates(): void
	{
		// a blueprint field
		$this->assertSame([
			'type' => 'date',
			'min'  => '2024-09-19',
			'max'  => '2024-09-21 18:00:00'
		], Yaml::decode("type: date\nmin: 2024-09-19\nmax: 2024-09-21 18:00:00"));

		// structure content
		$this->assertSame([
			['date' => '2024-09-21'],
			['date' => '2024-09-21 00:00:00+02:00']
		], Yaml::decode("- date: 2024-09-21\n- date: 2024-09-21T00:00:00+02:00"));

		// offsets and fractions are kept
		$this->assertSame([
			'a' => '2001-12-14 21:59:43.100000-05:00',
			'b' => '2001-12-15 02:59:43.100000+00:00'
		], Yaml::decode("a: 2001-12-14t21:59:43.10-05:00\nb: 2001-12-15T02:59:43.1Z"));

		// a quoted date is a string anyway
		$this->assertSame(
			['date' => '2024-09-21'],
			Yaml::decode("date: '2024-09-21'")
		);
	}

	public function testDecodeInvalid1(): void
	{
		// pass invalid object
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid YAML data; please pass a string');
		Yaml::decode(new stdClass());
	}

	public function testDecodeInvalid2(): void
	{
		// pass invalid int
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid YAML data; please pass a string');
		Yaml::decode(1);
	}

	public function testEncodeDecode(): void
	{
		$array = [
			'name'     => 'Homer',
			'children' => ['Lisa', 'Bart', 'Maggie']
		];

		$data = Yaml::encode($array);
		$this->assertSame(
			"name: Homer\nchildren:\n  - Lisa\n  - Bart\n  - Maggie\n",
			$data
		);

		$result = Yaml::decode($data);
		$this->assertSame($array, $result);

		$this->assertSame('[]', Yaml::encode([]));
		$this->assertSame([], Yaml::decode(''));

		$this->assertSame([], Yaml::decode(null));
		$this->assertSame(['this is' => 'an array'], Yaml::decode(['this is' => 'an array']));
	}

	public function testEncodeFloat(): void
	{
		$data = Yaml::encode([
			'number' => 3.2
		]);

		$this->assertSame('number: 3.2' . PHP_EOL, $data);
	}

	public function testEncodeFloatWithNonUSLocale(): void
	{
		$locale = Locale::get();

		setlocale(LC_ALL, 'de_DE');

		$data = Yaml::encode([
			'number' => 3.2
		]);

		$this->assertSame('number: 3.2' . PHP_EOL, $data);

		Locale::set($locale);
	}

	public function testEncodeNodeTypes(): void
	{
		$data = Yaml::encode(['test' => '']);
		$this->assertSame('test: \'\'' . PHP_EOL, $data);

		$data = Yaml::encode(['test' => null]);
		$this->assertSame('test: null' . PHP_EOL, $data);

		$data = Yaml::encode(['test' => 0]);
		$this->assertSame('test: 0' . PHP_EOL, $data);

		$data = Yaml::encode(['test' => true]);
		$this->assertSame('test: true' . PHP_EOL, $data);

		$data = Yaml::encode(['test' => false]);
		$this->assertSame('test: false' . PHP_EOL, $data);

		$data = Yaml::encode(['test' => 'string']);
		$this->assertSame('test: string' . PHP_EOL, $data);

		$data = Yaml::encode(['test' => '"string"']);
		$this->assertSame('test: \'"string"\'' . PHP_EOL, $data);
	}
}
