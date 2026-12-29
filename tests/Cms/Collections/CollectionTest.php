<?php

namespace Kirby\Cms;

use Exception;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Obj;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

class MockObject
{
	protected string|null $group;
	protected string|Field $id;

	public function __construct(array $props = [])
	{
		$this->id    = $props['id'];
		$this->group = $props['group'] ?? null;
	}

	public function group(): string|null
	{
		return $this->group;
	}

	public function id(): string|Field
	{
		return $this->id;
	}

	public function toArray(): array
	{
		return ['id' => $this->id];
	}

	public function uuid(): string|Field
	{
		return $this->id;
	}
}

class MockObjectWith__CallException
{
	public function __call($name, $arguments)
	{
		throw new Exception('Test exception');
	}
}

#[CoversClass(Collection::class)]
class CollectionTest extends TestCase
{
	public function testAddCollectionWithNumericIds(): void
	{
		$a = new Collection([
			new MockObject(['id' => '2023'])
		]);

		$b = new Collection([
			new MockObject(['id' => '2024']),
			new MockObject(['id' => '2023'])
		]);

		$c = $a->add($b);

		$this->assertSame([2023, 2024], $c->keys());
		$this->assertSame('2024', $c->find('2024')->id());
	}

	public function testAppend(): void
	{
		$a = new MockObject(['id' => 'a', 'name' => 'A']);
		$b = new MockObject(['id' => 'b', 'name' => 'B']);
		$c = new Obj(['id' => 'c', 'name' => 'C']);
		$d = new stdClass();
		$d->id = 'd';
		$d->name = 'D';

		// with custom keys
		$collection = new Collection();
		$collection = $collection->append('key-a', $a);
		$collection = $collection->append('key-b', $b);
		$collection = $collection->append('key-c', $c);
		$collection = $collection->append('key-d', $d);
		$collection = $collection->append('key-e', 'a simple string');

		$this->assertSame(['key-a', 'key-b', 'key-c', 'key-d', 'key-e'], $collection->keys());
		$this->assertSame([$a, $b, $c, $d, 'a simple string'], $collection->values());

		// with automatic keys
		$collection = new Collection();
		$collection = $collection->append($a);
		$collection = $collection->append($b);
		$collection = $collection->append($c);
		$collection = $collection->append($d);
		$collection = $collection->append('a simple string');

		$this->assertSame(['a', 'b', 'c', 0, 1], $collection->keys());
		$this->assertSame([$a, $b, $c, $d, 'a simple string'], $collection->values());
	}

	public function testAppendWith__CallException(): void
	{
		$collection = new Collection();
		$obj        = new MockObjectWith__CallException();
		$collection = $collection->append($obj);
		$this->assertSame([0], $collection->keys());
	}

	public function testCollectionMethods(): void
	{
		$kirby = $this->kirby([
			'collectionMethods' => [
				'test' => fn () => 'collection test'
			]
		]);

		$this->assertSame('collection test', (new Collection())->test());
		$this->assertSame('collection test', $kirby->site()->children()->test());

		Pages::$methods['test'] = fn () => 'pages test';

		$this->assertSame('collection test', (new Collection())->test());
		$this->assertSame('pages test', $kirby->site()->children()->test());

		Collection::$methods = [];
		Pages::$methods = [];
	}

	public function testFilterByPasswordIsBlocked(): void
	{
		$users = Users::factory([
			[
				'email'    => 'a@getkirby.com',
				'password' => '$2y$10$abcdefghijklmnopqrstuvwxyABCDEFGHIJKLMNOPQRSTUVWXYZ01234'
			],
			[
				'email'    => 'b@getkirby.com',
				'password' => '$2y$10$zzzzzzzzzzzzzzzzzzzzzzzzABCDEFGHIJKLMNOPQRSTUVWXYZ01234'
			]
		]);

		// filtering by password must return no match (null != any value)
		// rather than exposing hash contents via binary oracle
		$result = $users->filter('password', '*=', '$2y$');
		$this->assertCount(0, $result);
	}

	public function testFindByUuid(): void
	{
		$collection = new Collection([
			$page = new Page([
				'slug' => 'test',
				'content' => [
					'uuid' => 'test'
				]
			])
		]);

		$result = $collection->findBy('uuid', 'page://test');
		$this->assertSame($page, $result);

		$result = $collection->findBy('uuid', $page->uuid());
		$this->assertSame($page, $result);

		$result = $collection->findBy('uuid', 'page://foo');
		$this->assertNull($result);
	}

	public function testGetAttribute(): void
	{
		$object     = new MockObject(['id' => 'a']);
		$collection = new Collection();
		$value      = $collection->getAttribute($object, 'id');

		$this->assertSame('a', $value);
	}

	public function testGetAttributeFromObjectAllowsAccessibleField(): void
	{
		$users = Users::factory([
			['email' => 'test@getkirby.com']
		]);

		$user = $users->first();

		// email() has no #[BlockCollectionAccess] - must be allowed
		$this->assertSame('test@getkirby.com', $users->getAttribute($user, 'email'));
	}

	public function testGetAttributeFromObjectAllowsContentField(): void
	{
		$users = Users::factory([
			[
				'email'   => 'test@getkirby.com',
				'content' => ['bio' => 'hello world']
			]
		]);

		$user = $users->first();

		// content fields accessed via __call() must always be allowed
		$this->assertSame('hello world', (string)$users->getAttribute($user, 'bio'));
	}

	public function testGetAttributeFromObjectBlockedInDebugMode(): void
	{
		new App([
			'options' => ['debug' => true]
		]);

		$users = Users::factory([
			['email' => 'test@getkirby.com', 'password' => 'supersecret']
		]);

		$user = $users->first();

		$this->expectException(\InvalidArgumentException::class);
		$users->getAttribute($user, 'password');
	}

	public function testGetAttributeFromObjectBlocksRegisteredClosure(): void
	{
		User::$methods['blockedCustomMethod'] = #[BlockCollectionAccess] function (): string {
			return 'sensitive data';
		};

		User::$methods['allowedCustomMethod'] = function (): string {
			return 'safe data';
		};

		$users = Users::factory([['email' => 'test@getkirby.com']]);
		$user  = $users->first();

		// closure with #[BlockCollectionAccess] must be blocked
		$this->assertNull($users->getAttribute($user, 'blockedCustomMethod'));

		// closure without #[BlockCollectionAccess] must be allowed
		$this->assertSame('safe data', $users->getAttribute($user, 'allowedCustomMethod'));
	}

	public function testGetAttributeFromObjectBlocksSensitiveMethod(): void
	{
		$users = Users::factory([
			[
				'email'    => 'test@getkirby.com',
				'password' => 'supersecret'
			]
		]);

		$user = $users->first();

		// password() has #[BlockCollectionAccess] - must be blocked
		$this->assertNull($users->getAttribute($user, 'password'));

		// passwordTimestamp() has #[BlockCollectionAccess] - must be blocked
		$this->assertNull($users->getAttribute($user, 'passwordTimestamp'));

		// secret() has #[BlockCollectionAccess] - must be blocked
		$this->assertNull($users->getAttribute($user, 'secret'));
	}

	public function testGetAttributeFromObjectWithoutAccessibleFields(): void
	{
		// MockObject methods don't have #[BlockCollectionAccess] - access must be allowed
		$collection = new Collection([
			$obj = new MockObject(['id' => 'a', 'group' => 'x'])
		]);

		$this->assertSame('a', $collection->getAttribute($obj, 'id'));
		$this->assertSame('x', $collection->getAttribute($obj, 'group'));
	}

	public function testGetAttributeWithField(): void
	{
		$object = new MockObject([
			'id' => $field = new Field(null, 'id', 'a')
		]);

		$collection = new Collection();
		$value      = $collection->getAttribute($object, 'id');

		$this->assertSame($field, $value);
	}

	public function testGroup(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => 'a']),
			new MockObject(['id' => 'b', 'group' => 'a']),
			new MockObject(['id' => 'c', 'group' => 'b']),
		]);

		$groups = $collection->group('group');

		$this->assertInstanceOf(Collection::class, $groups);
		$this->assertCount(2, $groups);

		$groupA = $groups->first();
		$groupB = $groups->last();

		$this->assertCount(2, $groupA);
		$this->assertCount(1, $groupB);
	}

	public function testGroupCaseSensitive(): void
	{
		$collection = new Collection([
			new Page(['slug' => 'a', 'content' => ['group' => 'a']]),
			new Page(['slug' => 'b', 'content' => ['group' => 'a']]),
			new Page(['slug' => 'c', 'content' => ['group' => 'A']]),
		]);

		$groups = $collection->group('group', true);
		$this->assertCount(1, $groups);

		$groups = $collection->group('group', false);
		$this->assertCount(2, $groups);

		$groupA = $groups->first();
		$groupB = $groups->last();

		$this->assertCount(2, $groupA);
		$this->assertCount(1, $groupB);
	}

	public function testGroupWithCallableEmptyString(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => '']),
			new MockObject(['id' => 'b', 'group' => 'test']),
		]);

		$groups = $collection->group(fn ($item) => $item->group());

		$this->assertCount(2, $groups);
		$this->assertTrue($groups->has(''));
	}

	public function testGroupWithClosure(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => 'a']),
			new MockObject(['id' => 'b', 'group' => 'a']),
			new MockObject(['id' => 'c', 'group' => 'b']),
		]);

		$groups = $collection->group(fn ($object) => $object->group());

		$this->assertInstanceOf(Collection::class, $groups);
		$this->assertCount(2, $groups);

		$groupA = $groups->first();
		$groupB = $groups->last();

		$this->assertCount(2, $groupA);
		$this->assertCount(1, $groupB);
	}

	public function testGroupWithFalsyValues(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => '0']),
			new MockObject(['id' => 'b', 'group' => '']),
			new MockObject(['id' => 'c', 'group' => '0']),
		]);

		$groups = $collection->group('group');

		$this->assertSame(['0', ''], array_map('strval', $groups->keys()));
		$this->assertSame(['a', 'c'], $groups->first()->keys());
		$this->assertSame(['b'], $groups->last()->keys());
	}

	public function testGroupWithInvalidKey(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => 'a']),
			new MockObject(['id' => 'b', 'group' => 'a']),
			new MockObject(['id' => 'c', 'group' => 'b']),
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Can only group by string values or by providing a callback function');

		$collection->group(1);
	}

	public function testGroupWithNullValue(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => 'a']),
			new MockObject(['id' => 'b'])
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid grouping value for key: b');

		$collection->group('group');
	}

	public function testHasWith__CallException(): void
	{
		$a = new MockObjectWith__CallException();
		$b = new MockObjectWith__CallException();
		$c = new MockObjectWith__CallException();

		$collection = new Collection([$a, $b]);

		$this->assertTrue($collection->has($a));
		$this->assertTrue($collection->has($b));
		$this->assertFalse($collection->has($c));
	}

	public function testIndexOfWith__CallException(): void
	{
		$a = new MockObjectWith__CallException();
		$b = new MockObjectWith__CallException();
		$c = new MockObjectWith__CallException();

		$collection = new Collection([$a, $b]);

		$this->assertSame(0, $collection->indexOf($a));
		$this->assertSame(1, $collection->indexOf($b));
		$this->assertFalse($collection->indexOf($c));

		// position differs from the key
		$this->assertSame(0, $collection->offset(1)->indexOf($b));
	}

	public function testIndexOfWithNullId(): void
	{
		$a = new Obj(['name' => 'A']);
		$b = new Obj(['name' => 'A']);

		$collection = new Collection();
		$collection->set('a', $a);
		$collection->set('b', $b);

		$this->assertSame(1, $collection->indexOf($b));
		$this->assertSame(['a'], $collection->not($b)->keys());
	}

	public function testIndexOfWithObject(): void
	{
		$collection = new Collection([
			$a = new MockObject(['id' => 'a']),
			$b = new MockObject(['id' => 'b']),
			$c = new MockObject(['id' => 'c'])
		]);

		$d = new MockObject(['id' => 'd']);

		$this->assertSame(0, $collection->indexOf($a));
		$this->assertSame(1, $collection->indexOf($b));
		$this->assertSame(2, $collection->indexOf($c));
		$this->assertFalse($collection->indexOf($d));
	}

	public function testIndexOfWithString(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$this->assertSame(0, $collection->indexOf('a'));
		$this->assertSame(1, $collection->indexOf('b'));
		$this->assertSame(2, $collection->indexOf('c'));
		$this->assertFalse($collection->indexOf('d'));
	}

	public function testKeyOf(): void
	{
		$a = new MockObject(['id' => 'a']);
		$b = new MockObject(['id' => 'b']);

		$collection = new Collection([$a, $b]);

		$this->assertSame('a', $collection->keyOf($a));
		$this->assertSame('b', $collection->keyOf($b));
		$this->assertFalse($collection->not($b)->keyOf($b));
		$this->assertFalse($collection->keyOf('c'));
	}

	public function testKeyOfWithCustomKey(): void
	{
		$a = new MockObject(['id' => 'a']);

		$collection = new Collection();
		$collection->set('custom', $a);

		$this->assertSame('custom', $collection->keyOf($a));
		$this->assertTrue($collection->has($a));
		$this->assertSame(0, $collection->indexOf($a));
		$this->assertSame([], $collection->not($a)->keys());
	}

	public function testNotWith__CallException(): void
	{
		$a = new MockObjectWith__CallException();
		$b = new MockObjectWith__CallException();
		$c = new MockObjectWith__CallException();

		$collection = new Collection([$a, $b]);

		$this->assertSame([1 => $b], $collection->not($a)->data());
		$this->assertSame([$a, $b], $collection->not($c)->data());
		$this->assertSame([$a, $b], $collection->data());
	}

	public function testNotWithCollection(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$not = $collection->find('a', 'c');

		$result = $collection->not($not);
		$this->assertCount(1, $result);
		$this->assertSame('b', $result->first()->id());
	}

	public function testNotWithCollectionNotConvertedToString(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b'])
		]);

		// e.g. `Blocks` render all their blocks when converted to string
		$not = new class ([new MockObject(['id' => 'a'])]) extends Collection {
			public function __toString(): string
			{
				throw new Exception('Collection was converted to string');
			}
		};

		$result = $collection->not($not);
		$this->assertCount(1, $result);
		$this->assertSame('b', $result->first()->id());
	}

	public function testNotWithCollectionsArray(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$not = [
			new Collection([
				new MockObject(['id' => 'a']),
				new MockObject(['id' => 'non-exists'])
			]),
			new Collection([
				new MockObject(['id' => 'b'])
			])
		];

		$result = $collection->not($not);
		$this->assertCount(1, $result);
		$this->assertSame('c', $result->first()->id());
	}

	public function testNotWithMixedArguments(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c']),
			$d = new MockObject(['id' => 'd'])
		]);

		$result = $collection->not('a', ['b'], $collection->find('c'));

		$this->assertCount(1, $result);
		$this->assertSame($d, $result->first());
	}

	public function testNotWithObjects(): void
	{
		$collection = new Collection([
			$a = new MockObject(['id' => 'a']),
			$b = new MockObject(['id' => 'b']),
			$c = new MockObject(['id' => 'c'])
		]);

		$result = $collection->not($a);

		$this->assertCount(2, $result);
		$this->assertSame($b, $result->first());
		$this->assertSame($c, $result->last());

		$result = $collection->not($a, $b);

		$this->assertCount(1, $result);
		$this->assertSame($c, $result->first());
		$this->assertSame($c, $result->last());
	}

	public function testNotWithObjectsArray(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$not = [
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c']),
			new MockObject(['id' => 'non-exists']),
		];

		$result = $collection->not($not);
		$this->assertCount(1, $result);
		$this->assertSame('a', $result->first()->id());
	}

	public function testNotWithPropertyNames(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'data']),
			new MockObject(['id' => 'pagination']),
			new MockObject(['id' => 'parent']),
			new MockObject(['id' => 'a'])
		], $parent = new MockObject(['id' => 'parent']));

		$result = $collection->not('data');
		$this->assertSame(['pagination', 'parent', 'a'], $result->keys());

		$result = $collection->not('pagination', 'parent');
		$this->assertSame(['data', 'a'], $result->keys());
		$this->assertSame($parent, $result->parent());
		$this->assertNull($result->pagination());

		$result = $collection->not(new Collection([
			new MockObject(['id' => 'data'])
		]));
		$this->assertSame(['pagination', 'parent', 'a'], $result->keys());
	}

	public function testNotWithSimpleArray(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$not = ['a', 'c', 'non-exists'];

		$result = $collection->not($not);
		$this->assertCount(1, $result);
		$this->assertSame('b', $result->first()->id());
	}

	public function testNotWithString(): void
	{
		$collection = new Collection([
			$a = new MockObject(['id' => 'a']),
			$b = new MockObject(['id' => 'b']),
			$c = new MockObject(['id' => 'c'])
		]);

		$result = $collection->not('a');

		$this->assertCount(2, $result);
		$this->assertSame($b, $result->first());
		$this->assertSame($c, $result->last());

		$result = $collection->not('a', 'b');

		$this->assertCount(1, $result);
		$this->assertSame($c, $result->first());
		$this->assertSame($c, $result->last());
	}

	public function testPaginate(): void
	{
		$collection = new Collection([
			$a = new MockObject(['id' => 'a']),
			$b = new MockObject(['id' => 'b']),
			$c = new MockObject(['id' => 'c'])
		]);

		// page: 1
		$result = $collection->paginate(1);

		$this->assertCount(1, $result);
		$this->assertSame($a, $result->first());
		$this->assertSame($a, $result->last());

		// page: 2
		$result = $collection->paginate(1, 2);

		$this->assertCount(1, $result);
		$this->assertSame($b, $result->first());
		$this->assertSame($b, $result->last());

		// page: 3
		$result = $collection->paginate(1, 3);

		$this->assertCount(1, $result);
		$this->assertSame($c, $result->first());
		$this->assertSame($c, $result->last());
	}

	public function testPrepend(): void
	{
		$a = new MockObject(['id' => 'a', 'name' => 'A']);
		$b = new MockObject(['id' => 'b', 'name' => 'B']);
		$c = new Obj(['id' => 'c', 'name' => 'C']);
		$d = new stdClass();
		$d->id = 'd';
		$d->name = 'D';

		// with custom keys
		$collection = new Collection();
		$collection = $collection->prepend('key-a', $a);
		$collection = $collection->prepend('key-b', $b);
		$collection = $collection->prepend('key-c', $c);
		$collection = $collection->prepend('key-d', $d);
		$collection = $collection->prepend('key-e', 'a simple string');

		$this->assertSame(['key-e', 'key-d', 'key-c', 'key-b', 'key-a'], $collection->keys());
		$this->assertSame(['a simple string', $d, $c, $b, $a], $collection->values());

		// with automatic keys
		$collection = new Collection();
		$collection = $collection->prepend($a);
		$collection = $collection->prepend($b);
		$collection = $collection->prepend($c);
		$collection = $collection->prepend($d);
		$collection = $collection->prepend('a simple string');

		$this->assertSame([0, 1, 'c', 'b', 'a'], $collection->keys());
		$this->assertSame(['a simple string', $d, $c, $b, $a], $collection->values());
	}

	public function testPrependWith__CallException(): void
	{
		$a = new MockObjectWith__CallException();
		$b = new MockObjectWith__CallException();
		$c = new MockObjectWith__CallException();

		$collection = new Collection([$a, $b]);
		$collection->prepend($c);

		$this->assertSame([$c, $a, $b], $collection->data());
		$this->assertSame(1, $collection->indexOf($a));
	}

	public function testQueryPagination(): void
	{
		$collection = new Collection([
			new Page(['slug' => 'project-a']),
			new Page(['slug' => 'project-b']),
			new Page(['slug' => 'project-c'])
		]);

		$result = $collection->query([
			'paginate' => 1
		]);

		$this->assertCount(1, $result);
		$this->assertSame('project-a', $result->first()->id());
		$this->assertSame(3, $result->pagination()->pages());
	}

	public function testQueryPaginationOfWrongType(): void
	{
		$collection = new Collection([
			new Page(['slug' => 'project-a']),
			new Page(['slug' => 'project-b']),
			new Page(['slug' => 'project-c'])
		]);

		$result = $collection->query([
			'paginate' => ['limit' => '1', 'page' => '2']
		]);

		$this->assertCount(1, $result);
		$this->assertSame('project-b', $result->first()->id());

		// a limit or page below 1 or of the wrong type is ignored
		$result = $collection->query([
			'paginate' => ['limit' => [], 'page' => 'abc']
		]);

		$this->assertCount(3, $result);
		$this->assertNull($result->pagination());

		$result = $collection->query(['paginate' => -1]);
		$this->assertCount(3, $result);
		$this->assertNull($result->pagination());
	}

	public function testQuerySearch(): void
	{
		$collection = new Collection([
			new Page(['slug' => 'project-a']),
			new Page(['slug' => 'project-b']),
			new Page(['slug' => 'project-c'])
		]);

		// simple
		$result = $collection->query([
			'search' => 'project-b'
		]);

		$this->assertCount(1, $result);
		$this->assertSame('project-b', $result->first()->id());

		// with options array
		$result = $collection->query([
			'search' => [
				'query' => 'project-b'
			]
		]);

		$this->assertCount(1, $result);
		$this->assertSame('project-b', $result->first()->id());

		// a query of the wrong type counts as empty
		$result = $collection->query([
			'search' => [
				'query' => ['project-b']
			]
		]);

		$this->assertCount(0, $result);
	}

	public function testRemoveWith__CallException(): void
	{
		$a = new MockObjectWith__CallException();
		$b = new MockObjectWith__CallException();
		$c = new MockObjectWith__CallException();

		$collection = new Collection([$a, $b]);

		$this->assertSame([$a, $b], $collection->remove($c)->data());
		$this->assertSame([1 => $b], $collection->remove($a)->data());
	}

	public function testToArray(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$array = $collection->toArray();

		$this->assertSame($array, [
			'a' => [
				'id' => 'a'
			],
			'b' => [
				'id' => 'b'
			],
			'c' => [
				'id' => 'c'
			]
		]);
	}

	public function testToArrayWithCallback(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a']),
			new MockObject(['id' => 'b']),
			new MockObject(['id' => 'c'])
		]);

		$array = $collection->toArray(fn ($object) => $object->id());

		$this->assertSame($array, [
			'a' => 'a',
			'b' => 'b',
			'c' => 'c'
		]);
	}

	public function testUpdate(): void
	{
		$collection = new Collection([
			new MockObject(['id' => 'a', 'group' => 'a']),
			new MockObject(['id' => 'b', 'group' => 'a'])
		]);

		$this->assertSame('a', $collection->first()->group());
		$this->assertSame('a', $collection->last()->group());

		$new = new MockObject(['id' => 'b', 'group' => 'b']);
		$collection->update($new);

		$this->assertSame('a', $collection->first()->group());
		$this->assertSame('b', $collection->last()->group());

		// adds missing objects
		$collection->update(new MockObject(['id' => 'c']));
		$this->assertSame(['a', 'b', 'c'], $collection->keys());
	}

	public function testUpdateWith__CallException(): void
	{
		$a = new MockObjectWith__CallException();
		$b = new MockObjectWith__CallException();
		$c = new MockObjectWith__CallException();

		$collection = new Collection([$a, $b]);

		$this->assertSame([$a, $b], $collection->update($b)->data());
		$this->assertSame([$a, $b, $c], $collection->update($c)->data());
	}

	public function testWithArray(): void
	{
		$collection = new Collection([
			$a = ['id' => 'a', 'name' => 'a'],
			$b = ['id' => 'b', 'name' => 'b'],
			$c = ['id' => 'c', 'name' => 'c']
		]);

		$this->assertSame($a, $collection->first());
		$this->assertSame($c, $collection->last());
	}

	public function testWithValidObjects(): void
	{
		$collection = new Collection([
			$a = new MockObject(['id' => 'a', 'name' => 'a']),
			$b = new MockObject(['id' => 'b', 'name' => 'b']),
			$c = new MockObject(['id' => 'c', 'name' => 'c'])
		]);

		$this->assertSame($a, $collection->first());
		$this->assertSame($c, $collection->last());
	}
}
