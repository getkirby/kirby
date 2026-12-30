/**
 * Dispatches the event on the target and returns it,
 * for handlers that are called with the event directly
 */
export function dispatch<T extends Event>(target: EventTarget, event: T): T {
	target.dispatchEvent(event);
	return event;
}
