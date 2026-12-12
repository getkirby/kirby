import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import ColorFrame from "@/components/Layout/Frame/ColorFrame.vue";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import Name from "../Input/ColornameInput.vue";
import Options from "../Input/ColoroptionsInput.vue";
import Picker from "../Input/ColorpickerInput.vue";
import ColorField from "./ColorField.vue";

const options = [
	{ text: "Red", value: "rgb(255, 0, 0)" },
	{ text: "Blue", value: "#0000ff" }
];

function mount(props = {}, attrs = {}) {
	return vueMount(ColorField, {
		props,
		attrs,
		global: {
			stubs: { "k-dropdown": true }
		}
	});
}

describe("k-color-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-color-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("disabled prop", () => {
		it("disables the picker toggle and hides the icon button", () => {
			const wrapper = mount({ disabled: true });
			const toggle = wrapper.find<HTMLButtonElement>(
				".k-color-field-picker-toggle"
			);
			expect(toggle.element.disabled).toBe(true);
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});
	});

	describe("icon prop", () => {
		it("defaults to pipette", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "pipette"
			});
		});

		it("sets the icon of the picker button", () => {
			const wrapper = mount({ icon: "palette" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "palette"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the input", () => {
			const wrapper = mount({ id: "color" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "color"
			});
		});
	});

	describe("mode prop", () => {
		it("renders a picker by default", () => {
			const wrapper = mount({ value: "#ff0000" });
			const toggle = wrapper.find(".k-color-field-picker-toggle");
			expect(toggle.findComponent(ColorFrame).props()).toMatchObject({
				color: "#ff0000"
			});
			expect(wrapper.findComponent(Picker).exists()).toBe(true);
			expect(wrapper.findComponent(Name).exists()).toBe(true);
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "color"
			});
		});

		it("leaves the arrow keys to the picker", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Dropdown).props()).toMatchObject({
				navigate: false
			});
		});

		it("renders an input with a preview", () => {
			const wrapper = mount({ mode: "input", value: "#ff0000" });
			expect(wrapper.findComponent(ColorFrame).props()).toMatchObject({
				color: "#ff0000"
			});
			expect(wrapper.find(".k-color-field-picker-toggle").exists()).toBe(false);
			expect(wrapper.findComponent(Picker).exists()).toBe(false);
			expect(wrapper.findComponent(Button).exists()).toBe(false);
			expect(wrapper.findComponent(Name).exists()).toBe(true);
		});

		it("renders the options", () => {
			const wrapper = mount({ mode: "options", options });
			expect(wrapper.findComponent(Options).props()).toMatchObject({
				options: [
					{ text: "Red", value: "#ff0000" },
					{ text: "Blue", value: "#0000ff" }
				]
			});
			expect(wrapper.findComponent(Input).exists()).toBe(false);
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-colorname-input", () => {
			const wrapper = mount({ value: "#ff0000" });
			expect(wrapper.findComponent(Name).props()).toMatchObject({
				value: "#ff0000"
			});
		});
	});

	// computed
	describe("convertedOptions computed", () => {
		it("converts the option values to the format", () => {
			const wrapper = mount({ format: "rgb", options });
			expect(wrapper.vm.convertedOptions).toStrictEqual([
				{ text: "Red", value: "rgb(255 0 0)" },
				{ text: "Blue", value: "rgb(0 0 255)" }
			]);
		});

		it("passes the converted options to the picker", () => {
			const wrapper = mount({ options });
			expect(wrapper.findComponent(Picker).props()).toMatchObject({
				options: wrapper.vm.convertedOptions
			});
		});
	});

	describe("currentOption computed", () => {
		it("shows the text of the option with the value", () => {
			const wrapper = mount({ options, value: "#ff0000" });
			expect(wrapper.vm.currentOption).toStrictEqual({
				text: "Red",
				value: "#ff0000"
			});
			expect(wrapper.findComponent(Input).find("span").text()).toBe("Red");
		});

		it("shows no text for a value without option", () => {
			const wrapper = mount({ options, value: "#00ff00" });
			expect(wrapper.vm.currentOption).toBeUndefined();
			expect(wrapper.findComponent(Input).vm.$slots.after).toBeUndefined();
		});
	});

	// methods
	describe("convert()", () => {
		it("converts a color to the format", () => {
			const wrapper = mount({ format: "hsl" });
			expect(wrapper.vm.convert("#ff0000")).toBe("hsl(0 100% 50%)");
		});

		it("drops the alpha value when turned off", () => {
			const wrapper = mount({ alpha: false });
			expect(wrapper.vm.convert("rgba(255, 0, 0, 0.5)")).toBe("#ff0000");
		});
	});

	// events
	describe("click event", () => {
		it("toggles the picker with the preview", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await wrapper.find(".k-color-field-picker-toggle").trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});

		it("toggles the picker with the icon button", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await wrapper.findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	describe("input event", () => {
		it.each([
			["k-colorname-input", Name, {}],
			["k-colorpicker-input", Picker, {}],
			["k-coloroptions-input", Options, { mode: "options" }]
		])("emits the value of the %s", (_, component, props) => {
			const wrapper = mount(props);
			wrapper.findComponent(component).vm.$emit("input", "#ff0000");
			expect(wrapper.emitted("input")).toStrictEqual([["#ff0000"]]);
		});
	});
});
