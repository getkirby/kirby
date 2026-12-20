<?php

namespace Kirby\Session;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Session::class)]
class SessionDataTest extends TestCase
{
	protected Session $session;

	protected function setUp(): void
	{
		$this->session = new MockSession([
			'someString' => 'someValue',
			'someInt'    => 123
		]);
	}

	protected function tearDown(): void
	{
		unset($this->session);
	}

	public function testClear(): void
	{
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->session->clear();
		$this->assertFalse($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertSame([], $this->session->get());
	}

	public function testDecrement(): void
	{
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->assertSame(123, $this->session->get('someInt'));

		$this->session->decrement('someInt', 10);
		$this->assertTrue($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertSame(113, $this->session->get('someInt'));

		$this->session->decrement('someInt', 10, 150);
		$this->assertSame(113, $this->session->get('someInt'));

		$this->session->decrement('someInt', 10, 105);
		$this->assertSame(105, $this->session->get('someInt'));

		$this->session->decrement(['someInt', 'someNewInt'], 10, -5);
		$this->assertSame(95, $this->session->get('someInt'));
		$this->assertSame(-5, $this->session->get('someNewInt'));

		$this->session->decrement('someInt', 10, 50);
		$this->assertSame(85, $this->session->get('someInt'));
	}

	public function testDecrementNegativeBy(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.invalidArgument');

		$this->session->decrement('someInt', -10);
	}

	public function testDecrementNonIntValue(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.data.decrement.nonInt');

		$this->session->decrement('someString', 10);
	}

	public function testGet(): void
	{
		// string as key
		$this->assertSame('someValue', $this->session->get('someString', 'someDefault'));
		$this->assertNull($this->session->get('someOtherString'));
		$this->assertSame('someDefault', $this->session->get('someOtherString', 'someDefault'));
		$this->assertSame(123, $this->session->get('someInt', 456));

		// all data
		$this->assertSame([
			'someString' => 'someValue',
			'someInt'    => 123
		], $this->session->get());
	}

	public function testIncrement(): void
	{
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->assertSame(123, $this->session->get('someInt'));

		$this->session->increment('someInt', 10);
		$this->assertTrue($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertSame(133, $this->session->get('someInt'));

		$this->session->increment('someInt', 10, 120);
		$this->assertSame(133, $this->session->get('someInt'));

		$this->session->increment('someInt', 10, 140);
		$this->assertSame(140, $this->session->get('someInt'));

		$this->session->increment(['someInt', 'someNewInt'], 10, 145);
		$this->assertSame(145, $this->session->get('someInt'));
		$this->assertSame(10, $this->session->get('someNewInt'));

		$this->session->increment('someInt', 10, 200);
		$this->assertSame(155, $this->session->get('someInt'));
	}

	public function testIncrementNegativeBy(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode('error.invalidArgument');

		$this->session->increment('someInt', -10);
	}

	public function testIncrementNonIntValue(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.data.increment.nonInt');

		$this->session->increment('someString', 10);
	}

	public function testPull(): void
	{
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->assertSame('someValue', $this->session->pull('someString'));
		$this->assertFalse($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertNull($this->session->get('someString'));

		$this->assertNull($this->session->pull('someOtherString'));
		$this->assertSame('someDefault', $this->session->pull('someOtherString', 'someDefault'));
	}

	public function testRemove(): void
	{
		// string as key
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->session->remove('someString');
		$this->assertFalse($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertNull($this->session->get('someString'));

		// key-value array
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->session->remove(['someString', 'someInt', 'someOtherString']);
		$this->assertFalse($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertSame([], $this->session->get());
	}

	public function testSet(): void
	{
		// string as key
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->session->set('someKey', 'someValue');
		$this->assertTrue($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertSame('someValue', $this->session->get('someKey'));

		// int as key
		$this->session->set(123, 42);
		$this->assertSame(42, $this->session->get(123));
		$this->session->increment(123, 5);
		$this->session->decrement(123, 2);
		$this->assertSame(45, $this->session->get(123));

		// key-value array
		$this->session->ensuredToken = false;
		$this->session->preparedForWriting = false;
		$this->session->set([
			'someKey1' => 'someValue1',
			'someKey2' => 'someValue2'
		]);
		$this->assertTrue($this->session->ensuredToken);
		$this->assertTrue($this->session->preparedForWriting);
		$this->assertSame('someValue1', $this->session->get('someKey1'));
		$this->assertSame('someValue2', $this->session->get('someKey2'));
	}
}
