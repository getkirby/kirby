/**
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */

/**
 * Helper to set the focus inside an HTML element
 * @since 4.0.0
 *
 * @example
 * const form = document.querySelector(".k-form");
 * focus(form) // focuses first input in form
 * focus(".k-dialog", "title") // focuses field named "title" inside dialog
 */
export default function focus(
	element: HTMLElement | string | null,
	field?: string
): HTMLElement | false {
	if (typeof element === "string") {
		element = document.querySelector<HTMLElement>(element);
	}

	if (!element) {
		return false;
	}

	// prevent setting focus if an item inside element (e.g. the dialog)
	// already holds the focus currently
	if (
		!field &&
		element.contains(document.activeElement) &&
		element !== document.activeElement
	) {
		return false;
	}

	const selectors = [
		// prioritize elements that have set autofocus explicitly
		":where([autofocus], [data-autofocus])",
		// treat all types of inputs equally as second-best
		":where(input, textarea, select, [contenteditable=true], .input-focus)",
		// prefer submit button over other buttons
		"[type=submit]",
		"button"
	];

	// add selectors for a specific field
	// to the beginning of the selector array
	if (field) {
		// inputs with a hidden form element (e.g. writer) have
		// no focusable element by that name, so search their field
		const scoped = selectors.map(
			(selector) => `.k-field-name-${field} ${selector}`
		);
		selectors.unshift(`[name="${field}"]`, ...scoped);
	}

	// try to find a focusable element
	const target = focusTarget(element, selectors);

	// check if a focusable child was found
	if (target) {
		target.focus();
		return target;
	}

	// call the focus method of the element if it has one
	if (isFocusable(element) === true) {
		element.focus();
		return element;
	}

	// return false if nothing could be focused
	return false;
}

/**
 * Checks if the focused element is in a drawer or dialog
 */
export function focusIsInModal(element: HTMLElement): boolean {
	return !!(element.closest?.(".k-dialog") || element.closest?.(".k-drawer"));
}

/**
 * Tries to find a focusable child
 *
 * @example
 * focusTarget(form, ["[autofocus]", "input"])
 */
export function focusTarget(
	parent: HTMLElement,
	selectors: string[]
): HTMLElement | null {
	for (const selector of selectors) {
		for (const element of parent.querySelectorAll<HTMLElement>(selector)) {
			if (isFocusable(element) === true) {
				return element;
			}
		}
	}

	return null;
}

/**
 * Checks if the given HTML Element is focusable
 */
export function isFocusable(element: HTMLElement | null): boolean {
	if (!element) {
		return false;
	}

	// check if the element itself is disabled
	if (element.matches("[disabled], [aria-disabled], input[type=hidden]")) {
		return false;
	}

	// check if the element is a child of a disabled element
	if (element.closest("[aria-disabled]") || element.closest("[disabled]")) {
		return false;
	}

	// elements hidden from assistive technology must not get the focus
	if (element.closest('[aria-hidden="true"]')) {
		return false;
	}

	if (typeof element.focus === "function") {
		return true;
	}

	return false;
}
