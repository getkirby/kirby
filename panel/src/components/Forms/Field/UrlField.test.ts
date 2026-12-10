import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import UrlInput from "../Input/UrlInput.vue";
import UrlField from "./UrlField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(UrlField, {
		props,
		attrs
	});
}

describe("k-url-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-url-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a url k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "url"
			});
		});
	});

	// props
	describe("icon prop", () => {
		it("defaults to url", () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "url"
			});
		});

		it("sets the icon of the button", () => {
			const wrapper = mount({ icon: "globe", value: "https://getkirby.com" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "globe"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "website" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "website"
			});
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				id: "website"
			});
		});
	});

	describe("link prop", () => {
		it("renders a button that opens the URL", () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				link: "https://getkirby.com",
				target: "_blank",
				title: "open"
			});
		});

		it("renders no button for an invalid URL", () => {
			const wrapper = mount({ value: "https://getkirby" });
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("renders no button when turned off", () => {
			const wrapper = mount({ link: false, value: "https://getkirby.com" });
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("does not link the k-field label", () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				link: undefined
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "https://getkirby.com"
			});
		});
	});

	// computed
	describe("isValidUrl computed", () => {
		it("accepts a valid URL", () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			expect(wrapper.vm.isValidUrl).toBe(true);
		});

		it("rejects a URL that fails the strict check", () => {
			const wrapper = mount({ value: "https://getkirby" });
			expect(wrapper.vm.isValidUrl).toBe(false);
		});

		it("rejects an empty value", () => {
			const wrapper = mount({ value: "" });
			expect(wrapper.vm.isValidUrl).toBe(false);
		});

		it("rejects a missing value", () => {
			const wrapper = mount();
			expect(wrapper.vm.isValidUrl).toBe(false);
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
			wrapper.findComponent(Input).vm.$emit("input", "https://getkirby.com");
			expect(wrapper.emitted("input")).toStrictEqual([
				["https://getkirby.com"]
			]);
		});
	});
});
