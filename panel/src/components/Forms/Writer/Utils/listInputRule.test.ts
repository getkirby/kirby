import { inputRules, undoInputRule } from "prosemirror-inputrules";
import { DOMParser, type Node } from "prosemirror-model";
import {
	EditorState,
	TextSelection,
	type Transaction
} from "prosemirror-state";
import { describe, expect, it } from "vitest";
import { applyCommand, createSchemaWithNodes, toHTML } from "@test/unit/editor";
import BulletList from "../Nodes/BulletList";
import ListItem from "../Nodes/ListItem";
import OrderedList from "../Nodes/OrderedList";
import listInputRule from "./listInputRule";

const schema = createSchemaWithNodes({
	bulletList: new BulletList().schema,
	listItem: new ListItem().schema,
	orderedList: new OrderedList().schema,
	// list of a plugin with its own item type
	todoList: {
		content: "todoItem+",
		group: "block",
		parseDOM: [{ tag: "menu" }],
		toDOM: () => ["menu", 0]
	},
	todoItem: {
		content: "paragraph block*",
		parseDOM: [{ tag: "li", context: "todoList/", priority: 60 }],
		toDOM: () => ["li", 0]
	}
});

const bullet = listInputRule(/^\s*([-+*])\s$/, schema.nodes.bulletList);
const ordered = listInputRule(
	/^(\d+)\.\s$/,
	schema.nodes.orderedList,
	(match) => ({ order: +match[1] })
);

function parse(html: string): Node {
	const div = document.createElement("div");
	div.innerHTML = html;
	return DOMParser.fromSchema(schema).parse(div);
}

/**
 * Types a space at the `|` in the HTML and
 * returns the new state, or null if no rule applied
 */
function type(html: string): EditorState | null {
	const marked = parse(html);
	let cursor = 0;

	marked.descendants((node, pos) => {
		if (node.isText && node.text!.includes("|")) {
			cursor = pos + node.text!.indexOf("|");
		}
	});

	const doc = parse(html.replace("|", ""));
	const plugin = inputRules({ rules: [bullet, ordered] });
	const state = EditorState.create({
		doc,
		plugins: [plugin],
		selection: TextSelection.create(doc, cursor)
	});

	let result: EditorState | null = null;
	const view = {
		composing: false,
		dispatch: (tr: Transaction) => (result = state.apply(tr)),
		state
	};

	(
		plugin.props as unknown as {
			handleTextInput: (...args: unknown[]) => boolean;
		}
	).handleTextInput(view, cursor, cursor, " ");

	return result;
}

function typeHTML(html: string): string | null {
	const state = type(html);
	return state ? toHTML(schema, state.doc) : null;
}

describe("listInputRule", () => {
	it("converts a bullet list to an ordered list", () => {
		expect(typeHTML("<ul><li><p>1.|</p></li></ul>")).toBe(
			"<ol><li><p></p></li></ol>"
		);
	});

	it("converts an ordered list to a bullet list", () => {
		expect(typeHTML("<ol><li><p>-|</p></li></ol>")).toBe(
			"<ul><li><p></p></li></ul>"
		);
	});

	it("applies the attrs of the match", () => {
		expect(typeHTML("<ul><li><p>3.|</p></li></ul>")).toBe(
			'<ol start="3"><li><p></p></li></ol>'
		);
	});

	it("keeps the content after the cursor", () => {
		expect(
			typeHTML("<ul><li><p>1.|a</p><ul><li><p>b</p></li></ul></li></ul>")
		).toBe("<ol><li><p>a</p><ul><li><p>b</p></li></ul></li></ol>");
	});

	it("keeps the cursor in the item", () => {
		const { $from } = type("<ul><li><p>1.|a</p></li></ul>")!.selection;
		expect($from.parent.textContent).toBe("a");
		expect($from.parentOffset).toBe(0);
	});

	it("only converts the closest list", () => {
		expect(
			typeHTML("<ul><li><p>a</p><ul><li><p>1.|</p></li></ul></li></ul>")
		).toBe("<ul><li><p>a</p><ol><li><p></p></li></ol></li></ul>");
	});

	it("can be undone to keep the typed text", () => {
		const state = type("<ul><li><p>1.|</p></li></ul>")!;
		const undone = applyCommand(state, undoInputRule)!;
		expect(toHTML(schema, undone.doc)).toBe("<ul><li><p>1. </p></li></ul>");
	});

	it("ignores lists with multiple items", () => {
		expect(
			typeHTML("<ul><li><p>a</p></li><li><p>1.|</p></li></ul>")
		).toBeNull();
	});

	it("ignores lists of the same type", () => {
		expect(typeHTML("<ol><li><p>1.|</p></li></ol>")).toBeNull();
	});

	it("ignores lists with other items", () => {
		expect(typeHTML("<menu><li><p>1.|</p></li></menu>")).toBeNull();
	});

	it("ignores further paragraphs of an item", () => {
		expect(typeHTML("<ul><li><p>a</p><p>1.|</p></li></ul>")).toBeNull();
	});

	it("ignores paragraphs outside of lists", () => {
		expect(typeHTML("<p>1.|</p>")).toBeNull();
	});
});
