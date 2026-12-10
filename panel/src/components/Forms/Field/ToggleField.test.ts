import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import ToggleInput from "../Input/ToggleInput.vue";
import ToggleField from "./ToggleField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(ToggleField, {
		props,
		attrs
	});
}

describe("k-toggle-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-toggle-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a k-toggle-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(ToggleInput).exists()).toBe(true);
		});
	});

	// props
	describe("disabled prop", () => {
		it("passes the disabled state to the k-toggle-input", () => {
			const wrapper = mount({ disabled: true });
			expect(wrapper.findComponent(ToggleInput).props()).toMatchObject({
				disabled: true
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-toggle-input", () => {
			const wrapper = mount({ id: "visible" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "visible"
			});
			expect(wrapper.findComponent(ToggleInput).props()).toMatchObject({
				id: "visible"
			});
		});
	});

	describe("text prop", () => {
		it("passes the text to the k-toggle-input", () => {
			const wrapper = mount({ text: ["Hidden", "Visible"] });
			expect(wrapper.findComponent(ToggleInput).props()).toMatchObject({
				text: ["Hidden", "Visible"]
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-toggle-input", () => {
			const wrapper = mount({ value: true });
			expect(wrapper.findComponent(ToggleInput).props()).toMatchObject({
				value: true
			});
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the k-toggle-input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(ToggleInput).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the k-toggle-input", () => {
			const wrapper = mount();
			wrapper.findComponent(ToggleInput).vm.$emit("input", true);
			expect(wrapper.emitted("input")).toStrictEqual([[true]]);
		});
	});
});
