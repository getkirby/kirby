import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Input from "../../Input.vue";
import TextareaInput from "../../Input/TextareaInput.vue";
import Markdown from "./Markdown.vue";

const fieldset = {
	tabs: {
		content: { fields: { text: { placeholder: "Markdown …" } } }
	}
};

function mount(props = {}, attrs = {}) {
	return vueMount(Markdown, {
		props: { content: { text: "# Hello" }, fieldset, ...props },
		attrs
	});
}

function input(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Input);
}

describe("k-block-type-markdown", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Input, "k-block-type-markdown-input");
		it.inheritsNoAttrs(mount);

		it("renders a monospace textarea", () => {
			const wrapper = mount();
			expect(input(wrapper).props()).toMatchObject({
				disabled: false,
				type: "textarea",
				value: "# Hello"
			});
			expect(wrapper.findComponent(TextareaInput).props()).toMatchObject({
				buttons: false,
				font: "monospace",
				placeholder: "Markdown …",
				spellcheck: false
			});
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables the textarea", () => {
			expect(input(mount({ disabled: true })).props()).toMatchObject({
				disabled: true
			});
		});
	});

	// computed
	describe("placeholder computed", () => {
		it("has no placeholder without text field", () => {
			const wrapper = mount({ fieldset: {} });
			expect(wrapper.findComponent(TextareaInput).props()).toMatchObject({
				placeholder: undefined
			});
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the textarea", () => {
			const wrapper = mount();
			const focus = vi.spyOn(input(wrapper).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("update event", () => {
		it("updates the text", () => {
			const wrapper = mount({ content: { foo: "bar", text: "# Hello" } });
			input(wrapper).vm.$emit("input", "# Hi");
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ foo: "bar", text: "# Hi" }]
			]);
		});
	});
});
