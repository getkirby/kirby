import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import ButtonGroup from "@/components/Navigation/ButtonGroup.vue";
import Field from "../Field.vue";
import Layouts from "../Layouts/Layouts.vue";
import LayoutField from "./LayoutField.vue";

const fieldsets = { text: { name: "Text", type: "text" } };
const layouts = [{ columns: [], id: "a" }];

function mount(props = {}, attrs = {}) {
	return vueMount(LayoutField, {
		props: { fieldsets, value: layouts, ...props },
		attrs,
		global: {
			stubs: { "k-dropdown": true, "k-layouts": true }
		}
	});
}

describe("k-layout-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-layout-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("autofocus prop", () => {
		it("focuses the add button", () => {
			const wrapper = mount({ autofocus: true });
			const [add] = wrapper
				.findComponent(ButtonGroup)
				.findAllComponents(Button);
			expect(add.props()).toMatchObject({ autofocus: true });
		});
	});

	describe("disabled prop", () => {
		it("hides the add buttons and options", () => {
			const wrapper = mount({ disabled: true });
			expect(wrapper.findAllComponents(Button)).toHaveLength(0);
		});
	});

	describe("fieldsets prop", () => {
		it("offers to add layouts with fieldsets", () => {
			const wrapper = mount();
			expect(
				wrapper.findComponent(ButtonGroup).findAllComponents(Button)
			).toHaveLength(2);
			expect(wrapper.find("footer").exists()).toBe(true);
		});

		it("offers nothing without fieldsets", () => {
			const wrapper = mount({ fieldsets: {} });
			expect(wrapper.findAllComponents(Button)).toHaveLength(0);
		});
	});

	describe("max prop", () => {
		it("passes the limits to the k-validator", () => {
			const wrapper = mount({ max: 3, min: 1, required: true });
			expect(wrapper.find("k-validator").attributes()).toMatchObject({
				count: "1",
				max: "3",
				min: "1",
				required: "true"
			});
		});
	});

	describe("value prop", () => {
		it("passes the layouts to the k-layouts", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Layouts).props()).toMatchObject({
				value: layouts
			});
		});
	});

	// computed
	describe("options computed", () => {
		it("offers to copy, paste and delete all", () => {
			const wrapper = mount();
			const icons = wrapper.vm.options.map(
				(option: string | { icon: string }) =>
					typeof option === "string" ? option : option.icon
			);
			expect(icons).toStrictEqual(["template", "download", "-", "trash"]);
		});

		it("disables copying and deleting without layouts", () => {
			const wrapper = mount({ value: [] });
			expect(wrapper.vm.options[0]).toMatchObject({ disabled: true });
			expect(wrapper.vm.options[3]).toMatchObject({ disabled: true });
		});

		it("runs the option on the k-layouts", () => {
			const wrapper = mount();
			const vm = wrapper.findComponent(Layouts).vm;
			const copy = vi.spyOn(vm, "copy");
			const pasteboard = vi.spyOn(vm, "pasteboard");
			const removeAll = vi.spyOn(vm, "removeAll");
			for (const option of wrapper.vm.options) {
				if (typeof option !== "string") {
					option.click();
				}
			}
			expect(copy).toHaveBeenCalledOnce();
			expect(pasteboard).toHaveBeenCalledOnce();
			expect(removeAll).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("click event", () => {
		it("adds a layout at the start with the header button", async () => {
			const wrapper = mount();
			const select = vi.spyOn(wrapper.findComponent(Layouts).vm, "select");
			const [add] = wrapper
				.findComponent(ButtonGroup)
				.findAllComponents(Button);
			await add.trigger("click");
			expect(select).toHaveBeenCalledWith(0);
		});

		it("adds a layout at the end with the footer button", async () => {
			const wrapper = mount();
			const select = vi.spyOn(wrapper.findComponent(Layouts).vm, "select");
			await wrapper.find("footer").findComponent(Button).trigger("click");
			expect(select).toHaveBeenCalledWith(1);
		});

		it("toggles the options", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			const [, dots] = wrapper
				.findComponent(ButtonGroup)
				.findAllComponents(Button);
			await dots.trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	describe("input event", () => {
		it("emits the layouts of the k-layouts", () => {
			const wrapper = mount();
			wrapper.findComponent(Layouts).vm.$emit("input", []);
			expect(wrapper.emitted("input")).toStrictEqual([[[]]]);
		});
	});
});
