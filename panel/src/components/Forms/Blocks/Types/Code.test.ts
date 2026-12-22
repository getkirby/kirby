import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Input from "@/components/Forms/Input.vue";
import SelectInput from "@/components/Forms/Input/SelectInput.vue";
import TextareaInput from "@/components/Forms/Input/TextareaInput.vue";
import Code from "./Code.vue";

const languages = [
	{ text: "CSS", value: "css" },
	{ text: "PHP", value: "php" }
];

const fieldset = {
	tabs: {
		content: {
			fields: {
				code: { placeholder: "Your code …" },
				language: { label: "Language", options: languages }
			}
		}
	}
};

function mount(props = {}, attrs = {}) {
	return vueMount(Code, {
		props: {
			content: { code: "<?php", language: "php" },
			fieldset,
			...props
		},
		attrs
	});
}

function inputs(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(Input);
}

describe("k-block-type-code", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-block-type-code-editor");
		it.inheritsNoAttrs(mount);

		it("renders a monospace textarea for the code", () => {
			const wrapper = mount();
			expect(inputs(wrapper)[0].props()).toMatchObject({
				disabled: false,
				icon: false,
				type: "textarea",
				value: "<?php"
			});
			expect(wrapper.findComponent(TextareaInput).props()).toMatchObject({
				buttons: false,
				font: "monospace",
				placeholder: "Your code …",
				spellcheck: false
			});
		});

		it("renders a select for the language", () => {
			const wrapper = mount();
			const select = inputs(wrapper)[1];
			expect(wrapper.find(".k-block-type-code-editor-language").exists()).toBe(
				true
			);
			expect(select.props()).toMatchObject({
				disabled: false,
				icon: "code",
				type: "select",
				value: "php"
			});
			expect(wrapper.findComponent(SelectInput).props()).toMatchObject({
				ariaLabel: "Language",
				options: languages,
				required: true
			});
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables both inputs", () => {
			const wrapper = mount({ disabled: true });
			expect(inputs(wrapper).map((input) => input.props())).toMatchObject([
				{ disabled: true },
				{ disabled: true }
			]);
		});
	});

	// computed
	describe("languages computed", () => {
		it("hides the select without languages", () => {
			const wrapper = mount({ fieldset: {} });
			expect(inputs(wrapper)).toHaveLength(1);
			expect(wrapper.find(".k-block-type-code-editor-language").exists()).toBe(
				false
			);
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the code", () => {
			const wrapper = mount();
			const focus = vi.spyOn(inputs(wrapper)[0].vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("update event", () => {
		it("updates the code", () => {
			const wrapper = mount();
			inputs(wrapper)[0].vm.$emit("input", "<?php echo 1;");
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ code: "<?php echo 1;", language: "php" }]
			]);
		});

		it("updates the language", () => {
			const wrapper = mount();
			inputs(wrapper)[1].vm.$emit("input", "css");
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ code: "<?php", language: "css" }]
			]);
		});
	});
});
