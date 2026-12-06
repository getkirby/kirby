import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Button from "@/components/Navigation/Button.vue";
import ButtonGroup from "@/components/Navigation/ButtonGroup.vue";
import Field from "../Field.vue";
import CheckboxesInput from "../Input/CheckboxesInput.vue";
import CheckboxesField from "./CheckboxesField.vue";

const options = [{ text: "A", value: "a" }];

function mount(props = {}, attrs = {}) {
	return vueMount(CheckboxesField, {
		props: { options, ...props },
		attrs
	});
}

describe("k-checkboxes-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-checkboxes-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("batch prop", () => {
		it("renders no batch buttons by default", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(ButtonGroup).exists()).toBe(false);
		});

		it("renders no batch buttons when disabled", () => {
			const wrapper = mount({ batch: true, disabled: true });
			expect(wrapper.findComponent(ButtonGroup).exists()).toBe(false);
		});

		it("deselects all options", async () => {
			const wrapper = mount({ batch: true, value: ["a"] });
			const input = wrapper.findComponent(CheckboxesInput).vm;
			const deselectAll = vi.spyOn(input, "deselectAll");
			const selectAll = vi.spyOn(input, "selectAll");
			const [deselect] = wrapper.findAllComponents(Button);
			await deselect.trigger("click");
			expect(deselectAll).toHaveBeenCalledOnce();
			expect(selectAll).not.toHaveBeenCalled();
		});

		it("selects all options", async () => {
			const wrapper = mount({ batch: true });
			const input = wrapper.findComponent(CheckboxesInput).vm;
			const deselectAll = vi.spyOn(input, "deselectAll");
			const selectAll = vi.spyOn(input, "selectAll");
			const [, select] = wrapper.findAllComponents(Button);
			await select.trigger("click");
			expect(selectAll).toHaveBeenCalledOnce();
			expect(deselectAll).not.toHaveBeenCalled();
		});

		it("disables deselect all without a value", () => {
			const wrapper = mount({ batch: true });
			const [deselect, select] = wrapper.findAllComponents(Button);
			expect(deselect.props()).toMatchObject({
				disabled: true,
				icon: "deselect-all"
			});
			expect(select.props()).toMatchObject({
				disabled: false,
				icon: "select-all"
			});
		});

		it("disables select all when all options are selected", () => {
			const wrapper = mount({ batch: true, value: ["a"] });
			const [deselect, select] = wrapper.findAllComponents(Button);
			expect(deselect.props()).toMatchObject({
				disabled: false,
				icon: "deselect-all"
			});
			expect(select.props()).toMatchObject({
				disabled: true,
				icon: "select-all"
			});
		});

		it("counts values without option for select all", () => {
			const wrapper = mount({ batch: true, value: ["b"] });
			const [, select] = wrapper.findAllComponents(Button);
			expect(select.props()).toMatchObject({
				disabled: false,
				icon: "select-all"
			});
		});
	});

	describe("options prop", () => {
		it("passes the options to the input", () => {
			const wrapper = mount({ value: ["a"] });
			expect(wrapper.findComponent(CheckboxesInput).props()).toMatchObject({
				options
			});
		});

		it("adds an option for a value without option", () => {
			const wrapper = mount({ value: ["a", "b"] });
			expect(wrapper.findComponent(CheckboxesInput).props()).toMatchObject({
				options: [...options, { text: "[unknown]", value: "b" }]
			});
		});

		it("renders the input for a value without options", () => {
			const wrapper = mount({ options: [], value: ["b"] });
			expect(wrapper.findComponent(Empty).exists()).toBe(false);
			expect(wrapper.findComponent(CheckboxesInput).props()).toMatchObject({
				options: [{ text: "[unknown]", value: "b" }]
			});
		});

		it("renders an empty state without options", () => {
			const wrapper = mount({ options: [] });
			expect(wrapper.findComponent(Empty).exists()).toBe(true);
			expect(wrapper.findComponent(CheckboxesInput).exists()).toBe(false);
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the input", () => {
			const wrapper = mount();
			wrapper.findComponent(CheckboxesInput).vm.$emit("input", ["a"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["a"]]]);
		});
	});
});
