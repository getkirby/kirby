import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import TextareaInput from "../Input/TextareaInput.vue";
import TextareaField from "./TextareaField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(TextareaField, {
		props,
		attrs
	});
}

describe("k-textarea-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-textarea-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a textarea k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "textarea"
			});
		});
	});

	// props
	describe("buttons prop", () => {
		it("passes the buttons to the k-input", () => {
			const wrapper = mount({ buttons: ["bold"] });
			expect(wrapper.findComponent(TextareaInput).props()).toMatchObject({
				buttons: ["bold"]
			});
		});
	});

	describe("counter prop", () => {
		it("counts the characters", () => {
			const wrapper = mount({ maxlength: 100, value: "Hello" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: {
					count: 5,
					max: 100,
					min: undefined
				}
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "text" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "text"
			});
			expect(wrapper.findComponent(TextareaInput).props()).toMatchObject({
				id: "text"
			});
		});
	});

	describe("uploads prop", () => {
		it("passes the uploads to the k-input", () => {
			const wrapper = mount({ uploads: true });
			expect(wrapper.findComponent(TextareaInput).props()).toMatchObject({
				uploads: true
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "Hello" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "Hello"
			});
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the k-input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(Input).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the k-input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "Hello");
			expect(wrapper.emitted("input")).toStrictEqual([["Hello"]]);
		});
	});
});
