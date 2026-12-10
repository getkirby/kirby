import { InputRule } from "prosemirror-inputrules";
import type { Attrs, NodeType } from "prosemirror-model";

/**
 * Converts the surrounding list to the given list type when the marker
 * is typed at the start of its only item. The first paragraph of an item
 * cannot be wrapped in another list, so `wrappingInputRule` ignores it.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
export default function listInputRule(
	regexp: RegExp,
	type: NodeType,
	getAttrs: Attrs | ((match: RegExpMatchArray) => Attrs) = {}
): InputRule {
	return new InputRule(regexp, (state, match, start, end) => {
		const $start = state.doc.resolve(start);
		const depth = $start.depth - 2;

		// the cursor is not inside of a list item
		if (depth < 1) {
			return null;
		}

		const list = $start.node(depth);
		const parent = $start.node(depth - 1);
		const index = $start.index(depth - 1);

		if (
			list.type === type ||
			list.childCount !== 1 ||
			$start.index(depth + 1) !== 0 ||
			type.validContent(list.content) === false ||
			parent.canReplaceWith(index, index + 1, type) === false
		) {
			return null;
		}

		const attrs = getAttrs instanceof Function ? getAttrs(match) : getAttrs;

		return state.tr
			.delete(start, end)
			.setNodeMarkup($start.before(depth), type, attrs);
	});
}
