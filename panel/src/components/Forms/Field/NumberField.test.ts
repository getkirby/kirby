import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import NumberInput from "../Input/NumberInput.vue";
import NumberField from "./NumberField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(NumberField, {
		props,
		attrs
	});
}

describe("k-number-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-number-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a number k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "number"
			});
		});
	});

	// props
	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "amount" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "amount"
			});
			expect(wrapper.findComponent(NumberInput).props()).toMatchObject({
				id: "amount"
			});
		});
	});

	describe("max prop", () => {
		it("passes the maximum to the k-input", () => {
			const wrapper = mount({ max: 50 });
			expect(wrapper.findComponent(NumberInput).props()).toMatchObject({
				max: 50
			});
		});
	});

	describe("min prop", () => {
		it("passes the minimum to the k-input", () => {
			const wrapper = mount({ min: 5 });
			expect(wrapper.findComponent(NumberInput).props()).toMatchObject({
				min: 5
			});
		});
	});

	describe("step prop", () => {
		it("passes the step to the k-input", () => {
			const wrapper = mount({ step: 0.5 });
			expect(wrapper.findComponent(NumberInput).props()).toMatchObject({
				step: 0.5
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: 12 });
			expect(wrapper.findComponent(Input).props()).toMatchObject({ value: 12 });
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
			wrapper.findComponent(Input).vm.$emit("input", 12);
			expect(wrapper.emitted("input")).toStrictEqual([[12]]);
		});
	});
});
