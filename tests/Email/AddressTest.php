<?php

namespace Kirby\Email;

use Kirby\Cms\User;
use Kirby\Cms\Users;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Address::class)]
class AddressTest extends TestCase
{
	public function testConstructInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('"homer@" is not a valid email address');

		new Address('homer@');
	}

	public function testEmail(): void
	{
		$address = new Address('homer@simpson.com');
		$this->assertSame('homer@simpson.com', $address->email());
	}

	public function testFactory(): void
	{
		$address = Address::factory('homer@simpson.com');
		$this->assertSame('homer@simpson.com', $address->email());
		$this->assertNull($address->name());

		$address = Address::factory('homer@simpson.com', 'Homer');
		$this->assertSame('Homer', $address->name());
	}

	public function testFactoryAddress(): void
	{
		$address = Address::factory(new Address('homer@simpson.com', 'Homer'));
		$this->assertSame('homer@simpson.com', $address->email());
		$this->assertSame('Homer', $address->name());

		$address = Address::factory(new Address('homer@simpson.com', 'Homer'), 'Mr. Simpson');
		$this->assertSame('Mr. Simpson', $address->name());
	}

	public function testFactoryArray(): void
	{
		$address = Address::factory(['homer@simpson.com' => 'Homer']);
		$this->assertSame('homer@simpson.com', $address->email());
		$this->assertSame('Homer', $address->name());

		$address = Address::factory(['homer@simpson.com' => 'Homer'], 'Mr. Simpson');
		$this->assertSame('Mr. Simpson', $address->name());

		// only the first entry is used
		$address = Address::factory(['homer@simpson.com', 'marge@simpson.com']);
		$this->assertSame('homer@simpson.com', $address->email());
		$this->assertNull($address->name());
	}

	public function testFactoryEmpty(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Missing email address');

		Address::factory([]);
	}

	public function testFactoryUser(): void
	{
		$user    = new User(['email' => 'homer@simpson.com', 'name' => 'Homer']);
		$address = Address::factory($user);
		$this->assertSame('homer@simpson.com', $address->email());
		$this->assertSame('Homer', $address->name());

		$address = Address::factory($user, 'Mr. Simpson');
		$this->assertSame('Mr. Simpson', $address->name());

		$address = Address::factory(new User(['email' => 'homer@simpson.com']));
		$this->assertNull($address->name());

		$address = Address::factory(new User(['email' => 'homer@simpson.com', 'name' => '']));
		$this->assertNull($address->name());
	}

	public function testFactoryUsers(): void
	{
		$address = Address::factory(new Users([
			new User(['email' => 'homer@simpson.com', 'name' => 'Homer']),
			new User(['email' => 'marge@simpson.com', 'name' => 'Marge'])
		]));

		$this->assertSame('homer@simpson.com', $address->email());
		$this->assertSame('Homer', $address->name());
	}

	public function testFactoryUserWithoutEmail(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('"" is not a valid email address');

		Address::factory(new User(['id' => 'homer']));
	}

	public function testList(): void
	{
		$this->assertSame([], Address::list(null));
		$this->assertSame([], Address::list([]));

		$list = Address::list('homer@simpson.com');
		$this->assertCount(1, $list);
		$this->assertSame('homer@simpson.com', $list[0]->email());

		$list = Address::list(new Address('homer@simpson.com', 'Homer'));
		$this->assertCount(1, $list);
		$this->assertSame('Homer', $list[0]->name());

		$list = Address::list([
			'homer@simpson.com',
			'marge@simpson.com' => 'Marge',
			'bart@simpson.com'  => null,
			new User(['email' => 'lisa@simpson.com', 'name' => 'Lisa']),
			new Address('maggie@simpson.com')
		]);

		$this->assertCount(5, $list);
		$this->assertSame('homer@simpson.com', $list[0]->email());
		$this->assertNull($list[0]->name());
		$this->assertSame('marge@simpson.com', $list[1]->email());
		$this->assertSame('Marge', $list[1]->name());
		$this->assertSame('bart@simpson.com', $list[2]->email());
		$this->assertNull($list[2]->name());
		$this->assertSame('lisa@simpson.com', $list[3]->email());
		$this->assertSame('Lisa', $list[3]->name());
		$this->assertSame('maggie@simpson.com', $list[4]->email());
	}

	public function testListInvalid(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('"not-valid" is not a valid email address');

		Address::list(['homer@simpson.com', 'not-valid']);
	}

	public function testListNested(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Email addresses must be strings, users or addresses');

		Address::list([
			new Users([new User(['email' => 'homer@simpson.com'])]),
			'marge@simpson.com'
		]);
	}

	public function testListNull(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Email addresses must be strings, users or addresses');

		Address::list([null]);
	}

	public function testListUsers(): void
	{
		$list = Address::list(new Users([
			new User(['email' => 'homer@simpson.com', 'name' => 'Homer']),
			new User(['email' => 'marge@simpson.com'])
		]));

		$this->assertCount(2, $list);
		$this->assertSame('homer@simpson.com', $list[0]->email());
		$this->assertSame('Homer', $list[0]->name());
		$this->assertSame('marge@simpson.com', $list[1]->email());
		$this->assertNull($list[1]->name());
	}

	public function testName(): void
	{
		$address = new Address('homer@simpson.com');
		$this->assertNull($address->name());

		$address = new Address('homer@simpson.com', 'Homer');
		$this->assertSame('Homer', $address->name());
	}

	public function testToArray(): void
	{
		$address = new Address('homer@simpson.com', 'Homer');

		$this->assertSame([
			'email' => 'homer@simpson.com',
			'name'  => 'Homer'
		], $address->toArray());
	}
}
