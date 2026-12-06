import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/PicklistDropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import Tags from "@/components/Navigation/Tags.vue";
import MultiselectInput from "./MultiselectInput.vue";

const options = [
	{ text: "A", value: "a" },
	{ text: "B", value: "b" }
];

function mount(props = {}, attrs = {}) {
	return vueMount(MultiselectInput, {
		props: { options, ...props },
		attrs,
		global: { stubs: { "k-picklist-dropdown": true } }
	});
}

describe("k-multiselect-input", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-multiselect-input");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders removable k-tags", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Tags).props()).toMatchObject({
				removable: true
			});
		});
	});

	// props
	describe("autofocus prop", () => {
		it("passes autofocus to the toggle", () => {
			const wrapper = mount({ autofocus: true });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				autofocus: true
			});
		});
	});

	describe("disabled prop", () => {
		it("disables the toggle", () => {
			const wrapper = mount({ disabled: true });
			expect(wrapper.attributes("data-disabled")).toBe("true");
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				disabled: true
			});
		});
	});

	describe("id prop", () => {
		it("sets the id of the toggle", () => {
			const wrapper = mount({ id: "letters" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				id: "letters"
			});
		});
	});

	describe("max prop", () => {
		it("hides the toggle once the maximum is reached", () => {
			const wrapper = mount({ max: 2, value: ["a", "b"] });
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("shows the toggle below the maximum", () => {
			const wrapper = mount({ max: 2, value: ["a"] });
			expect(wrapper.findComponent(Button).exists()).toBe(true);
		});

		it("passes the maximum to the k-input-validator", () => {
			const wrapper = mount({ max: 2 });
			expect(wrapper.find("k-input-validator").attributes("max")).toBe("2");
		});
	});

	describe("min prop", () => {
		it("passes the minimum to the k-input-validator", () => {
			const wrapper = mount({ min: 1 });
			expect(wrapper.find("k-input-validator").attributes("min")).toBe("1");
		});
	});

	describe("options prop", () => {
		it("passes the options to the k-picklist-dropdown", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Dropdown).props()).toMatchObject({
				options
			});
		});
	});

	describe("required prop", () => {
		it("passes the required state to the k-input-validator", () => {
			const wrapper = mount({ required: true });
			expect(wrapper.find("k-input-validator").attributes("required")).toBe(
				"true"
			);
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-tags and k-picklist-dropdown", () => {
			const wrapper = mount({ value: ["a"] });
			expect(wrapper.findComponent(Tags).props()).toMatchObject({
				value: ["a"]
			});
			expect(wrapper.findComponent(Dropdown).props()).toMatchObject({
				value: ["a"]
			});
		});

		it("passes the value to the k-input-validator", () => {
			const wrapper = mount({ value: ["a"] });
			expect(wrapper.find("k-input-validator").attributes("value")).toBe(
				'["a"]'
			);
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the toggle", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(Button).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});

		it("does nothing once the maximum is reached", () => {
			const wrapper = mount({ max: 1, value: ["a"] });
			expect(() => wrapper.vm.focus()).not.toThrow();
		});
	});

	describe("open()", () => {
		it("opens the k-picklist-dropdown at the input", () => {
			const wrapper = mount();
			const open = vi.spyOn(wrapper.findComponent(Dropdown).vm, "open");
			wrapper.vm.open();
			expect(open).toHaveBeenCalledWith(wrapper.element);
		});
	});

	// events
	describe("click event", () => {
		it("opens the k-picklist-dropdown on a click on the k-tags", async () => {
			const wrapper = mount();
			const open = vi.spyOn(wrapper.findComponent(Dropdown).vm, "open");
			await wrapper.findComponent(Tags).trigger("click");
			expect(open).toHaveBeenCalledOnce();
		});
	});

	describe("focus event", () => {
		it("opens the k-picklist-dropdown when the toggle is focused", async () => {
			const wrapper = mount();
			const open = vi.spyOn(wrapper.findComponent(Dropdown).vm, "open");
			await wrapper.findComponent(Button).trigger("focus");
			expect(open).toHaveBeenCalledOnce();
		});
	});

	describe("input event", () => {
		it("emits the value of the k-tags", () => {
			const wrapper = mount({ value: ["a", "b"] });
			wrapper.findComponent(Tags).vm.$emit("input", ["b"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["b"]]]);
		});

		it("emits the value of the k-picklist-dropdown", () => {
			const wrapper = mount({ value: ["a"] });
			wrapper.findComponent(Dropdown).vm.$emit("input", ["a", "b"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["a", "b"]]]);
		});
	});

	describe("keydown event", () => {
		it("moves to the last tag on delete in the toggle", async () => {
			const wrapper = mount({ value: ["a"] });
			const focus = vi.spyOn(wrapper.findComponent(Tags).vm, "focus");
			await wrapper.findComponent(Button).trigger("keydown", { key: "Delete" });
			expect(focus).toHaveBeenCalledWith("prev");
		});
	});
});
