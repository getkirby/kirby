import { describe, expect, it, type MockInstance, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import WriterInput from "@/components/Forms/Input/WriterInput.vue";
import type Editor from "@/components/Forms/Writer/Editor";
import Button from "@/components/Navigation/Button.vue";
import type { DialogState } from "@/panel/dialog";
import type { DrawerOptions } from "@/panel/drawer";
import Block from "./Block.vue";
import Options from "./BlockOptions.vue";
import DefaultType from "./Types/Default.vue";
import FieldsType from "./Types/Fields.vue";
import TextType from "./Types/Text.vue";

const fieldset = {
	icon: "text",
	name: "Text",
	tabs: { content: { fields: { text: { type: "writer" } } } },
	type: "text"
};

function mount(props = {}, attrs = {}) {
	return vueMount(Block, {
		props: {
			content: { text: "Hello" },
			endpoints: { field: "pages/a/fields/blocks", model: "pages/a" },
			fieldset,
			id: "a",
			type: "text",
			...props
		},
		attrs,
		attachTo: document.body
	});
}

function drawer(open: MockInstance) {
	return open.mock.calls.at(-1)?.[0] as DrawerOptions;
}

describe("k-block", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-block-container");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("marks the fieldset and preview type", () => {
			const wrapper = mount();
			expect(wrapper.classes()).toContain("k-block-container-fieldset-text");
			expect(wrapper.classes()).toContain("k-block-container-type-text");
			expect(wrapper.attributes("data-id")).toBe("a");
			expect(wrapper.attributes("tabindex")).toBe("0");
		});
	});

	// props
	describe("disabled prop", () => {
		it("makes the block unfocusable and hides the options", () => {
			const wrapper = mount({ disabled: true, isLastSelected: true });
			expect(wrapper.attributes("tabindex")).toBeUndefined();
			expect(wrapper.attributes("data-disabled")).toBe("true");
			expect(wrapper.findComponent(Options).exists()).toBe(false);
		});

		it("disables the block for a disabled fieldset", () => {
			const wrapper = mount({ fieldset: { ...fieldset, disabled: true } });
			expect(wrapper.attributes("data-disabled")).toBe("true");
		});
	});

	describe("fieldset prop", () => {
		it("previews the block with its type", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(TextType).props()).toMatchObject({
				content: { text: "Hello" }
			});
			expect(wrapper.find(".k-block").classes()).toStrictEqual([
				"k-block-type-text",
				"k-block"
			]);
		});

		it("previews the block with a custom preview", () => {
			const wrapper = mount({ fieldset: { ...fieldset, preview: "gallery" } });
			expect(wrapper.classes()).toContain("k-block-container-type-gallery");
			expect(wrapper.find(".k-block").classes()).toContain(
				"k-block-type-gallery"
			);
		});

		it("previews the block with the default without preview", () => {
			const wrapper = mount({ fieldset: { ...fieldset, preview: false } });
			expect(wrapper.findComponent(DefaultType).exists()).toBe(true);
			expect(wrapper.find(".k-block").classes()).toContain(
				"k-block-type-default"
			);
		});

		it("previews an unknown type with the default", () => {
			const wrapper = mount({
				fieldset: { ...fieldset, type: "unknown" },
				type: "unknown"
			});
			expect(wrapper.findComponent(DefaultType).exists()).toBe(true);
			expect(wrapper.classes()).not.toContain("k-block-container-type-unknown");
		});

		it("marks a block for translation", () => {
			const wrapper = mount({ fieldset: { ...fieldset, translate: false } });
			expect(wrapper.attributes("data-translate")).toBe("false");
		});
	});

	describe("isLastSelected prop", () => {
		// the options ask the preview, which only exists after the first render
		it("shows the options of the block once selected", async () => {
			const wrapper = mount({ isMergable: true });
			const editor = wrapper.findComponent(WriterInput).vm
				.editor as unknown as Editor;
			editor.setSelection(3, 3);
			await wrapper.setProps({ isLastSelected: true } as never);
			expect(wrapper.findComponent(Options).props()).toMatchObject({
				isEditable: true,
				isMergable: true,
				isSplitable: true
			});
		});

		it("puts the options before the block in the Tab order", async () => {
			const wrapper = mount();
			await wrapper.setProps({ isLastSelected: true } as never);
			const options = wrapper.findComponent(Options).element;
			expect(options.nextElementSibling?.classList).toContain("k-block");
		});

		it("names the options after the block type", async () => {
			const wrapper = mount();
			await wrapper.setProps({ isLastSelected: true } as never);
			expect(wrapper.findComponent(Options).attributes("aria-label")).toBe(
				"Text"
			);
		});

		it("shows no options by default", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Options).exists()).toBe(false);
		});
	});

	describe("isSelected prop", () => {
		it("marks the block", () => {
			const wrapper = mount({
				isBatched: true,
				isHidden: true,
				isSelected: true
			});
			expect(wrapper.attributes()).toMatchObject({
				"data-batched": "true",
				"data-hidden": "true",
				"data-selected": "true"
			});
		});
	});

	// computed
	describe("listeners computed", () => {
		it("passes the events of the preview on", () => {
			const wrapper = mount();
			const preview = wrapper.findComponent(TextType);
			preview.vm.$emit("append", "text");
			preview.vm.$emit("update", { text: "Hi" });
			preview.vm.$emit("split", [{}, {}]);
			expect(wrapper.emitted("append")).toStrictEqual([["text"]]);
			expect(wrapper.emitted("update")).toStrictEqual([[{ text: "Hi" }]]);
			expect(wrapper.emitted("split")).toStrictEqual([[[{}, {}]]]);
		});
	});

	describe("listenersForOptions computed", () => {
		it("splits the preview", () => {
			const wrapper = mount({ isLastSelected: true });
			const split = vi.spyOn(wrapper.findComponent(TextType).vm, "split");
			wrapper.findComponent(Options).vm.$emit("split");
			expect(split).toHaveBeenCalledOnce();
		});

		it("opens the drawer", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ isLastSelected: true });
			wrapper.findComponent(Options).vm.$emit("open");
			expect(open).toHaveBeenCalledOnce();
		});
	});

	describe("tabs computed", () => {
		it("adds the endpoints to each field", () => {
			const wrapper = mount();
			expect(wrapper.vm.tabs.content.fields.text.endpoints).toStrictEqual({
				field: "pages/a/fields/blocks/fieldsets/text/fields/text",
				model: "pages/a"
			});
		});
	});

	// methods
	describe("backspace()", () => {
		it("removes the block", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount();
			const event = new KeyboardEvent("keydown", { cancelable: true });
			Object.defineProperty(event, "target", { value: wrapper.element });
			wrapper.vm.backspace(event);
			expect(event.defaultPrevented).toBe(true);
			expect(open).toHaveBeenCalledOnce();
		});

		it("keeps the block while typing", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount();
			const event = new KeyboardEvent("keydown");
			Object.defineProperty(event, "target", {
				value: wrapper.find("[contenteditable]").element
			});
			expect(wrapper.vm.backspace(event)).toBe(false);
			expect(open).not.toHaveBeenCalled();
		});
	});

	describe("close()", () => {
		it("closes the drawer of the block", () => {
			const close = vi.spyOn(window.panel.drawer, "close");
			const wrapper = mount();
			wrapper.vm.close();
			expect(close).toHaveBeenCalledWith("a");
		});
	});

	describe("collapse()", () => {
		it("collapses and expands the preview", () => {
			const wrapper = mount({ fieldset: { ...fieldset, preview: "fields" } });
			const preview = wrapper.findComponent(FieldsType).vm;
			const collapse = vi
				.spyOn(preview, "collapse")
				.mockImplementation(() => {});
			const expand = vi.spyOn(preview, "expand").mockImplementation(() => {});
			wrapper.vm.collapse();
			wrapper.vm.expand();
			expect(collapse).toHaveBeenCalledOnce();
			expect(expand).toHaveBeenCalledOnce();
		});
	});

	describe("focus()", () => {
		it("focuses the preview", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(TextType).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});

		it("focuses the block without focusable preview", () => {
			const wrapper = mount({ fieldset: { ...fieldset, preview: false } });
			wrapper.vm.focus();
			expect(document.activeElement).toBe(wrapper.element);
		});
	});

	describe("goTo()", () => {
		it("focuses and opens the other block", () => {
			const wrapper = mount();
			const other = mount({ id: "b" });
			const open = vi.spyOn(other.vm, "open");
			wrapper.vm.goTo(other.vm);
			expect(document.activeElement).toBe(other.element);
			expect(open).toHaveBeenCalledWith(null, true);
		});
	});

	describe("isCollapsible()", () => {
		it("asks the preview", async () => {
			const text = mount();
			expect(text.vm.isCollapsible()).toBe(false);
			expect(text.vm.isExpandable()).toBe(false);
			expect(text.vm.isCollapsed()).toBe(false);

			const fields = mount({ fieldset: { ...fieldset, preview: "fields" } });
			await fields.findComponent(FieldsType).setData({ collapsed: true });
			expect(fields.vm.isCollapsible()).toBe(true);
			expect(fields.vm.isExpandable()).toBe(true);
			expect(fields.vm.isCollapsed()).toBe(true);
		});
	});

	describe("isSplitable()", () => {
		it("splits a preview that can split", () => {
			const wrapper = mount();
			const editor = wrapper.findComponent(WriterInput).vm
				.editor as unknown as Editor;
			editor.setSelection(3, 3);
			expect(wrapper.vm.isSplitable()).toBe(true);
		});

		it("splits no block in a full list", () => {
			const wrapper = mount({ isFull: true });
			expect(wrapper.vm.isSplitable()).toBe(false);
		});

		it("splits no preview without split()", () => {
			const wrapper = mount({ fieldset: { ...fieldset, preview: false } });
			expect(wrapper.vm.isSplitable()).toBe(false);
		});
	});

	describe("onClose()", () => {
		it("emits close and focuses the block", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(TextType).vm, "focus");
			wrapper.vm.onClose();
			expect(wrapper.emitted("close")).toHaveLength(1);
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("onFocusIn()", () => {
		it("emits focus for the block", async () => {
			const wrapper = mount();
			await wrapper.findComponent(TextType).trigger("focusin");
			expect(wrapper.emitted("focus")).toHaveLength(1);
		});

		it("keeps the focus of the options", async () => {
			const wrapper = mount({ isLastSelected: true });
			await wrapper
				.findComponent(Options)
				.findComponent(Button)
				.trigger("focusin");
			expect(wrapper.emitted("focus")).toBeUndefined();
		});

		it("emits no focus when disabled", async () => {
			const wrapper = mount({ disabled: true });
			await wrapper.findComponent(TextType).trigger("focusin");
			expect(wrapper.emitted("focus")).toBeUndefined();
		});
	});

	describe("onInput()", () => {
		it("emits the new content", () => {
			const wrapper = mount();
			wrapper.vm.onInput({ text: "Hi" });
			expect(wrapper.emitted("update")).toStrictEqual([[{ text: "Hi" }]]);
		});
	});

	describe("open()", () => {
		it("opens the drawer of the block", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ isHidden: true, next: {}, prev: undefined });
			wrapper.vm.open("content");
			expect(drawer(open)).toMatchObject({
				component: "k-block-drawer",
				id: "a",
				props: {
					icon: "text",
					next: true,
					prev: false,
					title: "Text",
					value: { text: "Hello" }
				},
				replace: false,
				tab: "content"
			});
			expect(wrapper.emitted("open")).toHaveLength(1);
		});

		it("passes the hidden state on to the open drawer", async () => {
			const wrapper = mount({ isHidden: true });
			wrapper.vm.open();
			await flushPromises();
			expect(window.panel.drawer.props.hidden).toBe(true);

			await wrapper.setProps({ isHidden: false } as never);
			expect(window.panel.drawer.props.hidden).toBe(false);
		});

		it("passes the drawer input on as update", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount();
			wrapper.vm.open();
			drawer(open).on.input({ text: "Hi" });
			expect(wrapper.emitted("update")).toStrictEqual([[{ text: "Hi" }]]);
		});

		it.each([
			["not editable", { fieldset: { ...fieldset, editable: false } }],
			["batched", { isBatched: true }],
			["disabled", { disabled: true }]
		])("opens nothing for a block that is %s", (_, props) => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount(props);
			wrapper.vm.open();
			expect(open).not.toHaveBeenCalled();
		});

		it("opens the drawer for the open event of the preview", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount();
			wrapper.findComponent(TextType).vm.$emit("open", "settings");
			expect(drawer(open).tab).toBe("settings");
		});
	});

	describe("remove()", () => {
		it("removes the block once confirmed", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const close = vi.spyOn(window.panel.drawer, "close");
			const wrapper = mount();
			wrapper.vm.remove();
			const dialog = open.mock.calls[0][0] as DialogState;
			expect(dialog.props.text).toBe("field.blocks.delete.confirm");
			dialog.on.submit();
			expect(close).toHaveBeenCalledWith("a");
			expect(wrapper.emitted("remove")).toStrictEqual([["a"]]);
		});

		it("removes all selected blocks when batched", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ isBatched: true });
			wrapper.vm.remove();
			expect(open).not.toHaveBeenCalled();
			expect(wrapper.emitted("removeSelected")).toHaveLength(1);
		});
	});

	describe("submit()", () => {
		it("closes the drawer and emits submit", () => {
			const close = vi.spyOn(window.panel.drawer, "close");
			const wrapper = mount();
			wrapper.vm.submit();
			expect(close).toHaveBeenCalledWith("a");
			expect(wrapper.emitted("submit")).toHaveLength(1);
		});
	});

	// events
	describe("keydown event", () => {
		it.each([
			["j", { ctrlKey: true }, "merge"],
			["down", { altKey: true, ctrlKey: true }, "selectDown"],
			["up", { altKey: true, ctrlKey: true }, "selectUp"],
			["down", { ctrlKey: true, shiftKey: true }, "sortDown"],
			["up", { ctrlKey: true, shiftKey: true }, "sortUp"]
		])("emits on ctrl+%s with modifiers", async (key, modifiers, event) => {
			const wrapper = mount();
			await wrapper.trigger("keydown." + key, modifiers);
			expect(wrapper.emitted(event)).toHaveLength(1);
		});
	});
});
