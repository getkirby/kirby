import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import TelInput from "../Input/TelInput.vue";
import TelField from "./TelField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(TelField, {
		props,
		attrs
	});
}

describe("k-tel-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-tel-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a tel k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "tel"
			});
		});
	});

	// props
	describe("icon prop", () => {
		it("defaults to phone", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "phone"
			});
		});

		it("passes the icon to the k-input", () => {
			const wrapper = mount({ icon: "mobile" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "mobile"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "phone" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "phone"
			});
			expect(wrapper.findComponent(TelInput).props()).toMatchObject({
				id: "phone"
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "+49 30 1234567" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "+49 30 1234567"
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
			wrapper.findComponent(Input).vm.$emit("input", "+49 30 1234567");
			expect(wrapper.emitted("input")).toStrictEqual([["+49 30 1234567"]]);
		});
	});
});
