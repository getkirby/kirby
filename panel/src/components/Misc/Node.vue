<script>
import { h, resolveComponent } from "vue";
import { HtmlString } from "@/panel/html";

/**
 * Tags that can run or load code, or change the document
 */
const blocked = [
	"base",
	"embed",
	"frame",
	"iframe",
	"link",
	"meta",
	"object",
	"script",
	"style",
	"template"
];

/**
 * Renders a UI tree composed on the server, as produced by
 * `Kirby\Panel\Ui\Node::render()`:
 *
 * - component nodes `{ component, props, slots }` render the
 *   registered Vue component, plugin overrides included
 * - element nodes `{ tag, attrs, children, html }` render
 *   a plain element; `html` is only used as trusted `HtmlString`
 * - strings render as escaped text
 *
 * Nodes carry no ids. Their path is their position, e.g.
 * `root.default.1.default.0`, which is what server patches address.
 *
 * @example <k-node :node="node" />
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 * @internal
 */
const Node = {
	props: {
		node: {
			type: [Object, String],
			default: null
		}
	},
	methods: {
		/**
		 * Renders a child; components get their own node instance,
		 * so Vue skips unchanged subtrees after a patch
		 */
		child(node) {
			if (node?.component !== undefined) {
				return h(Node, { node });
			}

			return this.vnode(node);
		},
		component(node) {
			const component = resolveComponent(node.component);

			// an unknown name must not become an element of that name
			if (typeof component === "string") {
				console.warn(`Unknown component "${node.component}"`);
				return null;
			}

			const slots = {};

			for (const [name, children] of Object.entries(node.slots ?? {})) {
				slots[name] = () => children.map((child) => this.child(child));
			}

			return h(component, node.props ?? {}, slots);
		},
		element(node) {
			if (isTag(node.tag) === false) {
				console.warn(`Blocked element "${node.tag}"`);
				return null;
			}

			const attrs = {};

			for (const [name, value] of Object.entries(node.attrs ?? {})) {
				if (isAttr(name, value) === true) {
					attrs[name] = value;
				}
			}

			if (node.html instanceof HtmlString) {
				return h(node.tag, { ...attrs, innerHTML: node.html.toString() });
			}

			return h(
				node.tag,
				attrs,
				(node.children ?? []).map((child) => this.child(child))
			);
		},
		vnode(node) {
			if (node === null || node === undefined) {
				return null;
			}

			if (typeof node === "string") {
				return node;
			}

			if (node.component !== undefined) {
				return this.component(node);
			}

			return this.element(node);
		}
	},
	render() {
		return this.vnode(this.node);
	}
};

export default Node;

/**
 * Only plain attributes: lowercase names can't reach DOM
 * properties like `innerHTML`, `on*` would be event handlers
 */
export function isAttr(name, value) {
	if (/^[a-z][a-z0-9-]*$/.test(name) === false || name.startsWith("on")) {
		return false;
	}

	if (["action", "formaction", "href", "src"].includes(name) === true) {
		// browsers ignore whitespace and control characters in the scheme
		// eslint-disable-next-line no-control-regex
		const url = String(value).replace(/[\u0000- ]/g, "");
		return /^(javascript|vbscript):/i.test(url) === false;
	}

	return true;
}

export function isTag(tag) {
	return (
		typeof tag === "string" &&
		/^[a-z][a-z0-9-]*$/.test(tag) === true &&
		blocked.includes(tag) === false
	);
}
</script>
