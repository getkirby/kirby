import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Input from "./Input.vue";
import TextareaInput from "./Input/TextareaInput.vue";
import TextInput from "./Input/TextInput.vue";

function mount(props = {}, attrs: Record<string, unknown> = {}, slots = {}) {
	return vueMount(Input, {
		props: { type: "text", ...props },
		attrs,
		slots,
		// focus only works on connected elements
		attachTo: document.body
	});
}

describe("k-input", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-input");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("keeps the class, style and data attributes off the input", () => {
			const wrapper = mount(
				{},
				{
					class: "my-class",
					"data-foo": "bar",
					style: "--foo: bar"
				}
			);
			const input = wrapper.findComponent(TextInput);
			expect(input.classes()).not.toContain("my-class");
			expect(input.attributes("style")).toBeUndefined();
			expect(input.find("[data-foo]").exists()).toBe(false);
		});
	});

	// events
	describe.each([
		["blur", "onBlur"],
		["focus", "onFocus"],
		["keydown", "onKeydown"]
	])("%s event", (event, listener) => {
		it("calls the listener once", async () => {
			const handler = vi.fn();
			const wrapper = mount({}, { [listener]: handler });
			await wrapper.find("input").trigger(event);
			expect(handler).toHaveBeenCalledOnce();
		});
	});

	describe("click event", () => {
		it("focuses the input on a click next to it", async () => {
			const wrapper = mount();
			await wrapper.find(".k-input-element").trigger("click");
			expect(document.activeElement).toBe(wrapper.find("input").element);
		});

		it("focuses the first input of the default slot", async () => {
			const wrapper = mount({}, {}, { default: "<textarea />" });
			await wrapper.find(".k-input-element").trigger("click");
			expect(document.activeElement).toBe(wrapper.find("textarea").element);
		});

		it("keeps the focus on the clicked input", async () => {
			const wrapper = mount(
				{},
				{},
				{ default: '<input class="a" /><input class="b" />' }
			);
			await wrapper.find(".b").trigger("click");
			expect(document.activeElement).toBe(wrapper.find(".b").element);
		});

		it("stops the click from bubbling up", async () => {
			const handler = vi.fn();
			const wrapper = mount();
			wrapper.element.addEventListener("click", handler);
			await wrapper.find(".k-input-element").trigger("click");
			expect(handler).not.toHaveBeenCalled();
		});
	});

	describe("input event", () => {
		it("emits the value of the inner input", async () => {
			const wrapper = mount();
			await wrapper.find("input").setValue("foo");
			expect(wrapper.emitted("input")).toStrictEqual([["foo"]]);
		});
	});

	describe("submit event", () => {
		it("emits the submit of the inner input", () => {
			const wrapper = mount({ type: "textarea" });
			wrapper.findComponent(TextareaInput).vm.$emit("submit", "foo");
			expect(wrapper.emitted("submit")).toStrictEqual([["foo"]]);
		});
	});
});
