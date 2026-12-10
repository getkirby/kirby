import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import RangeInput from "../Input/RangeInput.vue";
import RangeField from "./RangeField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(RangeField, {
		props,
		attrs
	});
}

describe("k-range-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-range-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a range k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "range"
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
			expect(wrapper.findComponent(RangeInput).props()).toMatchObject({
				id: "amount"
			});
		});
	});

	describe("max prop", () => {
		it("passes the maximum to the k-input", () => {
			const wrapper = mount({ max: 50 });
			expect(wrapper.findComponent(RangeInput).props()).toMatchObject({
				max: 50
			});
		});
	});

	describe("min prop", () => {
		it("passes the minimum to the k-input", () => {
			const wrapper = mount({ min: 5 });
			expect(wrapper.findComponent(RangeInput).props()).toMatchObject({
				min: 5
			});
		});
	});

	describe("tooltip prop", () => {
		it("passes the tooltip to the k-input", () => {
			const wrapper = mount({ tooltip: { after: "%" } });
			expect(wrapper.findComponent(RangeInput).props()).toMatchObject({
				tooltip: {
					after: "%"
				}
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: 40 });
			expect(wrapper.findComponent(Input).props()).toMatchObject({ value: 40 });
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
			wrapper.findComponent(Input).vm.$emit("input", 40);
			expect(wrapper.emitted("input")).toStrictEqual([[40]]);
		});
	});
});
