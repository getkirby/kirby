<?php

namespace Kirby\Session;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Exception\NotFoundException;
use Kirby\Http\Cookie;
use Kirby\TestCase;
use Kirby\Tests\MockTime;
use Kirby\Toolkit\Str;
use Kirby\Toolkit\SymmetricCrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use TypeError;

#[CoversClass(Session::class)]
class SessionTest extends TestCase
{
	protected Sessions $sessions;
	protected Store $store;

	protected function setUp(): void
	{
		$this->store    = new TestStore();
		$this->sessions = Sessions::factory($this->store);
	}

	protected function tearDown(): void
	{
		MockTime::$time = 1337000000;
		unset($this->sessions, $this->store);
	}

	/**
	 * Asserts the state of the write mode of the given session
	 *
	 * @param $expected Whether the write mode should be true or false right now
	 */
	protected function assertWriteMode(bool $expected, Session $session): void
	{
		$reflector = new ReflectionClass(Session::class);
		$writeModeProperty = $reflector->getProperty('writeMode');

		$this->assertSame($expected, $writeModeProperty->getValue($session));
	}

	public function testCommit(): void
	{
		$token = '9999999999.valid.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');

		$this->assertWriteMode(false, $session);
		$this->assertFalse(isset($this->store->isLocked['9999999999.valid']));
		$session->renewable(true);
		$session->timeout(3600);
		$session->set('id', 'someOtherId');
		$session->set('someKey', 'someValue');
		$this->assertWriteMode(true, $session);
		$this->assertTrue(isset($this->store->isLocked['9999999999.valid']));

		$session->commit();
		$this->assertWriteMode(false, $session);
		$this->assertFalse(isset($this->store->isLocked['9999999999.valid']));

		$this->assertSame([
			'startTime'    => 0,
			'expiryTime'   => 9999999999,
			'duration'     => 9999999999,
			'timeout'      => 3600,
			'lastActivity' => 1337000000, // timestamp is from mock
			'renewable'    => true,
			'data' => [
				'id'      => 'someOtherId',
				'someKey' => 'someValue'
			]
		], $this->store->sessions['9999999999.valid']);

		// set different data like in a "different thread"
		$this->store->sessions['9999999999.valid'] = [
			'startTime'    => 0,
			'expiryTime'   => 9999999999,
			'duration'     => 9999999999,
			'timeout'      => 1234,
			'lastActivity' => 1337000000, // timestamp is from mock
			'renewable'    => true,
			'data' => [
				'id'      => 'someOtherId',
				'someKey' => 'aDifferentValue'
			]
		];
		unset($this->store->hmacs['9999999999.valid']);

		// re-init test after committing
		$session->renewable(false);
		$this->assertWriteMode(true, $session);
		$this->assertTrue(isset($this->store->isLocked['9999999999.valid']));
		$this->assertSame(1234, $session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('aDifferentValue', $session->get('someKey'));

		$session->commit();
		$this->assertWriteMode(false, $session);
		$this->assertFalse(isset($this->store->isLocked['9999999999.valid']));

		$this->assertSame([
			'startTime'    => 0,
			'expiryTime'   => 9999999999,
			'duration'     => 9999999999,
			'timeout'      => 1234,
			'lastActivity' => 1337000000, // timestamp is from mock
			'renewable'    => false,
			'data' => [
				'id'      => 'someOtherId',
				'someKey' => 'aDifferentValue'
			]
		], $this->store->sessions['9999999999.valid']);
	}

	public function testCreate(): void
	{
		$reflector = new ReflectionClass(Session::class);
		$stateProperty = $reflector->getProperty('state');

		// defaults
		$session = $this->sessions->create();
		$this->assertSame(1337000000, $session->startTime()); // timestamp is from mock
		$this->assertSame(1337000000 + 7200, $session->expiryTime()); // timestamp is from mock
		$this->assertSame(7200, $session->duration());
		$this->assertSame(1800, $session->timeout());
		$this->assertSame(1337000000, $stateProperty->getValue($session)->activity); // timestamp is from mock
		$this->assertTrue($session->renewable());
		$this->assertSame([], $session->get());
		$this->assertNull($session->token());
		$this->assertWriteMode(false, $session);

		// custom values
		$session = $this->sessions->create([
			'startTime'  => 1337000000 + 60, // timestamp is from mock
			'expiryTime' => '+ 1 hour',
			'timeout'    => false,
			'renewable'  => false
		]);
		$this->assertSame(1337000000 + 60, $session->startTime()); // timestamp is from mock
		$this->assertSame(1337000000 + 3660, $session->expiryTime()); // timestamp is from mock
		$this->assertSame(3600, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertNull($stateProperty->getValue($session)->activity);
		$this->assertFalse($session->renewable());
		$this->assertSame([], $session->get());
		$this->assertNull($session->token());
		$this->assertWriteMode(false, $session);

		// changing any value shouldn't initialize the session
		$session->expiryTime(9999999999);
		$session->duration(1000);
		$session->timeout(60);
		$session->renewable(true);
		$this->assertNull($session->token());
		$this->assertWriteMode(false, $session);
		$session->get('someKey');
		$session->pull('someKey');
		$session->remove('someKey');
		$session->clear();
		$this->assertNull($session->token());
		$this->assertWriteMode(false, $session);
		$session->renew();
		$this->assertNull($session->token());
		$this->assertWriteMode(false, $session);
		$session->destroy();
		$this->assertNull($session->token());
		$this->assertWriteMode(false, $session);

		// but setting a new value should
		$session->set('someKey', 'someValue');
		$this->assertNotNull($session->token());
		$this->assertIsString($session->token());
		$this->assertWriteMode(true, $session);

		$token = explode('.', $session->token());
		$this->assertTrue(isset($this->store->sessions[$token[0] . '.' . $token[1]]));
	}

	public function testCreateInvalidDuration(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->sessions->create([
			'startTime'  => time() + 60,
			'expiryTime' => time()
		]);
	}

	public function testCreateInvalidExpiry(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->sessions->create([
			'startTime'  => time() - 3600,
			'expiryTime' => time() - 1800
		]);
	}

	public function testCreateInvalidRenewable(): void
	{
		$this->expectException(TypeError::class);

		$this->sessions->create([
			'renewable' => ['maybe']
		]);
	}

	public function testCreateInvalidTimeout(): void
	{
		$this->expectException(TypeError::class);

		$this->sessions->create([
			'timeout' => 'at some point'
		]);
	}

	public function testCreateInvalidTimeoutValue(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->sessions->create([
			'timeout' => 0
		]);
	}

	public function testDataMethods(): void
	{
		$session = $this->sessions->create();
		$session->data()->reload(['someString' => 'someValue', 'someInt' => 123]);

		// get
		$this->assertSame('someValue', $session->get('someString', 'some default'));
		$this->assertSame('some default', $session->get('someOtherString', 'some default'));

		// set
		$session->set('someString', 'someOtherValue');
		$this->assertSame('someOtherValue', $session->get('someString'));

		// increment
		$session->increment('someInt', 10);
		$this->assertSame(133, $session->get('someInt'));

		// decrement
		$session->decrement('someInt', 20);
		$this->assertSame(113, $session->get('someInt'));

		// pull
		$this->assertSame('someOtherValue', $session->pull('someString', 'some default'));
		$this->assertSame('some default', $session->get('someString', 'some default'));

		// remove
		$session->remove('someInt');
		$this->assertNull($session->get('someInt'));

		// clear
		$session->data()->reload(['someString' => 'someValue']);
		$this->assertSame(['someString' => 'someValue'], $session->get());
		$session->clear();
		$this->assertSame([], $session->get());
	}

	public function testDestroy(): void
	{
		$token = '9999999999.valid2.' . $this->store->validKey;
		Cookie::set('kirby_session', $token);
		$session = Session::load($this->sessions, $token, 'cookie');

		$this->assertTrue(isset($this->store->sessions['9999999999.valid2']));
		$this->assertTrue(Cookie::exists('kirby_session'));
		$session->destroy();
		$this->assertFalse(isset($this->store->sessions['9999999999.valid2']));
		$this->assertFalse(Cookie::exists('kirby_session'));

		// the instance should now be inactive
		$session->set('someKey', 'someValue');
		$session->regenerateToken();
		$session->expiryTime('tomorrow');
		$session->renew();
		$session->commit();
		$this->assertFalse(isset($this->store->sessions['9999999999.valid2']));

		// the cookie shouldn't be deleted in header/manual mode
		$token = '9999999999.valid.' . $this->store->validKey;
		Cookie::set('kirby_session', $token);
		$session = Session::load($this->sessions, $token, 'manual');
		$session->destroy();
		$this->assertTrue(Cookie::exists('kirby_session'));
		$this->assertFalse(isset($this->store->sessions['9999999999.valid']));
	}

	public function testDestruct(): void
	{
		$token = '9999999999.valid.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');

		$this->assertWriteMode(false, $session);
		$session->set('someId', 1);
		$this->assertWriteMode(true, $session);

		$this->assertFalse(isset($this->store->sessions['9999999999.valid']['data']['someId']));
		$session->__destruct(); // actually destructing is not possible in the test (we need to access the store later)
		$this->assertSame(1, $this->store->sessions['9999999999.valid']['data']['someId']);
	}

	public function testDuration(): void
	{
		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->regenerateToken();
		$session->commit();
		$originalToken = $session->token();

		$this->assertSame(7777777777, $session->expiryTime());
		$this->assertSame(6777777777, $session->duration());
		$this->assertWriteMode(false, $session);
		$this->assertSame(3600, $session->duration(3600));
		$this->assertSame(3600, $session->duration());
		$this->assertSame(1337000000 + 3600, $session->expiryTime()); // timestamp is from mock
		$this->assertWriteMode(true, $session);
		$this->assertNotSame($originalToken, $session->token());
	}

	public function testDurationInvalidTime1(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->duration(-1);
	}

	public function testDurationInvalidTime2(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->duration(0);
	}

	public function testExpiryTime(): void
	{
		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->regenerateToken();
		$session->commit();
		$originalToken = $session->token();

		$this->assertSame(7777777777, $session->expiryTime());
		$this->assertSame(6777777777, $session->duration());
		$this->assertWriteMode(false, $session);
		$this->assertSame(9999999999, $session->expiryTime(9999999999));
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertWriteMode(true, $session);
		$this->assertNotSame($originalToken, $session->token());
		$originalToken = $session->token();
		$this->assertSame(1337000000 + 3600, $newExpiry = $session->expiryTime('+ 1 hour')); // timestamp is from mock
		$this->assertSame($newExpiry, $session->expiryTime());
		$this->assertSame(3600, $session->duration());
		$this->assertWriteMode(true, $session);
		$this->assertNotSame($originalToken, $session->token());
	}

	public function testExpiryTimeInvalidString(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->expiryTime('some gibberish that is definitely no valid time');
	}

	public function testExpiryTimeInvalidTime1(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->expiryTime(time() - 1);
	}

	public function testExpiryTimeInvalidTime2(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->expiryTime(time());
	}

	public function testExpiryTimeInvalidType(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 7777777777
		]);
		$session->expiryTime(false);
	}

	public function testInit(): void
	{
		$token = '9999999999.valid.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame($token, $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertSame(9999999999, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('valid', $session->get('id'));
	}

	public function testInitAutoActivity1(): void
	{
		$token = '9999999999.timeoutActivity1.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame($token, $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertSame(9999999999, $session->duration());
		$this->assertSame(3600, $session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('timeoutActivity1', $session->get('id'));

		$reflector = new ReflectionClass(Session::class);
		$stateProperty = $reflector->getProperty('state');
		$this->assertSame($session->get('expectedActivity'), $stateProperty->getValue($session)->activity);
	}

	public function testInitAutoActivity2(): void
	{
		$token = '9999999999.timeoutActivity2.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame($token, $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertSame(9999999999, $session->duration());
		$this->assertSame(3600, $session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('timeoutActivity2', $session->get('id'));

		$reflector = new ReflectionClass(Session::class);
		$stateProperty = $reflector->getProperty('state');
		$newActivity = $stateProperty->getValue($session)->activity;
		$this->assertGreaterThan($session->get('expectedActivity') - 5, $newActivity);
		$this->assertLessThan($session->get('expectedActivity') + 5, $newActivity);
	}

	public function testInitAutoRenew(): void
	{
		$token = '.renewal.' . $this->store->validKey;

		$session = Session::load($this->sessions, '2000000000' . $token, 'cookie');
		$newToken = $session->token();
		$newTokenExpiry = (int)Str::before($newToken, '.');

		$this->assertSame(1337000000 + 2000000000, $newTokenExpiry); // timestamp is from mock
		$this->assertSame(0, $session->startTime());
		$this->assertSame($newTokenExpiry, $session->expiryTime());
		$this->assertSame(2000000000, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertTrue($session->renewable());
		$this->assertSame('renewal', $session->get('id'));
	}

	public function testInitExpired(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '1000000000.expired.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitExpiredTimeout(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '9999999999.timeout.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitInvalidSerialization(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '9999999999.invalidSerialization.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitInvalidStructure(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '9999999999.invalidStructure.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitMissingKey(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid argument "$token" in method "Token::parse"');

		$token = '9999999999.valid';
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitMoved(): void
	{
		// moved session: data should be identical to the actual one
		$token = '9999999999.moved.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame('9999999999.valid', $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertSame(9999999999, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('valid', $session->get('id'));
	}

	public function testInitMovedExpired(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '1000000000.movedExpired.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitMovedInvalid(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.notFound');

		$token = '9999999999.movedInvalid.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitMovedManualRenewal(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.readonly');

		$token = '9999999999.movedRenewal.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$session->renew();
	}

	public function testInitMovedRenewal(): void
	{
		// moved session: data should be identical to the actual one
		$token = '9999999999.movedRenewal.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame('2000000000.renewal', $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(2000000000, $session->expiryTime());
		$this->assertSame(2000000000, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertTrue($session->renewable());
		$this->assertSame('renewal', $session->get('id'));

		// new session should *not* be renewed because the new session is read-only
		$this->assertWriteMode(false, $session);
	}

	public function testInitMovedRenewalWithKey(): void
	{
		if (SymmetricCrypto::isAvailable() !== true) {
			$this->markTestSkipped('PHP sodium extension is not available');
			return;
		}

		// moved session: data should be identical to the actual one
		$token = '9999999999.movedRenewalWithKey.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame(0, $session->startTime());
		$this->assertSame(2000000000, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertTrue($session->renewable());
		$this->assertSame('renewal', $session->get('id'));

		// new session should be renewed because the new session has its key
		$this->assertWriteMode(true, $session);
	}

	public function testInitMovedWrongKey(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '9999999999.moved.' . $this->store->invalidKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitNonExisting(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionCode('error.session.notFound');

		$token = '9999999999.nonExisting.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitNonRenewable(): void
	{
		$token = '2000000000.nonRenewable.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame($token, $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(2000000000, $session->expiryTime());
		$this->assertSame(2000000000, $session->duration());
		$this->assertFalse($session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('nonRenewable', $session->get('id'));
	}

	public function testInitNotStarted(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '9999999999.notStarted.' . $this->store->validKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testInitTimeoutActivity(): void
	{
		// moved session: data should be identical to the actual one
		$token = '9999999999.movedTimeoutActivity.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame('9999999999.timeoutActivity2', $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertSame(9999999999, $session->duration());
		$this->assertSame(3600, $session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('timeoutActivity2', $session->get('id'));

		// new session should *not* be refreshed because the new session is read-only
		$this->assertWriteMode(false, $session);
	}

	public function testInitTimeoutActivityWithKey(): void
	{
		if (SymmetricCrypto::isAvailable() !== true) {
			$this->markTestSkipped('PHP sodium extension is not available');
			return;
		}

		// moved session: data should be identical to the actual one
		$token = '9999999999.movedTimeoutActivityWithKey.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->duration());
		$this->assertSame(3600, $session->timeout());
		$this->assertFalse($session->renewable());
		$this->assertSame('timeoutActivity2', $session->get('id'));

		// new session should be refreshed because the new session has its key
		$this->assertWriteMode(true, $session);
	}

	public function testInitWrongKey(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.invalid');

		$token = '9999999999.valid.' . $this->store->invalidKey;
		Session::load($this->sessions, $token, 'cookie');
	}

	public function testLoadInvalidToken(): void
	{
		$this->expectException(InvalidArgumentException::class);

		Session::load($this->sessions, 123, 'cookie');
	}

	public function testMode(): void
	{
		$session = $this->sessions->create([
			'mode' => 'manual'
		]);

		$this->assertSame('manual', $session->mode());
		$this->assertSame('cookie', $session->mode('cookie'));
		$this->assertSame('cookie', $session->mode());
	}

	public function testModeStartedSession(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'mode' => 'manual'
		]);
		$session->set('someKey', 'someValue');

		$this->assertSame('manual', $session->mode());
		$session->mode('cookie');
	}

	public function testParseTokenInvalidToken1(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$token = '9999999999.thisIsNotAValidToken';
		$session = Session::load($this->sessions, $token, 'cookie');
	}

	public function testParseTokenInvalidToken2(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$token = 'something.thisIsNotAValidToken.abcdefabcdef';
		$session = Session::load($this->sessions, $token, 'cookie');
	}

	public function testPrepareForWriting(): void
	{
		$token = '9999999999.valid.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');

		$this->assertWriteMode(false, $session);
		$this->assertFalse(isset($this->store->isLocked['9999999999.valid']));
		$this->assertNull($session->get('someId'));

		// manually overwrite some data like another thread would do
		$this->store->sessions['9999999999.valid']['data']['someId'] = 123;
		$this->assertWriteMode(false, $session);
		$this->assertFalse(isset($this->store->isLocked['9999999999.valid']));
		$this->assertNull($session->get('someId'));

		// now trigger a reload of the session by setting a value
		$session->increment('someId', 1);
		$this->assertWriteMode(true, $session);
		$this->assertTrue(isset($this->store->isLocked['9999999999.valid']));
		$this->assertSame(124, $session->get('someId'));
	}

	public function testPrepareForWritingMoved(): void
	{
		if (SymmetricCrypto::isAvailable() !== true) {
			$this->markTestSkipped('PHP sodium extension is not available');
			return;
		}

		$token   = '9999999999.valid2.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');

		// another request moves the session before this one gets the lock
		$other = Session::load(Sessions::factory($this->store), $token, 'cookie');
		$other->regenerateToken();
		$other->commit();

		[$expiry, $id] = explode('.', $other->token());
		$name = $expiry . '.' . $id;

		// the lock follows the session to its new token
		$session->data()->set('someKey', 'someValue');
		$this->assertSame($other->token(), $session->token());
		$this->assertFalse(isset($this->store->isLocked['9999999999.valid2']));
		$this->assertTrue(isset($this->store->isLocked[$name]));

		$session->commit();
		$this->assertFalse(isset($this->store->isLocked[$name]));
		$this->assertSame('someValue', $this->store->sessions[$name]['data']['someKey']);
	}

	public function testPrepareForWritingReadonly(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.readonly');

		$token = '9999999999.moved.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');

		$session->set('someId', 1);
	}

	public function testRegenerateToken(): void
	{
		$sessionsReflector = new ReflectionClass(Sessions::class);
		$cache = $sessionsReflector->getProperty('cache');

		$token = '9999999999.valid.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');

		$this->assertWriteMode(false, $session);
		$session->regenerateToken();
		$this->assertNotSame($token, $newToken = $session->token());
		$this->assertSame(0, $session->startTime());
		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertWriteMode(true, $session);

		// validate that all parts of the token have been regenerated
		$newTokenParts = explode('.', $newToken);
		$this->assertSame('9999999999', $newTokenParts[0]);
		$this->assertNotSame('valid', $newTokenParts[1]);
		$this->assertStringMatchesFormat('%x', $newTokenParts[1]);
		$this->assertNotSame($this->store->validKey, $newTokenParts[2]);

		// validate that the old session now references the new one
		$expected = [
			'startTime'  => 0,
			'expiryTime' => 1337000000 + 30, // timestamp is from mock
			'newSession' => $newTokenParts[0] . '.' . $newTokenParts[1]
		];
		$actual = $this->store->sessions['9999999999.valid'];
		if (SymmetricCrypto::isAvailable() === true) {
			$crypto = new SymmetricCrypto(secretKey: hex2bin($this->store->validKey));
			$this->assertSame($newTokenParts[2], $crypto->decrypt($actual['newSessionKey']));

			// the actual value contains random parts, accept it in the check below
			$expected['newSessionKey'] = $actual['newSessionKey'];
		}
		$this->assertSame($expected, $actual);

		// validate that a cookie has been set
		$this->assertSame($newToken, Cookie::get('kirby_session'));

		// validate that the new session is cached in the $sessions object
		$this->assertArrayHasKey($newToken, $cache->getValue($this->sessions));
		$this->assertSame($session, $cache->getValue($this->sessions)[$newToken]);
	}

	public function testRegenerateTokenHeaderMode(): void
	{
		$sessionsReflector = new ReflectionClass(Sessions::class);
		$cache = $sessionsReflector->getProperty('cache');

		$token = '9999999999.valid.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'header');

		Cookie::remove('kirby_session');
		$this->assertFalse($session->needsRetransmission());
		$session->regenerateToken();
		$this->assertNotSame($token, $newToken = $session->token());
		$this->assertTrue($session->needsRetransmission());
		$this->assertNull(Cookie::get('kirby_session'));

		// validate that the new session is cached in the $sessions object
		$this->assertArrayHasKey($newToken, $cache->getValue($this->sessions));
		$this->assertSame($session, $cache->getValue($this->sessions)[$newToken]);
	}

	public function testRenew(): void
	{
		$session = $this->sessions->create([
			'startTime'  => 1000000000,
			'expiryTime' => 9999999999
		]);
		$session->regenerateToken();
		$session->commit();
		$originalToken = $session->token();
		$this->assertWriteMode(false, $session);

		$this->assertSame(9999999999, $session->expiryTime());
		$this->assertSame(8999999999, $session->duration());
		$session->renew();
		$this->assertSame(1337000000 + 8999999999, $session->expiryTime()); // timestamp is from mock
		$this->assertSame(8999999999, $session->duration());
		$this->assertWriteMode(true, $session);
		$this->assertNotSame($originalToken, $session->token());

		// validate that the old session now references the new one
		$oldTokenParts = explode('.', $originalToken);
		$newTokenParts = explode('.', $session->token());
		$expected = [
			'startTime'  => 1000000000,
			'expiryTime' => 1337000000 + 30, // timestamp is from mock
			'newSession' => $newTokenParts[0] . '.' . $newTokenParts[1]
		];
		$actual = $this->store->sessions['9999999999.' . $oldTokenParts[1]];
		if (SymmetricCrypto::isAvailable() === true) {
			$crypto = new SymmetricCrypto(secretKey: hex2bin($oldTokenParts[2]));
			$this->assertSame($newTokenParts[2], $crypto->decrypt($actual['newSessionKey']));

			// the actual value contains random parts, accept it in the check below
			$expected['newSessionKey'] = $actual['newSessionKey'];
		}
		$this->assertSame($expected, $actual);
	}

	public function testRenewable(): void
	{
		$session = $this->sessions->create([
			'expiryTime' => '+ 1 minute',
			'renewable'  => true
		]);
		$session->regenerateToken();
		$session->commit();
		$originalToken = $session->token();

		$this->assertTrue($session->renewable());
		$this->assertWriteMode(false, $session);
		$this->assertFalse($session->renewable(false));
		$this->assertFalse($session->renewable());
		$this->assertWriteMode(true, $session);
		$this->assertSame($originalToken, $session->token());

		// re-enabling and disabling shouldn't do anything at first
		$this->assertTrue($session->renewable(true));
		$this->assertTrue($session->renewable());
		$this->assertWriteMode(true, $session);
		$this->assertSame($originalToken, $session->token());
		$this->assertFalse($session->renewable(false));
		$this->assertFalse($session->renewable());
		$this->assertWriteMode(true, $session);
		$this->assertSame($originalToken, $session->token());

		// make time pass by more than half the session duration
		MockTime::$time = 1337000040;

		// verify that automatic renewing happens when re-enabling
		$this->assertTrue($session->renewable(true));
		$this->assertTrue($session->renewable());
		$this->assertWriteMode(true, $session);
		$this->assertNotSame($originalToken, $newToken = $session->token());
		$this->assertTrue($session->renewable(true));
		$this->assertTrue($session->renewable());
		$this->assertWriteMode(true, $session);
		$this->assertSame($newToken, $session->token());
	}

	public function testRenewNotRenewable(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionCode('error.session.notRenewable');

		$token = '2000000000.nonRenewable.' . $this->store->validKey;

		$session = Session::load($this->sessions, $token, 'cookie');
		$session->renew();
	}

	public function testTimeout(): void
	{
		$reflector = new ReflectionClass(Session::class);
		$stateProperty = $reflector->getProperty('state');

		$session = $this->sessions->create([
			'timeout' => 1234
		]);
		$session->regenerateToken();
		$session->commit();

		$this->assertSame(1234, $session->timeout());
		$this->assertWriteMode(false, $session);
		$this->assertSame(4321, $session->timeout(4321));
		$this->assertSame(4321, $session->timeout());
		$this->assertSame(time(), $stateProperty->getValue($session)->activity);
		$this->assertWriteMode(true, $session);
		$this->assertFalse($session->timeout(false));
		$this->assertFalse($session->timeout());
		$this->assertNull($stateProperty->getValue($session)->activity);
		$this->assertWriteMode(true, $session);
	}

	public function testTimeoutInvalidTimeout1(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'timeout' => 1234
		]);
		$session->timeout(-10);
	}

	public function testTimeoutInvalidTimeout2(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$session = $this->sessions->create([
			'timeout' => 1234
		]);
		$session->timeout(0);
	}

	public function testTimeoutInvalidType(): void
	{
		$this->expectException(TypeError::class);

		$session = $this->sessions->create([
			'timeout' => 1234
		]);
		$session->timeout('after an hour');
	}

	public function testTimeToTimestamp(): void
	{
		$reflector = new ReflectionClass(Session::class);
		$timeToTimestamp = $reflector->getMethod('timeToTimestamp');

		$this->assertSame(1234567890, $timeToTimestamp->invoke(null, 1234567890));
		$this->assertSame(1234567890, $timeToTimestamp->invoke(null, 1234567890, 1357924680));
		$this->assertSame(1514764800, $timeToTimestamp->invoke(null, '2018-01-01T00:00:00+00:00', 1357924680));
		$this->assertSame(strtotime('tomorrow', 1337000000), $timeToTimestamp->invoke(null, 'tomorrow')); // timestamp is from mock
		$this->assertSame(strtotime('tomorrow', 1357924680), $timeToTimestamp->invoke(null, 'tomorrow', 1357924680));
	}

	public function testTimeToTimestampInvalidParam(): void
	{
		$this->expectException(TypeError::class);

		$reflector = new ReflectionClass(Session::class);
		$timeToTimestamp = $reflector->getMethod('timeToTimestamp');

		$timeToTimestamp->invoke(null, ['tomorrow']);
	}

	public function testTimeToTimestampInvalidTimeString(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid time string: not a real date');

		$reflector = new ReflectionClass(Session::class);
		$timeToTimestamp = $reflector->getMethod('timeToTimestamp');

		$timeToTimestamp->invoke(null, 'not a real date');
	}

	public function testTouchWhenWriting(): void
	{
		$token   = '9999999999.timeoutActivity1.' . $this->store->validKey;
		$session = Session::load($this->sessions, $token, 'cookie');
		$this->assertWriteMode(false, $session);

		// a long-running request writes to the session much later
		MockTime::$time = 1337001000;
		$session->set('someKey', 'someValue');
		$session->commit();

		$data = $this->store->sessions['9999999999.timeoutActivity1'];
		$this->assertSame(1337001000, $data['lastActivity']);
	}
}
