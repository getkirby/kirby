import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import TextInput from "../Input/TextInput.vue";
import TextField from "./TextField.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(TextField, {
		props,
		attrs,
		slots
	});
}

describe("k-text-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-text-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("counter prop", () => {
		it("passes the counter options to the k-field", () => {
			const wrapper = mount({ maxlength: 10, value: "abc" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: {
					count: 3,
					max: 10,
					min: undefined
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

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "title" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "title"
			});
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				id: "title"
			});
		});
	});

	describe("label prop", () => {
		it("passes the label to the k-field", () => {
			const wrapper = mount({ label: "Title" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				label: "Title"
			});
		});
	});

	describe("placeholder prop", () => {
		it("passes the placeholder to the k-input", () => {
			const wrapper = mount({ placeholder: "Title …" });
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				placeholder: "Title …"
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "abc" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "abc"
			});
		});
	});

	// computed
	describe("inputType computed", () => {
		it("uses the text input by default", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "text"
			});
		});

		it("uses the input of a registered type", () => {
			const wrapper = mount({ type: "email" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "email"
			});
		});

		it("falls back to the text input for an unknown type", () => {
			const wrapper = mount({ type: "unknown" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "text"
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

	describe("select()", () => {
		it("selects the value of the k-input", () => {
			const wrapper = mount();
			const select = vi.spyOn(wrapper.findComponent(Input).vm, "select");
			wrapper.vm.select();
			expect(select).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the k-input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "abc");
			expect(wrapper.emitted("input")).toStrictEqual([["abc"]]);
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
