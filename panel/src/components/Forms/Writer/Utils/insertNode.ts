import {
	type Attrs,
	type Fragment,
	type Mark,
	type Node,
	type NodeType
} from "prosemirror-model";
import type { Command } from "prosemirror-state";

/**
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
export default function insertNode(
	type: NodeType,
	attrs?: Attrs | null,
	content?: Fragment | Node | Node[],
	marks?: Mark[]
): Command {
	return (state, dispatch): boolean => {
		const { tr } = state;
		const node = type.create(attrs, content, marks);

		tr.replaceSelectionWith(node).scrollIntoView();

		if (dispatch) {
			dispatch(tr);
		}

		return true;
	};
}
