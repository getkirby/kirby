<?php

namespace Kirby\Template;

use Kirby\Exception\LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

#[CoversClass(Slot::class)]
class SlotTest extends TestCase
{
	public function testCloseWhenNotOpen(): void
	{
		$slot = new Slot('test');

		$this->expectException(LogicException::class);
		$this->expectExceptionMessageIs('The slot has not been opened');

		$slot->close();
	}

	public function testCloseWithClosedBuffer(): void
	{
		ob_start();
		echo 'outside';

		$slot = new Slot('test');
		$slot->open();
		echo 'inside';

		// closes the buffer of the slot
		ob_end_clean();

		try {
			$this->expectException(LogicException::class);
			$this->expectExceptionMessage('The "test" slot cannot be closed: its output was already ended inside of it, e.g. with `ob_end_clean()`');

			$slot->close();
		} finally {
			// the slot must not capture the surrounding output
			$this->assertSame('outside', ob_get_clean());
			$this->assertNull($slot->content);
		}
	}

	public function testCloseWithOpenBuffer(): void
	{
		$slot = new Slot('test');
		$slot->open();
		echo 'inside';

		// starts a buffer that is never closed
		ob_start();
		echo 'nested';

		try {
			$this->expectException(LogicException::class);
			$this->expectExceptionMessage('The "test" slot cannot be closed: an output buffer started inside of it, e.g. with `ob_start()` or `push()`, is still open');

			$slot->close();
		} finally {
			// clean up both buffers
			ob_end_clean();
			ob_end_clean();
		}
	}

	public function testConstruct(): void
	{
		$slot = new Slot('test');

		$this->assertSame('test', $slot->name());
		$this->assertFalse($slot->isOpen());
		$this->assertNull($slot->content);
		$this->assertNull($slot->render());
		$this->assertSame('', $slot->__toString());
	}

	public function testHelpers(): void
	{
		$this->assertNull(Snippet::$current);
		$snippet = Snippet::begin('test.php');
		$this->assertSame($snippet, Snippet::$current);

		$captureProp = new ReflectionProperty($snippet, 'capture');
		$slotsProp   = new ReflectionProperty($snippet, 'slots');

		$this->assertCount(0, $captureProp->getValue($snippet));
		$this->assertCount(0, $slotsProp->getValue($snippet));

		$slot = Slot::begin();
		$this->assertInstanceOf(Slot::class, $slot);
		$this->assertCount(1, $captureProp->getValue($snippet));
		$this->assertCount(0, $slotsProp->getValue($snippet));

		Slot::end();
		$this->assertCount(0, $captureProp->getValue($snippet));
		$this->assertCount(1, $slotsProp->getValue($snippet));
	}

	public function testOpenClose(): void
	{
		// all output must be captured
		$this->expectOutputString('');

		$slot = new Slot('test');

		$this->assertNull($slot->content);
		$this->assertFalse($slot->isOpen());
		$slot->open();
		$this->assertTrue($slot->isOpen());

		echo $content = 'Test';
		$slot->close();

		$this->assertFalse($slot->isOpen());
		$this->assertSame($content, $slot->content);
	}

	public function testOpenWhenAlreadyOpen(): void
	{
		$slot = new Slot('test');
		$slot->open();

		try {
			$this->expectException(LogicException::class);
			$this->expectExceptionMessageIs('The slot has already been opened');

			$slot->open();
		} finally {
			// clean up the orphan output buffer started by the first open()
			$slot->close();
		}
	}

	public function testRender(): void
	{
		// all output must be captured
		$this->expectOutputString('');

		$slot    = new Slot('test');
		$content = 'Test content';

		$slot->open();
		echo $content;
		$slot->close();

		$this->assertSame('Test content', $slot->content);
		$this->assertSame('Test content', $slot->render());
		$this->assertSame('Test content', $slot->__toString());
	}
}
