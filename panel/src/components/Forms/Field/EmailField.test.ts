import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import EmailInput from "../Input/EmailInput.vue";
import EmailField from "./EmailField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(EmailField, {
		props,
		attrs
	});
}

describe("k-email-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-email-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders an email k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "email"
			});
		});
	});

	// props
	describe("icon prop", () => {
		it("defaults to email", () => {
			const wrapper = mount({ value: "mail@example.com" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "email"
			});
		});

		it("sets the icon of the button", () => {
			const wrapper = mount({ icon: "user", value: "mail@example.com" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "user"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "email" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "email"
			});
			expect(wrapper.findComponent(EmailInput).props()).toMatchObject({
				id: "email"
			});
		});
	});

	describe("link prop", () => {
		it("renders a button that opens the email", () => {
			const wrapper = mount({ value: "mail@example.com" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				link: "mailto:mail@example.com",
				target: "_blank",
				title: "open"
			});
		});

		it("renders no button without value", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("renders no button when turned off", () => {
			const wrapper = mount({ link: false, value: "mail@example.com" });
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("does not link the k-field label", () => {
			const wrapper = mount({ value: "mail@example.com" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				link: undefined
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "mail@example.com" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "mail@example.com"
			});
		});
	});

	// computed
	describe("mailto computed", () => {
		it("prefixes the value", () => {
			const wrapper = mount({ value: "mail@example.com" });
			expect(wrapper.vm.mailto).toBe("mailto:mail@example.com");
		});

		it("is null without value", () => {
			const wrapper = mount({ value: "" });
			expect(wrapper.vm.mailto).toBe(null);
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
			wrapper.findComponent(Input).vm.$emit("input", "mail@example.com");
			expect(wrapper.emitted("input")).toStrictEqual([["mail@example.com"]]);
		});
	});
});
