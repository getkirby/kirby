import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Input from "../../Input.vue";
import ListInput from "../../Input/ListInput.vue";
import WriterInput from "../../Input/WriterInput.vue";
import type Editor from "../../Writer/Editor";
import List from "./List.vue";

const fieldset = {
	tabs: { content: { fields: { text: { marks: ["bold"] } } } }
};

function mount(props = {}, attrs = {}) {
	return vueMount(List, {
		props: {
			content: { text: "<ul><li><p>A</p></li><li><p>B</p></li></ul>" },
			fieldset,
			...props
		},
		attrs
	});
}

function input(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Input);
}

// the writer sits inside the list input inside k-input
function writer(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(WriterInput);
}

function editor(wrapper: ReturnType<typeof mount>) {
	return writer(wrapper).vm.editor as unknown as Editor;
}

describe("k-block-type-list", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Input, "k-block-type-list-input");
		it.inheritsNoAttrs(mount);

		it("renders a list input", () => {
			const wrapper = mount();
			expect(input(wrapper).props()).toMatchObject({
				disabled: false,
				type: "list",
				value: "<ul><li><p>A</p></li><li><p>B</p></li></ul>"
			});
			expect(wrapper.findComponent(ListInput).props()).toMatchObject({
				marks: ["bold"]
			});
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables the input", () => {
			expect(input(mount({ disabled: true })).props()).toMatchObject({
				disabled: true
			});
		});
	});

	// computed
	describe("isSplitable computed", () => {
		it("is splitable with the cursor in the middle", () => {
			const wrapper = mount();
			editor(wrapper).setSelection(4, 4);
			expect(wrapper.vm.isSplitable).toBe(true);
		});

		it("is not splitable with the cursor at the end", () => {
			const wrapper = mount();
			const end = editor(wrapper).selectionAtEnd.head;
			editor(wrapper).setSelection(end, end);
			expect(wrapper.vm.isSplitable).toBe(false);
		});
	});

	describe("keys computed", () => {
		it("splits the list on mod+enter", () => {
			const wrapper = mount();
			const { keys } = wrapper.findComponent(ListInput).props() as {
				keys: Record<string, () => void>;
			};
			keys["Mod-Enter"]();
			expect(wrapper.emitted("split")).toHaveLength(1);
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(input(wrapper).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("input()", () => {
		it("returns the writer", () => {
			const wrapper = mount();
			expect(wrapper.vm.input()).toBe(writer(wrapper).vm);
		});
	});

	describe("merge()", () => {
		it("joins the lists of the blocks", () => {
			const wrapper = mount();
			wrapper.vm.merge([
				{ content: { text: "<ul><li><p>A</p></li></ul>" } },
				{ content: { text: "<ul><li><p>B</p></li></ul>" } }
			]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ text: "<ul><li><p>A</p></li><li><p>B</p></li></ul>" }]
			]);
		});

		it("joins ordered lists", () => {
			const wrapper = mount();
			wrapper.vm.merge([
				{ content: { text: `<ol start="3"><li><p>A</p></li></ol>` } },
				{ content: { text: "<ol><li><p>B</p></li></ol>" } }
			]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ text: `<ol start="3"><li><p>A</p></li><li><p>B</p></li></ol>` }]
			]);
		});

		it("moves the items into the list of the first block", () => {
			const wrapper = mount();
			wrapper.vm.merge([
				{ content: { text: "<ul><li><p>A</p></li></ul>" } },
				{ content: { text: "<ol><li><p>B</p></li></ol>" } },
				{ content: { text: "<ul><li><p>C</p></li></ul>" } }
			]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[
					{
						text: "<ul><li><p>A</p></li><li><p>B</p></li><li><p>C</p></li></ul>"
					}
				]
			]);
		});

		it("keeps an ordered first list", () => {
			const wrapper = mount();
			wrapper.vm.merge([
				{ content: { text: "<ol><li><p>A</p></li></ol>" } },
				{ content: { text: "<ul><li><p>B</p></li></ul>" } }
			]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ text: "<ol><li><p>A</p></li><li><p>B</p></li></ol>" }]
			]);
		});

		it("keeps the sublists of an item", () => {
			const wrapper = mount();
			const item =
				"<li><p>A</p><ol><li><p>B</p></li></ol><ul><li><p>C</p></li></ul></li>";
			wrapper.vm.merge([
				{ content: { text: `<ul>${item}</ul>` } },
				{ content: { text: "<ul><li><p>D</p></li></ul>" } }
			]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ text: `<ul>${item}<li><p>D</p></li></ul>` }]
			]);
		});

		it("skips empty blocks", () => {
			const wrapper = mount();
			wrapper.vm.merge([
				{ content: { text: "" } },
				{ content: { text: "<ul><li><p>A</p></li></ul>" } }
			]);
			wrapper.vm.merge([{ content: { text: "" } }, { content: { text: "" } }]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ text: "<ul><li><p>A</p></li></ul>" }],
				[{ text: "" }]
			]);
		});
	});

	describe("split()", () => {
		it("splits into two lists without the empty items at the cut", () => {
			const wrapper = mount({
				content: {
					text: "<ul><li><p>A</p></li><li><p></p></li><li><p>B</p></li></ul>"
				}
			});
			editor(wrapper).setSelection(8, 8);
			wrapper.vm.split();
			expect(wrapper.emitted("split")).toStrictEqual([
				[
					[
						{ text: "<ul><li><p>A</p></li></ul>" },
						{ text: "<ul><li><p>B</p></li></ul>" }
					]
				]
			]);
		});

		it("splits an ordered list and restarts the second list", () => {
			const wrapper = mount();
			vi.spyOn(writer(wrapper).vm, "getSplitContent").mockReturnValueOnce([
				`<ol start="2"><li><p>A</p></li><li><p></p></li></ol>`,
				`<ol start="2"><li><p></p></li><li><p>B</p></li></ol>`
			] as never);
			wrapper.vm.split();
			expect(wrapper.emitted("split")).toStrictEqual([
				[
					[
						{ text: `<ol start="2"><li><p>A</p></li></ol>` },
						{ text: "<ol><li><p>B</p></li></ol>" }
					]
				]
			]);
		});

		it("restarts the second list when splitting inside an item", () => {
			const wrapper = mount();
			vi.spyOn(writer(wrapper).vm, "getSplitContent").mockReturnValueOnce([
				`<ol start="2"><li><p>A</p></li></ol>`,
				`<ol start="2"><li><p>B</p></li></ol>`
			] as never);
			wrapper.vm.split();
			expect(wrapper.emitted("split")).toStrictEqual([
				[
					[
						{ text: `<ol start="2"><li><p>A</p></li></ol>` },
						{ text: "<ol><li><p>B</p></li></ol>" }
					]
				]
			]);
		});

		it("does nothing without split content", () => {
			const wrapper = mount();
			vi.spyOn(writer(wrapper).vm, "getSplitContent").mockReturnValueOnce(
				undefined as never
			);
			wrapper.vm.split();
			expect(wrapper.emitted("split")).toBeUndefined();
		});
	});

	// events
	describe("update event", () => {
		it("updates the text", () => {
			const wrapper = mount();
			input(wrapper).vm.$emit("input", "<ul><li><p>C</p></li></ul>");
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ text: "<ul><li><p>C</p></li></ul>" }]
			]);
		});
	});
});
