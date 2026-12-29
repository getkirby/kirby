<?php

namespace Kirby\Toolkit;

use Exception;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;

class AccessibleObject
{
	public function value(): string
	{
		return 'accessible';
	}
}

class BlockedObject
{
	#[BlockCollectionAccess]
	public function secret(): string
	{
		return 'sensitive';
	}
}

class HasMethodsObject
{
	public static array $methods = [];

	public function __call(string $name, array $args): mixed
	{
		return $this->getMethod($name)?->call($this, ...$args);
	}

	public function getMethod(string $method): \Closure|null
	{
		return static::$methods[$method] ?? null;
	}

	public function hasMethod(string $method): bool
	{
		return isset(static::$methods[$method]);
	}
}

class MagicCallObject
{
	public function __call(string $name, array $args): string
	{
		return 'magic';
	}
}

class StringObject
{
	public function __construct(
		protected string $value
	) {
	}

	public function __toString(): string
	{
		return $this->value;
	}
}

#[CoversClass(Collection::class)]
class CollectionTest extends TestCase
{
	protected Collection $collection;
	protected array $sampleData;

	protected function setUp(): void
	{
		$this->sampleData = [
			'first'  => 'My first element',
			'second' => 'My second element',
			'third'  => 'My third element',
		];

		$this->collection = new Collection($this->sampleData);
	}

	protected function assertIsUntouched(): void
	{
		// the original collection must to be untouched
		$this->assertSame($this->sampleData, $this->collection->toArray());
	}

	public function test__debuginfo(): void
	{
		$collection = new Collection(['a' => 'A', 'b' => 'B']);
		$this->assertSame(['a', 'b'], $collection->__debugInfo());
	}

	public function test__toString(): void
	{
		$collection = new Collection(['a' => 'A', 'b' => 'B']);
		$this->assertSame('a<br />b', $collection->__toString());
		$this->assertSame('a<br />b', (string)$collection);
	}

	public function testAppend(): void
	{
		// simple
		$collection = new Collection();
		$collection = $collection->append('a');
		$collection = $collection->append('b');
		$collection = $collection->append('c');

		$this->assertSame([0, 1, 2], $collection->keys());
		$this->assertSame(['a', 'b', 'c'], $collection->values());

		// with key
		$collection = new Collection();
		$collection = $collection->append('a', 'A');
		$collection = $collection->append('b', 'B');
		$collection = $collection->append('c', 'C');

		$this->assertSame(['a', 'b', 'c'], $collection->keys());
		$this->assertSame(['A', 'B', 'C'], $collection->values());

		// with too many params
		$collection = new Collection();
		$collection = $collection->append('a', 'A', 'ignore this');
		$collection = $collection->append('b', 'B', 'ignore this');
		$collection = $collection->append('c', 'C', 'ignore this');

		$this->assertSame(['a', 'b', 'c'], $collection->keys());
		$this->assertSame(['A', 'B', 'C'], $collection->values());
	}

	public function testCaseSensitive(): void
	{
		$normalCollection = new Collection([
			'lowercase' => 'test1',
			'UPPERCASE' => 'test2',
			'MiXeD'     => 'test3'
		]);
		$normalCollection->set('AnOtHeR', 'test4');
		$normalCollection->remove('upperCase');

		$this->assertSame([
			'lowercase' => 'test1',
			'mixed'     => 'test3',
			'another'   => 'test4'
		], $normalCollection->data());
		$this->assertSame('test1', $normalCollection->get('lowercase'));
		$this->assertSame('test3', $normalCollection->get('MiXeD'));
		$this->assertSame('test4', $normalCollection->get('AnOtHeR'));
		$this->assertSame('test1', $normalCollection->get('LowerCase'));
		$this->assertSame('test3', $normalCollection->get('mIxEd'));
		$this->assertSame('test4', $normalCollection->get('another'));

		$sensitiveCollection = new Collection([
			'lowercase' => 'test1',
			'UPPERCASE' => 'test2',
			'MiXeD'     => 'test3'
		], true);
		$sensitiveCollection->set('AnOtHeR', 'test4');
		$sensitiveCollection->remove('upperCase');
		$sensitiveCollection->remove('MiXeD');

		$this->assertSame([
			'lowercase' => 'test1',
			'UPPERCASE' => 'test2',
			'AnOtHeR'   => 'test4'
		], $sensitiveCollection->data());
		$this->assertSame('test1', $sensitiveCollection->get('lowercase'));
		$this->assertSame('test2', $sensitiveCollection->get('UPPERCASE'));
		$this->assertSame('test4', $sensitiveCollection->get('AnOtHeR'));
		$this->assertNull($sensitiveCollection->get('Lowercase'));
		$this->assertNull($sensitiveCollection->get('uppercase'));
		$this->assertNull($sensitiveCollection->get('another'));
	}

	public function testCount(): void
	{
		$this->assertSame(3, $this->collection->count());
		$this->assertCount(3, $this->collection);
	}

	public function testData(): void
	{
		$collection = new Collection($data = ['a' => 'A', 'b' => 'B']);
		$this->assertSame($data, $collection->data());

		$collection->data($data = ['c' => 'C', 'd' => 'D']);
		$this->assertSame($data, $collection->data());
	}

	public function testEmpty(): void
	{
		$collection = new Collection($data = ['a' => 'A', 'b' => 'B']);
		$this->assertSame($data, $collection->data());

		$collection = $collection->empty();
		$this->assertSame([], $collection->data());
	}

	public function testFilter(): void
	{
		$filtered = $this->collection->filter(
			fn ($element): bool => $element === 'My second element'
		);

		$this->assertSame('My second element', $filtered->first());
		$this->assertSame('My second element', $filtered->last());
		$this->assertCount(1, $filtered);
		$this->assertIsUntouched();
	}

	public function testFirst(): void
	{
		$this->assertNull((new Collection())->first());
		$this->assertSame('My first element', $this->collection->first());
	}

	public function testFlip(): void
	{
		$this->assertSame(array_reverse($this->sampleData, true), $this->collection->flip()->toArray());
		$this->assertSame($this->sampleData, $this->collection->flip()->flip()->toArray());
		$this->assertIsUntouched();
	}

	public function testGetAttributeFromArray(): void
	{
		$collection = new Collection([
			'a' => [
				'username' => 'Homer',
				'tags' => 'simpson, male'
			],
			'b' => [
				'username' => 'Marge',
				'tags' => 'simpson, female'
			],
		]);

		$this->assertSame('Homer', $collection->getAttribute($collection->first(), 'username'));
		$this->assertSame('Marge', $collection->getAttribute($collection->last(), 'username'));

		// split with default comma separator (bool true)
		$this->assertSame(['simpson', 'male'], $collection->getAttribute($collection->first(), 'tags', true));
		$this->assertSame(['simpson', 'female'], $collection->getAttribute($collection->last(), 'tags', true));

		// split with explicit comma separator (string ',')
		$this->assertSame(['simpson', 'male'], $collection->getAttribute($collection->first(), 'tags', ','));
		$this->assertSame(['simpson', 'female'], $collection->getAttribute($collection->last(), 'tags', ','));

		// split with non-comma separator
		$collection2 = new Collection([
			'a' => ['username' => 'Homer', 'tags' => 'simpson; male'],
			'b' => ['username' => 'Marge', 'tags' => 'simpson; female'],
		]);

		$this->assertSame(['simpson', 'male'], $collection2->getAttribute($collection2->first(), 'tags', ';'));
		$this->assertSame(['simpson', 'female'], $collection2->getAttribute($collection2->last(), 'tags', ';'));
	}

	public function testGetAttributeFromObject(): void
	{
		$collection = new Collection([
			'a' => new Obj([
				'username' => 'Homer'
			]),
			'b' => new Obj([
				'username' => 'Marge'
			]),
		]);

		$this->assertSame('Homer', $collection->getAttribute($collection->first(), 'username'));
		$this->assertSame('Marge', $collection->getAttribute($collection->last(), 'username'));
	}

	public function testGetAttributeFromObjectAccessibleMethod(): void
	{
		$obj        = new AccessibleObject();
		$collection = new Collection([$obj]);
		$this->assertSame('accessible', $collection->getAttribute($obj, 'value'));
	}

	public function testGetAttributeFromObjectBlockedMethod(): void
	{
		$obj        = new BlockedObject();
		$collection = new Collection([$obj]);
		$this->assertNull($collection->getAttribute($obj, 'secret'));
	}

	public function testGetAttributeFromObjectViaHasMethods(): void
	{
		HasMethodsObject::$methods['custom'] = fn (): string => 'custom value';
		$obj        = new HasMethodsObject();
		$collection = new Collection([$obj]);
		$this->assertSame('custom value', $collection->getAttribute($obj, 'custom'));
		HasMethodsObject::$methods = [];
	}

	public function testGetAttributeFromObjectViaMagicCall(): void
	{
		$obj        = new MagicCallObject();
		$collection = new Collection([$obj]);
		$this->assertSame('magic', $collection->getAttribute($obj, 'anything'));
	}

	public function testGetters(): void
	{
		$this->assertSame('My first element', $this->collection->first);
		$this->assertSame('My second element', $this->collection->second);
		$this->assertSame('My third element', $this->collection->third);

		$this->assertSame('My first element', $this->collection->first());
		$this->assertSame('My second element', $this->collection->second());
		$this->assertSame('My third element', $this->collection->third());

		$this->assertSame('My first element', $this->collection->get('first'));
		$this->assertSame('My second element', $this->collection->get('second'));
		$this->assertSame('My third element', $this->collection->get('third'));

		$this->assertNull($this->collection->get('fourth'));
	}

	public function testGettersCaseSensitive(): void
	{
		$collection = new Collection($this->sampleData, true);

		$this->assertSame('My first element', $collection->get('first'));
		$this->assertNull($collection->get('FIRst'));
	}

	public function testGroup(): void
	{
		$collection = new Collection();

		$collection->user1 = [
			'username' => 'peter',
			'group'    => 'admin'
		];

		$collection->user2 = [
			'username' => 'paul',
			'group'    => 'admin'
		];

		$collection->user3 = [
			'username' => 'mary',
			'group'    => 'client'
		];

		$groups = $collection->group(fn ($item) => $item['group']);
		$this->assertCount(2, $groups->admin());
		$this->assertCount(1, $groups->client());

		$firstAdmin = $groups->admin()->first();
		$this->assertSame('peter', $firstAdmin['username']);

		// alias
		$groups = $collection->groupBy(fn ($item) => $item['group']);
		$this->assertCount(2, $groups->admin());
		$this->assertCount(1, $groups->client());
	}

	public function testGroupArray(): void
	{
		$collection = new Collection(['a' => 'A']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('You cannot group by arrays or objects');

		$collection->group(fn ($item): array => ['a' => 'b']);
	}

	public function testGroupBy(): void
	{
		$collection = new Collection();

		$collection->user1 = [
			'username' => 'peter',
			'group'    => 'admin'
		];

		$collection->user2 = [
			'username' => 'paul',
			'group'    => 'admin'
		];

		$collection->user3 = [
			'username' => 'mary',
			'group'    => 'client'
		];

		$groups = $collection->group('group');

		$this->assertCount(2, $groups->admin());
		$this->assertCount(1, $groups->client());

		$firstAdmin = $groups->admin()->first();
		$this->assertSame('peter', $firstAdmin['username']);
	}

	public function testGroupByCallableCaseSensitive(): void
	{
		$collection = new Collection();

		$collection->taylor = [
			'name' => 'Taylor',
			'genre' => 'Pop',
		];

		$collection->justin = [
			'name' => 'Justin',
			'genre' => 'Pop',
		];

		$collection->aubrey = [
			'name' => 'Aubrey',
			'genre' => 'Hip-Hop',
		];

		$collection->kayne = [
			'name' => 'kayne',
			'genre' => 'hip-hop',
		];

		$groupsCaseInsensitive = $collection->group(fn (array $item) => $item['genre'], true);

		$this->assertCount(2, $groupsCaseInsensitive);
		$this->assertTrue($groupsCaseInsensitive->has('pop'));
		$this->assertTrue($groupsCaseInsensitive->has('hip-hop'));

		$groupsCaseSensitive = $collection->group(fn (array $item) => $item['genre'], false);

		$this->assertCount(3, $groupsCaseSensitive);
		$this->assertTrue($groupsCaseSensitive->has('Pop'));
		$this->assertTrue($groupsCaseSensitive->has('Hip-Hop'));
		$this->assertTrue($groupsCaseSensitive->has('hip-hop'));
	}

	public function testGroupByWithInvalidKey(): void
	{
		$collection = new Collection(['a' => 'A']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Can only group by string values or by providing a callback function');

		$collection->group(1);
	}

	public function testGroupObject(): void
	{
		$collection = new Collection(['a' => 'A']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('You cannot group by arrays or objects');

		$collection->group(fn ($item): Obj => new Obj(['a' => 'b']));
	}

	public function testGroupStringObject(): void
	{
		$collection = new Collection();

		$collection->user1 = [
			'username' => 'peter',
			'group'    => new StringObject('admin')
		];

		$collection->user2 = [
			'username' => 'paul',
			'group'    => new StringObject('admin')
		];

		$collection->user3 = [
			'username' => 'mary',
			'group'    => new StringObject('client')
		];

		$groups = $collection->group(fn ($item) => $item['group']);
		$this->assertCount(2, $groups->admin());
		$this->assertCount(1, $groups->client());

		$firstAdmin = $groups->admin()->first();
		$this->assertSame('peter', $firstAdmin['username']);
	}

	public function testGroupWithInvalidKey(): void
	{
		$collection = new Collection(['a' => 'A']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid grouping value for key: a');

		$collection->group(fn ($item) => false);
	}

	public function testIndexOf(): void
	{
		$this->assertSame(1, $this->collection->indexOf('My second element'));
	}

	public function testIntersection()
	{
		$collection1 = new Collection([
			'a' => $a = new StringObject('a'),
			'b' => $b = new StringObject('b'),
			'c' => $c = new StringObject('c')
		]);

		$collection2 = new Collection([
			'c' => $c,
			'd' => $d = new StringObject('d'),
			'b' => $b
		]);

		$collection3 = new Collection([
			'd' => $d,
			'e' => $e = new StringObject('e')
		]);

		// 1 with 2
		$result = $collection1->intersection($collection2);

		$this->assertCount(2, $result);
		$this->assertSame($b, $result->first());
		$this->assertSame($c, $result->last());

		// 2 with 1
		$result = $collection2->intersection($collection1);

		$this->assertCount(2, $result);
		$this->assertSame($c, $result->first());
		$this->assertSame($b, $result->last());

		// 1 with 3
		$result = $collection1->intersection($collection3);

		$this->assertCount(0, $result);

		// 3 with 2
		$result = $collection3->intersection($collection2);

		$this->assertCount(1, $result);
		$this->assertSame($d, $result->first());
	}

	public function testIntersects(): void
	{
		$collection1 = new Collection([
			'a' => $a = new StringObject('a'),
			'b' => $b = new StringObject('b'),
			'c' => $c = new StringObject('c')
		]);

		$collection2 = new Collection([
			'c' => $c,
			'd' => $d = new StringObject('d'),
			'b' => $b
		]);

		$collection3 = new Collection([
			'd' => $d,
			'e' => $e = new StringObject('e')
		]);

		// 1 with 2
		$this->assertTrue($collection1->intersects($collection2));

		// 2 with 1
		$this->assertTrue($collection2->intersects($collection1));

		// 1 with 3
		$this->assertFalse($collection1->intersects($collection3));

		// 3 with 2
		$this->assertTrue($collection3->intersects($collection2));
	}

	public function testIsEmpty(): void
	{
		$collection = new Collection([
			['name'  => 'Bastian'],
			['name' => 'Nico']
		]);

		$this->assertTrue($collection->isNotEmpty());
		$this->assertFalse($collection->isEmpty());
	}

	public function testIsEven(): void
	{
		$collection = new Collection(['a' => 'a']);
		$this->assertFalse($collection->isEven());

		$collection = new Collection(['a' => 'a', 'b' => 'b']);
		$this->assertTrue($collection->isEven());
	}

	public function testIsNotEmpty(): void
	{
		$collection = new Collection([]);

		$this->assertTrue($collection->isEmpty());
		$this->assertFalse($collection->isNotEmpty());
	}

	public function testIsOdd(): void
	{
		$collection = new Collection(['a' => 'a']);
		$this->assertTrue($collection->isOdd());

		$collection = new Collection(['a' => 'a', 'b' => 'b']);
		$this->assertFalse($collection->isOdd());
	}

	public function testIsset(): void
	{
		$this->assertTrue(isset($this->collection->first));
		$this->assertFalse(isset($this->collection->super));
	}

	public function testJoin(): void
	{
		$collection = new Collection([
			'a' => 'd',
			'b' => 'e',
			'c' => 'f',
		]);

		$this->assertSame('d, e, f', $collection->join());
		$this->assertSame('d-e-f', $collection->join('-'));
		$this->assertSame('D, E, F', $collection->join(as: Str::upper(...)));
		$this->assertSame('DEF', $collection->join('', Str::upper(...)));
	}

	public function testKeyOf(): void
	{
		$this->assertSame('second', $this->collection->keyOf('My second element'));
	}

	public function testKeys(): void
	{
		$this->assertSame(['first', 'second', 'third'], $this->collection->keys());
	}

	public function testLast(): void
	{
		$this->assertNull((new Collection())->last());
		$this->assertSame('My third element', $this->collection->last());
	}

	public function testMap(): void
	{
		$collection = new Collection(['a' => 1, 'b' => 2]);
		$result     = $collection->map(fn ($item): int|float => $item * 2);
		$this->assertSame(['a' => 2, 'b' => 4], $result->data());
		$this->assertSame(['a' => 1, 'b' => 2], $collection->data());
	}

	public function testNotAndWithout(): void
	{
		// remove elements
		$this->assertSame('My second element', $this->collection->not('first')->first());
		$this->assertCount(1, $this->collection->not('second')->not('third'));
		$this->assertCount(0, $this->collection->not('first', 'second', 'third'));

		// also check the alternative
		$this->assertSame('My second element', $this->collection->without('first')->first());
		$this->assertCount(1, $this->collection->without('second')->not('third'));
		$this->assertCount(0, $this->collection->without('first', 'second', 'third'));

		$this->assertIsUntouched();
	}

	public function testNotWithPropertyNames(): void
	{
		$collection = new Collection([
			'data'          => 'a',
			'caseSensitive' => 'b',
			'pagination'    => 'c',
			'other'         => 'd'
		]);

		$result = $collection->not('data');
		$this->assertSame(['casesensitive', 'pagination', 'other'], $result->keys());

		$result = $collection->not('caseSensitive', 'pagination');
		$this->assertSame(['data', 'other'], $result->keys());
		$this->assertSame('a', $result->get('DATA'));
		$this->assertNull($result->pagination());
	}

	public function testNth(): void
	{
		$this->assertSame('My first element', $this->collection->nth(0));
		$this->assertSame('My second element', $this->collection->nth(1));
		$this->assertSame('My third element', $this->collection->nth(2));
		$this->assertNull($this->collection->nth(3));
	}

	public function testOffsetAndLimit(): void
	{
		$this->assertSame(array_slice($this->sampleData, 1), $this->collection->offset(1)->toArray());
		$this->assertSame(array_slice($this->sampleData, 0, 1), $this->collection->limit(1)->toArray());
		$this->assertSame(array_slice($this->sampleData, 1, 1), $this->collection->offset(1)->limit(1)->toArray());
		$this->assertIsUntouched();
	}

	public function testPrepend(): void
	{
		// simple
		$collection = new Collection(['b', 'c']);
		$collection = $collection->prepend('a');

		$this->assertSame([0, 1, 2], $collection->keys());
		$this->assertSame(['a', 'b', 'c'], $collection->values());

		// with key
		$collection = new Collection(['b' => 'B', 'c' => 'C']);
		$collection = $collection->prepend('a', 'A');

		$this->assertSame(['a', 'b', 'c'], $collection->keys());
		$this->assertSame(['A', 'B', 'C'], $collection->values());

		// with too many params
		$collection = new Collection(['b' => 'B', 'c' => 'C']);
		$collection = $collection->prepend('a', 'A', 'ignore this');

		$this->assertSame(['a', 'b', 'c'], $collection->keys());
		$this->assertSame(['A', 'B', 'C'], $collection->values());
	}

	public function testQuery(): void
	{
		$collection = new Collection([
			'one'   => 'eins',
			'two'   => 'zwei',
			'three' => 'drei',
			'four'  => 'vier'
		]);

		$this->assertSame([
			'two'   => 'zwei',
			'four'  => 'vier'
		], $collection->query([
			'not'    => ['three'],
			'offset' => 1,
			'limit'  => 2
		])->toArray());
	}

	public function testQueryFilter(): void
	{
		$collection = new Collection([
			[
				'name'  => 'Bastian',
				'role'  => 'founder'
			],
			[
				'name' => 'Nico',
				'role' => 'developer'
			]
		]);

		$this->assertSame([
			[
				'name'  => 'Bastian',
				'role'  => 'founder'
			]
		], $collection->query([
			'filter' => [
				[
					'field'    => 'name',
					'operator' => '*=',
					'value'    => 'Bast'
				]
			]
		])->toArray());
	}

	public function testQueryOffsetAndLimitOfWrongType(): void
	{
		$collection = new Collection([
			'one'   => 'eins',
			'two'   => 'zwei',
			'three' => 'drei'
		]);

		// integer strings count
		$this->assertSame([
			'two' => 'zwei'
		], $collection->query([
			'offset' => '1',
			'limit'  => ' 1 '
		])->toArray());

		// other values are ignored
		$this->assertSame($collection->toArray(), $collection->query([
			'offset' => 'abc',
			'limit'  => []
		])->toArray());
	}

	public function testQueryPaginate(): void
	{
		$collection = new Collection([
			'one'   => 'eins',
			'two'   => 'zwei',
			'three' => 'drei',
			'four'  => 'vier'
		]);

		$this->assertSame([
			'three' => 'drei',
			'four'  => 'vier'
		], $collection->query([
			'paginate' => [
				'limit' => 2,
				'page'  => 2
			]
		])->toArray());
	}

	public function testQueryPaginateOfWrongType(): void
	{
		$collection = new Collection([
			'one'   => 'eins',
			'two'   => 'zwei',
			'three' => 'drei'
		]);

		// integer strings count
		$this->assertSame([
			'two' => 'zwei'
		], $collection->query([
			'paginate' => ['limit' => '1', 'page' => '2']
		])->toArray());

		// a limit or page below 1 or of the wrong type is ignored
		$result = $collection->query([
			'paginate' => ['limit' => 'abc', 'page' => -1]
		]);

		$this->assertSame(20, $result->pagination()->limit());
		$this->assertSame(1, $result->pagination()->page());

		$result = $collection->query(['paginate' => -1]);
		$this->assertNull($result->pagination());
		$this->assertCount(3, $result);
	}

	public function testQuerySortBy(): void
	{
		$collection = new Collection([
			[
				'name'  => 'Bastian',
				'role'  => 'founder'
			],
			[
				'name' => 'Nico',
				'role' => 'developer'
			]
		]);

		$this->assertSame('Nico', $collection->query([
			'sortBy' => 'name desc'
		])->first()['name']);
		$this->assertSame('Bastian', $collection->query([
			'sortBy' => ['name', 'asc']
		])->first()['name']);
	}

	public function testQuerySortByComma(): void
	{
		$collection = new Collection([
			'one'   => ['key' => 'erei', 'value' => 'arsz'],
			'two'   => ['key' => 'zwei', 'value' => 'fors'],
			'three' => ['key' => 'erei', 'value' => 'beck'],
			'four'  => ['key' => 'vier', 'value' => 'tars']
		]);

		$results = $collection->query(['sortBy' => 'key asc, value desc'])->toArray();

		$this->assertSame([
			'three',
			'one',
			'four',
			'two',
		], array_keys($results));
	}

	public function testRandom(): void
	{
		$collection = new Collection([
			'one' => 'eins',
			'two' => 'zwei',
			'three' => 'drei',
			'four' => 'vier'
		]);
		$collectionKeys = array_flip($collection->keys());
		$collectionValues = array_flip($collection->values());

		// Assert existence and correctness of keys
		$random1 = $collection->random();
		$this->assertSame($collection->findByKey($random1->keys()[0]), $random1->first());

		// Assert order of keys in non-shuffled random
		$random2 = $collection->random(2);
		$this->assertTrue($collectionKeys[$random2->keys()[0]] < $collectionKeys[$random2->keys()[1]]);

		$random3 = $collection->random(3, true);
		foreach ($random3 as $key => $value) {
			$this->assertContains($key, $collection->keys());
			$this->assertContains($value, $collection->values());
			$this->assertSame($collectionKeys[$key], $collectionValues[$value]);
		}
	}

	public function testRemoveMultiple(): void
	{
		$collection = new Collection();

		$collection->set('a', 'A');
		$collection->set('b', 'B');
		$collection->set('c', 'C');

		$this->assertCount(3, $collection);

		foreach ($collection as $key => $item) {
			$collection->__unset($key);
		}

		$this->assertCount(0, $collection);
	}

	public function testSetters(): void
	{
		$this->collection->fourth = 'My fourth element';
		$this->collection->fifth  = 'My fifth element';

		$this->assertSame('My fourth element', $this->collection->fourth);
		$this->assertSame('My fifth element', $this->collection->fifth);

		$this->assertSame('My fourth element', $this->collection->fourth());
		$this->assertSame('My fifth element', $this->collection->fifth());

		$this->assertSame('My fourth element', $this->collection->get('fourth'));
		$this->assertSame('My fifth element', $this->collection->get('fifth'));
	}

	public function testShuffle(): void
	{
		$this->assertInstanceOf(Collection::class, $this->collection->shuffle());
		$this->assertIsUntouched();
	}

	public function testSlice(): void
	{
		$this->assertSame(array_slice($this->sampleData, 1), $this->collection->slice(1)->toArray());
		$this->assertCount(2, $this->collection->slice(1));
		$this->assertSame(array_slice($this->sampleData, 0, 1), $this->collection->slice(0, 1)->toArray());
		$this->assertCount(1, $this->collection->slice(0, 1));
		$this->assertIsUntouched();
	}

	public function testToArray(): void
	{
		// associative
		$collection = new Collection($input = ['a' => 'value A', 'b' => 'value B']);
		$this->assertSame($input, $collection->toArray());

		// non-associative
		$collection = new Collection($input = ['a', 'b', 'c']);
		$this->assertSame($input, $collection->toArray());

		// with mapping
		$collection = new Collection(['a' => 1, 'b' => 2]);
		$this->assertSame(['a' => 2, 'b' => 4], $collection->toArray(fn ($item): int|float => $item * 2));
	}

	public function testToJson(): void
	{
		// associative
		$collection = new Collection(['a' => 'value A', 'b' => 'value B']);
		$this->assertSame('{"a":"value A","b":"value B"}', $collection->toJson());

		// non-associative
		$collection = new Collection(['a', 'b', 'c']);
		$this->assertSame('["a","b","c"]', $collection->toJson());
	}

	public function testToJsonFailure(): void
	{
		$collection = new Collection(['invalid' => "\xb1\x31"]);
		$this->expectException(JsonException::class);
		$collection->toJson();
	}

	public function testToString(): void
	{
		// associative
		$collection = new Collection(['a' => 'value A', 'b' => 'value B']);
		$this->assertSame('a<br />b', $collection->toString());

		// non-associative
		$collection = new Collection(['a', 'b', 'c']);
		$this->assertSame('0<br />1<br />2', $collection->toString());
	}

	public function testValues(): void
	{
		$this->assertSame([
			'My first element',
			'My second element',
			'My third element'
		], $this->collection->values());
	}

	public function testValuesMap(): void
	{
		$values = $this->collection->values(
			fn ($item): string => Str::after($item, 'My ')
		);

		$this->assertSame([
			'first element',
			'second element',
			'third element'
		], $values);
	}

	public function testWhen(): void
	{
		$collection = new Collection([
			[
				'name'  => 'Bastian',
				'color' => 'blue'
			],
			[
				'name' => 'Nico',
				'color' => 'green'
			],
			[
				'name' => 'Lukas',
				'color' => 'yellow'
			],
			[
				'name'  => 'Sonja',
				'color' => 'red'
			]
		]);

		$phpunit           = $this;
		$expectedCondition = null;

		$callback = function ($condition) use ($phpunit, &$expectedCondition) {
			$phpunit->assertSame($expectedCondition, $condition);
			return $this->sortBy('name', 'asc');
		};

		$fallback = function ($condition) use ($phpunit, &$expectedCondition) {
			$phpunit->assertSame($expectedCondition, $condition);
			return $this->sortBy('name', 'desc');
		};

		$sorted = $collection->when($expectedCondition = true, $callback);
		$this->assertSame('Bastian', $sorted->nth(0)['name']);
		$this->assertSame('Lukas', $sorted->nth(1)['name']);
		$this->assertSame('Nico', $sorted->nth(2)['name']);
		$this->assertSame('Sonja', $sorted->nth(3)['name']);

		$sorted = $collection->when($expectedCondition = 'this is truthy', $callback);
		$this->assertSame('Bastian', $sorted->nth(0)['name']);
		$this->assertSame('Lukas', $sorted->nth(1)['name']);
		$this->assertSame('Nico', $sorted->nth(2)['name']);
		$this->assertSame('Sonja', $sorted->nth(3)['name']);

		$sorted = $collection->when($expectedCondition = true, $callback, $fallback);
		$this->assertSame('Bastian', $sorted->nth(0)['name']);
		$this->assertSame('Lukas', $sorted->nth(1)['name']);
		$this->assertSame('Nico', $sorted->nth(2)['name']);
		$this->assertSame('Sonja', $sorted->nth(3)['name']);

		$sorted = $collection->when($expectedCondition = false, $callback);
		$this->assertSame('Bastian', $sorted->nth(0)['name']);
		$this->assertSame('Nico', $sorted->nth(1)['name']);
		$this->assertSame('Lukas', $sorted->nth(2)['name']);
		$this->assertSame('Sonja', $sorted->nth(3)['name']);

		$sorted = $collection->when($expectedCondition = false, $callback, $fallback);
		$this->assertSame('Sonja', $sorted->nth(0)['name']);
		$this->assertSame('Nico', $sorted->nth(1)['name']);
		$this->assertSame('Lukas', $sorted->nth(2)['name']);
		$this->assertSame('Bastian', $sorted->nth(3)['name']);

		$sorted = $collection->when($expectedCondition = null, $callback, $fallback);
		$this->assertSame('Sonja', $sorted->nth(0)['name']);
		$this->assertSame('Nico', $sorted->nth(1)['name']);
		$this->assertSame('Lukas', $sorted->nth(2)['name']);
		$this->assertSame('Bastian', $sorted->nth(3)['name']);
	}
}
