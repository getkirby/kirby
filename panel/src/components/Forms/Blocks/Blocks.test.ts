import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	type MockInstance,
	onTestFinished,
	vi
} from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Draggable from "@/components/Misc/Draggable.vue";
import type { DialogState } from "@/panel/dialog";
import KBlock from "./Block.vue";
import Blocks from "./Blocks.vue";
import TextType from "./Types/Text.vue";

type Block = {
	content: Record<string, unknown>;
	id: string;
	isHidden?: boolean;
	type: string;
};

function fields(...names: string[]) {
	return {
		content: {
			fields: Object.fromEntries(names.map((name) => [name, { type: "text" }]))
		}
	};
}

const fieldsets = {
	heading: {
		name: "Heading",
		tabs: fields("text"),
		type: "heading",
		wysiwyg: true
	},
	image: { name: "Image", tabs: fields("alt"), type: "image" },
	text: { name: "Text", tabs: fields("text"), type: "text", wysiwyg: true }
};

function blocks(): Block[] {
	return [
		{ content: { text: "A" }, id: "a", type: "text" },
		{ content: { text: "B" }, id: "b", type: "text" },
		{ content: { alt: "C" }, id: "c", type: "image" }
	];
}

let get: MockInstance;
let post: MockInstance;

function mount(props = {}, attrs = {}) {
	return vueMount(Blocks, {
		props: {
			endpoints: { field: "pages/a/fields/text" },
			fieldsets,
			value: blocks(),
			...props
		},
		attrs,
		attachTo: document.body
	});
}

function items(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(KBlock);
}

function ids(list: Block[] | undefined) {
	return list?.map((block) => block.id);
}

function lastInput(wrapper: ReturnType<typeof mount>) {
	return wrapper.emitted("input")?.at(-1)?.[0] as Block[] | undefined;
}

// selected starts as an empty array, which TypeScript types as never[]
function selection(wrapper: ReturnType<typeof mount>, ids: string[]) {
	wrapper.vm.selected = ids as never[];
}

function dialog(open: MockInstance) {
	return open.mock.calls.at(-1)?.[0] as DialogState;
}

// moves the focus to a button outside of the field
function elsewhere() {
	const button = document.createElement("button");
	document.body.append(button);
	button.focus();
	onTestFinished(() => button.remove());
}

describe("k-blocks", () => {
	beforeEach(() => {
		get = vi
			.spyOn(window.panel.api, "get")
			.mockImplementation(async (path: string) => ({
				content: { text: "" },
				id: "new",
				type: path.split("/").pop()
			}));
		post = vi
			.spyOn(window.panel.api, "post")
			.mockResolvedValue([{ content: {}, id: "pasted", type: "text" }]);
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-blocks");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("marks an empty list", () => {
			const wrapper = mount({ value: [] });
			expect(wrapper.attributes("data-empty")).toBe("true");
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables the blocks", () => {
			const wrapper = mount({ disabled: true });
			expect(items(wrapper).map((item) => item.props())).toMatchObject([
				{ disabled: true },
				{ disabled: true },
				{ disabled: true }
			]);
			expect(wrapper.attributes("data-disabled")).toBe("true");
		});
	});

	describe("empty prop", () => {
		it("shows the default empty text", () => {
			const wrapper = mount({ value: [] });
			expect(wrapper.find(".k-blocks-empty").text()).toBe("field.blocks.empty");
		});

		it("shows the empty text", () => {
			const wrapper = mount({ empty: "No blocks yet", value: [] });
			expect(wrapper.find(".k-blocks-empty").text()).toBe("No blocks yet");
		});
	});

	describe("fieldsets prop", () => {
		it("passes the fieldset of each block", () => {
			const wrapper = mount();
			expect(items(wrapper)[2].props()).toMatchObject({
				fieldset: fieldsets.image
			});
		});

		it("explains missing fieldsets", () => {
			const wrapper = mount({ fieldsets: {} });
			expect(items(wrapper)).toHaveLength(0);
			expect(wrapper.findComponent(Empty).text()).toBe(
				"field.blocks.fieldsets.empty"
			);
		});
	});

	describe("group prop", () => {
		it("passes the group to the k-draggable", () => {
			const wrapper = mount({ group: "layout" });
			expect(wrapper.findComponent(Draggable).props("group")).toBe("layout");
		});
	});

	describe("value prop", () => {
		it("renders a block for each value", () => {
			const wrapper = mount();
			expect(items(wrapper).map((item) => item.props())).toMatchObject([
				{ id: "a" },
				{ id: "b" },
				{ id: "c" }
			]);
		});

		it("hides hidden blocks", () => {
			const value = blocks();
			value[1].isHidden = true;
			const wrapper = mount({ value });
			expect(items(wrapper)[1].props()).toMatchObject({ isHidden: true });
		});
	});

	// data
	describe("isEditing data", () => {
		it("opens and closes the editing state", () => {
			const wrapper = mount();
			items(wrapper)[0].vm.$emit("open");
			expect(wrapper.vm.isEditing).toBe(true);
			items(wrapper)[0].vm.$emit("close");
			expect(wrapper.vm.isEditing).toBe(false);
		});
	});

	// computed
	describe("draggableOptions computed", () => {
		it("sorts the blocks by their handles", () => {
			const wrapper = mount({ max: 3 });
			expect(wrapper.findComponent(Draggable).props()).toMatchObject({
				data: { fieldsets, isFull: true },
				handle: ".k-sort-handle",
				move: wrapper.vm.move
			});
		});
	});

	describe("isFull computed", () => {
		it("is never full without a maximum", () => {
			const wrapper = mount();
			expect(wrapper.vm.isFull).toBe(false);
		});

		it("is full at the maximum", () => {
			const wrapper = mount({ max: 3 });
			expect(items(wrapper)[0].props()).toMatchObject({ isFull: true });
		});
	});

	describe("isMergable computed", () => {
		it("merges several blocks of the same type", () => {
			const wrapper = mount();
			selection(wrapper, ["a", "b"]);
			expect(wrapper.vm.isMergable).toBe(true);
		});

		it("merges no single block", () => {
			const wrapper = mount();
			selection(wrapper, ["a"]);
			expect(wrapper.vm.isMergable).toBe(false);
		});

		it("merges no blocks of different types", () => {
			const wrapper = mount();
			selection(wrapper, ["a", "c"]);
			expect(wrapper.vm.isMergable).toBe(false);
		});
	});

	// watch
	describe("value watcher", () => {
		it("renders the blocks of a new value", async () => {
			const wrapper = mount();
			await wrapper.setProps({ value: [blocks()[2]] } as never);
			expect(items(wrapper).map((item) => item.props())).toMatchObject([
				{ id: "c" }
			]);
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		afterEach(() => {
			vi.useRealTimers();
		});

		it("listens to global events until unmounted", () => {
			const on = vi.spyOn(window.panel.events, "on");
			const off = vi.spyOn(window.panel.events, "off");
			const wrapper = mount();
			const names = on.mock.calls.map(([name]) => name);
			expect(names).toStrictEqual([
				"blur",
				"click",
				"focus",
				"copy",
				"keydown",
				"keyup",
				"paste"
			]);
			wrapper.unmount();
			expect(off.mock.calls.map(([name]) => name)).toStrictEqual(names);
		});

		it("focuses the first block with autofocus", () => {
			vi.useFakeTimers();
			const wrapper = mount({ autofocus: true });
			const focus = vi.spyOn(items(wrapper)[0].vm, "focus");
			vi.advanceTimersByTime(100);
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	// methods
	describe("add()", () => {
		it("inserts a new block of the type and focuses it", async () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.vm, "focus");
			await wrapper.vm.add("heading", 1);
			await flushPromises();
			expect(get).toHaveBeenCalledWith("pages/a/fields/text/fieldsets/heading");
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "new", "b", "c"]);
			expect(focus).toHaveBeenCalledExactlyOnceWith(
				expect.objectContaining({ id: "new" })
			);
		});

		it("opens a new block that is no wysiwyg block", async () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount();
			await wrapper.vm.add("image", 3);
			expect(open).toHaveBeenCalledOnce();
		});

		it("appends a new block", async () => {
			const wrapper = mount();
			items(wrapper)[0].vm.$emit("append", "heading");
			await flushPromises();
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "new", "b", "c"]);
		});
	});

	describe("choose()", () => {
		it("adds the only fieldset right away", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ fieldsets: { text: fieldsets.text } });
			await wrapper.vm.choose(0);
			expect(open).not.toHaveBeenCalled();
			expect(ids(lastInput(wrapper))).toStrictEqual(["new", "a", "b", "c"]);
		});

		it("asks for the fieldset to add", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const close = vi.spyOn(window.panel.dialog, "close");
			const wrapper = mount();
			wrapper.vm.choose(1);
			const options = dialog(open);
			expect(options.component).toBe("k-block-selector");
			expect(options.props.fieldsets).toStrictEqual(fieldsets);
			await options.on.submit("heading");
			await flushPromises();
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "new", "b", "c"]);
			expect(close).toHaveBeenCalledOnce();
		});
	});

	describe("chooseToConvert()", () => {
		it("asks for another fieldset and converts the block", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount();
			wrapper.vm.chooseToConvert(blocks()[0]);
			const options = dialog(open);
			expect(options.props).toMatchObject({
				disabledFieldsets: ["text"],
				headline: "field.blocks.changeType"
			});
			await options.on.submit("heading");
			await flushPromises();
			expect(lastInput(wrapper)?.[0]).toMatchObject({
				content: { text: "A" },
				id: "a",
				type: "heading"
			});
		});
	});

	describe("collapseAll()", () => {
		it("collapses each block", () => {
			const wrapper = mount();
			const collapse = items(wrapper).map((item) =>
				vi.spyOn(item.vm, "collapse")
			);
			wrapper.vm.collapseAll();
			expect(collapse.map((spy) => spy.mock.calls.length)).toStrictEqual([
				1, 1, 1
			]);
		});
	});

	describe("convert()", () => {
		it("keeps the content of fields with the same name and type", async () => {
			const wrapper = mount();
			await wrapper.vm.convert("image", blocks()[0]);
			expect(lastInput(wrapper)?.[0]).toStrictEqual({
				content: { text: "" },
				id: "a",
				type: "image"
			});
		});

		it("converts nothing to an unknown fieldset", async () => {
			const wrapper = mount();
			expect(await wrapper.vm.convert("video", blocks()[0])).toBe(false);
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("copy()", () => {
		function clipboard(wrapper: ReturnType<typeof mount>) {
			const write = vi.spyOn(wrapper.vm.$helper.clipboard, "write");
			write.mockImplementation(() => true);
			return write;
		}

		it("copies the selected blocks", () => {
			const success = vi.spyOn(window.panel.notification, "success");
			const wrapper = mount();
			const write = clipboard(wrapper);
			selection(wrapper, ["c", "a"]);
			wrapper.vm.copy();
			expect(ids(write.mock.calls[0][0] as Block[])).toStrictEqual(["a", "c"]);
			expect(success).toHaveBeenCalledOnce();
		});

		it("copies nothing without selection", () => {
			const wrapper = mount();
			const write = clipboard(wrapper);
			expect(wrapper.vm.copy()).toBe(false);
			expect(write).not.toHaveBeenCalled();
		});

		it("copies all blocks and deselects them again", () => {
			const wrapper = mount();
			const write = clipboard(wrapper);
			wrapper.vm.copyAll();
			expect(ids(write.mock.calls[0][0] as Block[])).toStrictEqual([
				"a",
				"b",
				"c"
			]);
			expect(wrapper.vm.selected).toStrictEqual([]);
		});
	});

	describe("duplicate()", () => {
		it("inserts a copy with a new id after the block", async () => {
			const wrapper = mount();
			await wrapper.vm.duplicate(blocks()[0], 0);
			const list = lastInput(wrapper);
			expect(list).toHaveLength(4);
			expect(list?.[1].content).toStrictEqual({ text: "A" });
			expect(list?.[1].id).not.toBe("a");
		});
	});

	describe("expandAll()", () => {
		it("expands each block", () => {
			const wrapper = mount();
			const expand = items(wrapper).map((item) => vi.spyOn(item.vm, "expand"));
			wrapper.vm.expandAll();
			expect(expand.map((spy) => spy.mock.calls.length)).toStrictEqual([
				1, 1, 1
			]);
		});
	});

	describe("fieldset()", () => {
		it("falls back to a box for an unknown type", () => {
			const wrapper = mount();
			expect(wrapper.vm.fieldset({ type: "video" })).toStrictEqual({
				icon: "box",
				name: "video",
				tabs: { content: { fields: {} } },
				type: "video"
			});
		});
	});

	describe("focus()", () => {
		it("selects and focuses the block", () => {
			const wrapper = mount();
			const focus = vi.spyOn(items(wrapper)[1].vm, "focus");
			wrapper.vm.focus(blocks()[1]);
			expect(wrapper.vm.selected).toStrictEqual(["b"]);
			expect(focus).toHaveBeenCalledOnce();
		});

		it("selects and focuses the first block without block", () => {
			const wrapper = mount();
			const focus = vi.spyOn(items(wrapper)[0].vm, "focus");
			wrapper.vm.focus();
			expect(wrapper.vm.selected).toStrictEqual(["a"]);
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("hide()", () => {
		it("hides the block", () => {
			const value = blocks();
			const wrapper = mount({ value });
			wrapper.vm.hide(value[0]);
			expect(lastInput(wrapper)?.[0].isHidden).toBe(true);
		});
	});

	describe("isCollapsible()", () => {
		it("asks the blocks", () => {
			// text blocks with a collapsible preview
			const wrapper = mount({
				fieldsets: {
					...fieldsets,
					text: { ...fieldsets.text, preview: "fields" }
				}
			});
			expect(wrapper.vm.isCollapsible()).toBe(true);
			expect(wrapper.vm.isExpandable()).toBe(true);
			expect(wrapper.vm.isFullyCollapsed()).toBe(false);
			expect(wrapper.vm.isFullyExpanded()).toBe(true);
		});
	});

	describe("isEventTarget()", () => {
		it("is true while a block of the field has focus", () => {
			const wrapper = mount();
			items(wrapper)[2].element.focus();
			expect(wrapper.vm.isEventTarget()).toBe(true);
		});

		it("is false while a nested field has focus", () => {
			const wrapper = mount();
			const nested = document.createElement("div");
			const button = document.createElement("button");
			nested.classList.add("k-blocks");
			nested.append(button);
			items(wrapper)[2].element.append(nested);
			button.focus();
			expect(wrapper.vm.isEventTarget()).toBe(false);
		});

		it("is false while the focus is outside the field", () => {
			const wrapper = mount();
			elsewhere();
			expect(wrapper.vm.isEventTarget()).toBe(false);
		});
	});

	describe("merge()", () => {
		it("merges the selected blocks into the first one", async () => {
			const wrapper = mount();
			const merge = vi.spyOn(wrapper.findComponent(TextType).vm, "merge");
			selection(wrapper, ["b", "a"]);
			await wrapper.vm.merge();
			expect(ids(merge.mock.calls[0][0] as Block[])).toStrictEqual(["a", "b"]);
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "c"]);
		});
	});

	describe("move()", () => {
		it("moves blocks within the same field", () => {
			const wrapper = mount();
			expect(wrapper.vm.move({ from: 1, to: 1 })).toBe(true);
		});

		it("moves no blocks of an unsupported type into another field", () => {
			const wrapper = mount();
			const event = {
				draggedData: { type: "video" },
				from: 1,
				to: 2,
				toData: { fieldsets, isFull: false }
			};
			expect(wrapper.vm.move(event)).toBe(false);
		});

		it("moves no blocks into a full field", () => {
			const wrapper = mount();
			const event = {
				draggedData: { type: "text" },
				from: 1,
				to: 2,
				toData: { fieldsets, isFull: true }
			};
			expect(wrapper.vm.move(event)).toBe(false);
		});
	});

	describe("onClickBlock()", () => {
		it("toggles the selection with a modifier key", () => {
			const wrapper = mount();
			const event = new MouseEvent("click", { metaKey: true });
			wrapper.vm.isMultiSelectKey = true;
			wrapper.vm.onClickBlock(blocks()[1], event);
			expect(wrapper.vm.selected).toStrictEqual(["b"]);
			wrapper.vm.onClickBlock(blocks()[1], event);
			expect(wrapper.vm.selected).toStrictEqual([]);
		});
	});

	describe("onClickGlobal()", () => {
		function outside() {
			const overlay = document.createElement("dialog");
			overlay.classList.add("k-overlay");
			const target = document.createElement("div");
			document.body.append(overlay, target);
			onTestFinished(() => {
				overlay.remove();
				target.remove();
			});
			return target;
		}

		it("deselects all blocks on a click outside", () => {
			const wrapper = mount();
			selection(wrapper, ["a", "b"]);
			wrapper.vm.onClickGlobal({ target: outside() } as unknown as MouseEvent);
			expect(wrapper.vm.selected).toStrictEqual([]);
		});

		it("keeps the selection while the focus stays in the blocks", () => {
			const wrapper = mount();
			const button = document.createElement("button");
			wrapper.element.append(button);
			button.focus();
			selection(wrapper, ["a"]);
			wrapper.vm.onClickGlobal({ target: outside() } as unknown as MouseEvent);
			expect(wrapper.vm.selected).toStrictEqual(["a"]);
		});
	});

	describe("onCopy()", () => {
		// Firefox targets the text selection or body, not the focused block
		const event = { target: document.body } as unknown as ClipboardEvent;

		it("copies while a block of the field has focus", () => {
			const wrapper = mount();
			const copy = vi.spyOn(wrapper.vm, "copy").mockReturnValue(undefined);
			items(wrapper)[2].element.focus();
			wrapper.vm.onCopy(event);
			expect(copy).toHaveBeenCalledWith(event);
		});

		it("copies nothing while the focus is outside the field", () => {
			const wrapper = mount();
			const copy = vi.spyOn(wrapper.vm, "copy");
			elsewhere();
			selection(wrapper, ["c"]);
			expect(wrapper.vm.onCopy(event)).toBe(false);
			expect(copy).not.toHaveBeenCalled();
		});
	});

	describe("onFocus()", () => {
		it("selects the focused block", () => {
			const wrapper = mount();
			wrapper.vm.onFocus(blocks()[2]);
			expect(wrapper.vm.selected).toStrictEqual(["c"]);
		});

		it("keeps the selection while multi-selecting", () => {
			const wrapper = mount();
			selection(wrapper, ["a"]);
			wrapper.vm.isMultiSelectKey = true;
			wrapper.vm.onFocus(blocks()[2]);
			expect(wrapper.vm.selected).toStrictEqual(["a"]);
		});
	});

	describe("onKey()", () => {
		it("tracks the modifier keys", () => {
			const wrapper = mount();
			wrapper.vm.onKey(new KeyboardEvent("keydown", { altKey: true }));
			expect(wrapper.vm.isMultiSelectKey).toBe(true);
		});

		it("reduces the selection to the first block on escape", async () => {
			const wrapper = mount();
			selection(wrapper, ["b", "c"]);
			await wrapper.vm.onKey(new KeyboardEvent("keydown", { code: "Escape" }));
			expect(wrapper.vm.selected).toStrictEqual(["b"]);
		});
	});

	describe("onPaste()", () => {
		// Firefox targets the text selection or body, not the focused block
		const event = { target: document.body } as unknown as ClipboardEvent;

		it("pastes while a block of the field has focus", () => {
			const wrapper = mount();
			const paste = vi.spyOn(wrapper.vm, "paste").mockResolvedValue(undefined);
			items(wrapper)[2].element.focus();
			wrapper.vm.onPaste(event);
			expect(paste).toHaveBeenCalledWith(event);
		});

		it("pastes nothing while the focus is outside the field", () => {
			const wrapper = mount();
			const paste = vi.spyOn(wrapper.vm, "paste");
			elsewhere();
			selection(wrapper, ["c"]);
			expect(wrapper.vm.onPaste(event)).toBe(false);
			expect(paste).not.toHaveBeenCalled();
		});
	});

	describe("paste()", () => {
		function clipboard(wrapper: ReturnType<typeof mount>) {
			const read = vi.spyOn(wrapper.vm.$helper.clipboard, "read");
			read.mockImplementation(() => "<p>Pasted</p>");
		}

		it("converts the clipboard into blocks after the selection", async () => {
			const success = vi.spyOn(window.panel.notification, "success");
			const wrapper = mount();
			clipboard(wrapper);
			selection(wrapper, ["a"]);
			await wrapper.vm.paste(new Event("paste"));
			expect(post).toHaveBeenCalledWith("pages/a/fields/text/paste", {
				html: "<p>Pasted</p>"
			});
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "pasted", "b", "c"]);
			expect(success).toHaveBeenCalledOnce();
		});

		it("pastes at the end without selection", async () => {
			const wrapper = mount();
			clipboard(wrapper);
			await wrapper.vm.paste(new Event("paste"));
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "b", "c", "pasted"]);
		});

		it("pastes no more blocks than the maximum allows", async () => {
			post.mockResolvedValue([
				{ content: {}, id: "x", type: "text" },
				{ content: {}, id: "y", type: "text" }
			]);
			const wrapper = mount({ max: 4 });
			clipboard(wrapper);
			await wrapper.vm.paste(new Event("paste"), 0);
			expect(ids(lastInput(wrapper))).toStrictEqual(["x", "a", "b", "c"]);
		});

		it("pastes nothing into a field over the maximum", async () => {
			post.mockResolvedValue([
				{ content: {}, id: "x", type: "text" },
				{ content: {}, id: "y", type: "text" },
				{ content: {}, id: "z", type: "text" }
			]);
			const wrapper = mount({ max: 2 });
			clipboard(wrapper);
			await wrapper.vm.paste(new Event("paste"), 0);
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "b", "c"]);
		});
	});

	describe("pasteboard()", () => {
		it("opens the pasteboard", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount();
			wrapper.vm.pasteboard();
			expect(dialog(open)).toStrictEqual({
				component: "k-block-pasteboard",
				on: { paste: wrapper.vm.paste }
			});
		});
	});

	describe("prevNext()", () => {
		// the refs only exist after the first render,
		// selecting a block renders them into the neighbours
		it("passes the neighbours to each block once selected", async () => {
			const wrapper = mount();
			selection(wrapper, ["a"]);
			await wrapper.vm.$nextTick();
			const [first, second] = items(wrapper);
			expect(second.props("prev")).toBe(first.vm);
			expect(first.props("prev")).toBeUndefined();
		});
	});

	describe("remove()", () => {
		it("removes and deselects the block", () => {
			const wrapper = mount();
			selection(wrapper, ["b"]);
			wrapper.vm.remove(blocks()[1]);
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "c"]);
			expect(wrapper.vm.selected).toStrictEqual([]);
		});

		it("removes all blocks once confirmed", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const close = vi.spyOn(window.panel.dialog, "close");
			const wrapper = mount();
			wrapper.vm.removeAll();
			dialog(open).on.submit();
			expect(lastInput(wrapper)).toStrictEqual([]);
			expect(close).toHaveBeenCalledOnce();
		});

		it("removes the selected blocks once confirmed", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount();
			selection(wrapper, ["a", "c"]);
			wrapper.vm.removeSelected();
			expect(dialog(open).props.text).toBe(
				"field.blocks.delete.confirm.selected"
			);
			dialog(open).on.submit();
			expect(ids(lastInput(wrapper))).toStrictEqual(["b"]);
			expect(wrapper.vm.selected).toStrictEqual([]);
		});

		it("removes and duplicates the block", () => {
			const wrapper = mount();
			items(wrapper)[0].vm.$emit("duplicate");
			expect(lastInput(wrapper)).toHaveLength(4);
			items(wrapper)[0].vm.$emit("remove");
			expect(lastInput(wrapper)).toHaveLength(3);
		});
	});

	describe("select()", () => {
		it("adds the block to the selection once", () => {
			const wrapper = mount();
			wrapper.vm.select(blocks()[0]);
			wrapper.vm.select(blocks()[0]);
			expect(wrapper.vm.selected).toStrictEqual(["a"]);
		});

		it("selects all blocks", () => {
			const wrapper = mount();
			wrapper.vm.selectAll();
			expect(wrapper.vm.selected).toStrictEqual(["a", "b", "c"]);
		});

		it("extends the selection down and up", () => {
			const wrapper = mount();
			selection(wrapper, ["b"]);
			wrapper.vm.selectDown();
			wrapper.vm.selectUp();
			expect(wrapper.vm.selected).toStrictEqual(["b", "c", "a"]);
		});

		it("marks the last selected block", async () => {
			const wrapper = mount();
			selection(wrapper, ["a", "b"]);
			await wrapper.vm.$nextTick();
			expect(
				items(wrapper).map((item) => item.props("isLastSelected"))
			).toStrictEqual([false, true, false]);
			expect(items(wrapper)[0].props()).toMatchObject({ isBatched: true });
		});
	});

	describe("show()", () => {
		it("shows the block", () => {
			const value = blocks();
			value[0].isHidden = true;
			const wrapper = mount({ value });
			wrapper.vm.show(value[0]);
			expect(lastInput(wrapper)?.[0].isHidden).toBe(false);
		});
	});

	describe("sort()", () => {
		it("moves the block and keeps the focus on it", async () => {
			const wrapper = mount();
			const focus = vi.spyOn(items(wrapper)[0].vm, "focus");
			await wrapper.vm.sort(blocks()[0], 0, 1);
			expect(ids(lastInput(wrapper))).toStrictEqual(["b", "a", "c"]);
			expect(focus).toHaveBeenCalledOnce();
		});

		it("keeps the first block at the top", async () => {
			const wrapper = mount();
			await wrapper.vm.sort(blocks()[0], 0, -1);
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("sorts the block down and up", async () => {
			const wrapper = mount();
			items(wrapper)[1].vm.$emit("sortDown");
			await flushPromises();
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "c", "b"]);
		});
	});

	describe("split()", () => {
		it("splits the block into two", async () => {
			const wrapper = mount();
			await wrapper.vm.split(blocks()[0], 0, [{ text: "A1" }, { text: "A2" }]);
			const list = lastInput(wrapper);
			expect(ids(list)).toStrictEqual(["a", "new", "b", "c"]);
			expect(list?.[0].content).toStrictEqual({ text: "A1" });
			expect(list?.[1].content).toStrictEqual({ text: "A2" });
		});
	});

	describe("update()", () => {
		it("updates the content of the block", () => {
			const wrapper = mount();
			wrapper.vm.update(blocks()[1], { text: "B2" });
			expect(lastInput(wrapper)?.[1].content).toStrictEqual({ text: "B2" });
		});

		it("updates the content of the block on its update event", () => {
			const wrapper = mount();
			items(wrapper)[2].vm.$emit("update", { alt: "C2" });
			expect(lastInput(wrapper)?.[2].content).toStrictEqual({ alt: "C2" });
		});
	});

	// events
	describe("click event", () => {
		it("chooses a block with a click on the empty state", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ value: [] });
			wrapper.find(".k-blocks-empty").trigger("click");
			expect(dialog(open).component).toBe("k-block-selector");
		});
	});

	describe("keydown event", () => {
		it("moves a block once with the arrow keys on its sort handle", async () => {
			const wrapper = mount();
			// the options with the handle show for the last selected block
			selection(wrapper, ["a"]);
			await flushPromises();
			const handle = wrapper.find(".k-sort-handle");
			(handle.element as HTMLElement).focus();
			await handle.trigger("keydown", { key: "ArrowDown" });
			expect(wrapper.emitted("input")).toHaveLength(1);
			expect(ids(lastInput(wrapper))).toStrictEqual(["b", "a", "c"]);
		});
	});

	describe("sort event", () => {
		it("emits the blocks after dragging", () => {
			const wrapper = mount();
			wrapper.findComponent(Draggable).vm.$emit("sort");
			expect(ids(lastInput(wrapper))).toStrictEqual(["a", "b", "c"]);
		});
	});
});
