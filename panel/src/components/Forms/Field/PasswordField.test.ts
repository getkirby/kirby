import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import PasswordInput from "../Input/PasswordInput.vue";
import PasswordField from "./PasswordField.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(PasswordField, {
		props,
		attrs,
		slots
	});
}

describe("k-password-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-password-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a password k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "password"
			});
		});
	});

	// props
	describe("counter prop", () => {
		it("passes the counter options with the minimum to the k-field", () => {
			const wrapper = mount({ value: "abc" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: {
					count: 3,
					max: undefined,
					min: 8
				}
			});
		});

		it("passes no counter when hidden", () => {
			const wrapper = mount({ counter: false, value: "abc" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: false
			});
		});
	});

	describe("icon prop", () => {
		it("defaults to key", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "key"
			});
		});

		it("passes the icon to the k-input", () => {
			const wrapper = mount({ icon: "lock" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "lock"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "password" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "password"
			});
			expect(wrapper.findComponent(PasswordInput).props()).toMatchObject({
				id: "password"
			});
		});
	});

	describe("minlength prop", () => {
		it("defaults to 8", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(PasswordInput).props()).toMatchObject({
				minlength: 8
			});
		});

		it("passes the minimum length to the k-input", () => {
			const wrapper = mount({ minlength: 12 });
			expect(wrapper.findComponent(PasswordInput).props()).toMatchObject({
				minlength: 12
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "topsecret" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "topsecret"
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
			wrapper.findComponent(Input).vm.$emit("input", "topsecret");
			expect(wrapper.emitted("input")).toStrictEqual([["topsecret"]]);
		});
	});

	// slots
	describe("options slot", () => {
		it("passes the options to the k-field", () => {
			const wrapper = mount({}, {}, { options: "<button>Options</button>" });
			expect(wrapper.findComponent(Field).find("button").text()).toBe(
				"Options"
			);
		});

		it("passes no empty options slot to the k-field", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Field).vm.$slots.options).toBeUndefined();
		});
	});
});
