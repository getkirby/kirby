/**
 * A UI tree composed on the server, see `k-node`
 */
export type TreeNode =
	| string
	| {
			attrs?: Record<string, unknown>;
			children?: TreeNode[];
			component?: string;
			html?: unknown;
			props?: Record<string, unknown>;
			slots?: Record<string, TreeNode[]>;
			tag?: string;
	  };

/**
 * Replaces the node at a path like `root.default.1.default.0`.
 * Only the nodes on the way down are copied: untouched
 * subtrees keep their identity, so Vue skips them.
 *
 * @since 7.0.0
 */
export function replace(
	tree: TreeNode,
	path: string,
	node: TreeNode
): TreeNode {
	return walk(tree, path.split(".").slice(1), node);
}

function walk(tree: TreeNode, path: string[], node: TreeNode): TreeNode {
	if (path.length === 0) {
		return node;
	}

	if (typeof tree === "string") {
		throw new Error(`Invalid tree path: ${path.join(".")}`);
	}

	const [slot, index, ...rest] = path;
	const children = tree.tag !== undefined ? tree.children : tree.slots?.[slot];
	const child = children?.[Number(index)];

	if (child === undefined) {
		throw new Error(`Invalid tree path: ${path.join(".")}`);
	}

	const next = [...children!];
	next[Number(index)] = walk(child, rest, node);

	if (tree.tag !== undefined) {
		return { ...tree, children: next };
	}

	return { ...tree, slots: { ...tree.slots, [slot]: next } };
}
