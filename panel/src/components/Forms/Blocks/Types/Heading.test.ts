import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Input from "../../Input.vue";
import SelectInput from "../../Input/SelectInput.vue";
import type Editor from "../../Writer/Editor";
import WriterInput from "../../Input/WriterInput.vue";
import Heading from "./Heading.vue";

type Keys = Record<string, () => void>;

const levels = [
	{ text: "H1", value: "h1" },
	{ text: "H2", value: "h2" },
	{ text: "H6", value: "h6" }
];

const fieldset = {
	tabs: {
		content: {
			fields: {
				level: { label: "Level", options: levels },
				text: { marks: ["bold"], placeholder: "Heading …" }
			}
		}
	}
};

function mount(props = {}, attrs = {}) {
	return vueMount(Heading, {
		props: { content: { level: "h2", text: "Hello" }, fieldset, ...props },
		attrs
	});
}

function writer(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(WriterInput);
}

function editor(wrapper: ReturnType<typeof mount>) {
	return writer(wrapper).vm.editor as unknown as Editor;
}

describe("k-block-type-heading", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-block-type-heading-input");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("marks the level", () => {
			expect(mount().attributes("data-level")).toBe("h2");
		});

		it("renders an inline writer with the text field's options", () => {
			const wrapper = mount();
			expect(writer(wrapper).props()).toMatchObject({
				disabled: false,
				inline: true,
				marks: ["bold"],
				placeholder: "Heading …",
				value: "Hello"
			});
		});

		it("renders a select for the level", () => {
			const wrapper = mount();
			const select = wrapper.findComponent(Input);
			expect(select.classes()).toContain("k-block-type-heading-level");
			expect(select.props()).toMatchObject({
				type: "select",
				value: "h2"
			});
			expect(wrapper.findComponent(SelectInput).props()).toMatchObject({
				ariaLabel: "Level",
				options: levels,
				required: true
			});
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables the writer and hides the level", () => {
			const wrapper = mount({ disabled: true });
			expect(writer(wrapper).props()).toMatchObject({ disabled: true });
			expect(wrapper.findComponent(Input).exists()).toBe(false);
		});
	});

	// computed
	describe("isSplitable computed", () => {
		it("is splitable with the cursor in the middle", () => {
			const wrapper = mount();
			editor(wrapper).setSelection(3, 3);
			expect(wrapper.vm.isSplitable).toBe(true);
		});

		it("is not splitable with the cursor at the start", async () => {
			const wrapper = mount();
			const start = editor(wrapper).selectionAtStart.head;
			editor(wrapper).setSelection(start, start);
			expect(wrapper.vm.isSplitable).toBe(false);
		});
	});

	describe("keys computed", () => {
		it("appends a text block on enter at the end", () => {
			const wrapper = mount();
			const end = editor(wrapper).selectionAtEnd.head;
			editor(wrapper).setSelection(end, end);
			(writer(wrapper).props() as { keys: Keys }).keys.Enter();
			expect(wrapper.emitted("append")).toStrictEqual([["text"]]);
			expect(wrapper.emitted("split")).toBeUndefined();
		});

		it("splits the heading on enter in the middle", () => {
			const wrapper = mount();
			editor(wrapper).setSelection(3, 3);
			(writer(wrapper).props() as { keys: Keys }).keys.Enter();
			expect(wrapper.emitted("split")).toHaveLength(1);
			expect(wrapper.emitted("append")).toBeUndefined();
		});

		it("follows the cursor of the editor on enter", async () => {
			const wrapper = mount();
			await wrapper.vm.$nextTick();
			const input = wrapper.findComponent(WriterInput);
			const editor = input.vm.editor as unknown as Editor;
			const end = editor.selectionAtEnd.head;

			editor.setSelection(end, end);
			wrapper.vm.keys.Enter();
			expect(wrapper.emitted("append")).toStrictEqual([["text"]]);
			expect(wrapper.emitted("split")).toBeUndefined();

			editor.setSelection(3, 3);
			wrapper.vm.keys.Enter();
			expect(wrapper.emitted("append")).toHaveLength(1);
			expect(wrapper.emitted("split")).toStrictEqual([
				[[{ text: "Hel" }, { level: "h3", text: "lo" }]]
			]);
		});

		it("splits the heading on mod+enter", () => {
			const wrapper = mount();
			(writer(wrapper).props() as { keys: Keys }).keys["Mod-Enter"]();
			expect(wrapper.emitted("split")).toHaveLength(1);
		});
	});

	describe("levels computed", () => {
		it("hides the select for a single level", () => {
			const wrapper = mount({
				fieldset: {
					tabs: { content: { fields: { level: { options: [levels[1]] } } } }
				}
			});
			expect(wrapper.findComponent(Input).exists()).toBe(false);
		});
	});

	describe("textField computed", () => {
		it("allows marks without text field", () => {
			const wrapper = mount({ fieldset: {} });
			expect(writer(wrapper).props()).toMatchObject({ marks: true });
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the writer", () => {
			const wrapper = mount();
			const focus = vi.spyOn(writer(wrapper).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("merge()", () => {
		it("joins the texts of the blocks", () => {
			const wrapper = mount();
			wrapper.vm.merge([
				{ content: { text: "Hello" } },
				{ content: { text: "World" } }
			]);
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ level: "h2", text: "Hello World" }]
			]);
		});
	});

	describe("split()", () => {
		it("splits into the same and the next lower level", () => {
			const wrapper = mount();
			editor(wrapper).setSelection(3, 3);
			wrapper.vm.split();
			expect(wrapper.emitted("split")).toStrictEqual([
				[[{ text: "Hel" }, { level: "h3", text: "lo" }]]
			]);
		});

		it("keeps the lowest level", () => {
			const wrapper = mount({ content: { level: "h6", text: "Hello" } });
			editor(wrapper).setSelection(3, 3);
			wrapper.vm.split();
			expect(wrapper.emitted("split")?.[0][0]).toStrictEqual([
				{ text: "Hel" },
				{ level: "h6", text: "lo" }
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
			writer(wrapper).vm.$emit("input", "Hi");
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ level: "h2", text: "Hi" }]
			]);
		});

		it("updates the level", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "h1");
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ level: "h1", text: "Hello" }]
			]);
		});
	});
});
