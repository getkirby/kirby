<?php

namespace Kirby\Cms\Updates;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Incident::class)]
class IncidentTest extends TestCase
{
	public function testFixedVersion(): void
	{
		$incident = new Incident([
			'fixed' => '66666.5.5, 77777.6.0, 77777.5.5'
		]);

		$this->assertSame('77777.5.5', $incident->fixedVersion('77777.0.0', '77777.7.7'));
		$this->assertSame('66666.5.5', $incident->fixedVersion('66666.0.0', '66666.6.6'));
		$this->assertSame('77777.6.0', $incident->fixedVersion('77777.6.0', '77777.7.7'));
	}

	public function testFixedVersionOutOfRange(): void
	{
		$incident = new Incident([
			'fixed' => '66666.5.5, 88888.0.0'
		]);

		$this->assertNull($incident->fixedVersion('77777.0.0', '77777.7.7'));
	}

	public function testFixedVersionWithoutFixed(): void
	{
		$incident = new Incident([]);
		$this->assertNull($incident->fixedVersion('77777.0.0', '77777.7.7'));
	}

	public static function severityProvider(): array
	{
		return [
			['critical', 4],
			['high', 3],
			['medium', 2],
			['low', 1],
			['invalid', 0],
			[null, 0]
		];
	}

	#[DataProvider('severityProvider')]
	public function testSeverity(string|null $severity, int $expected): void
	{
		$incident = new Incident(['severity' => $severity]);
		$this->assertSame($expected, $incident->severity());
	}

	public function testToArray(): void
	{
		$data = [
			'affected' => '<=77777.5.4',
			'fixed'    => '77777.5.5',
			'severity' => 'high'
		];

		$incident = new Incident($data);
		$this->assertSame($data, $incident->toArray());
	}
}
