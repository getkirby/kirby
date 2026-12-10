import { describe, it, expect, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import ViewButton from "./Button.vue";

const Dropdown = {
	props: ["options"],
	emits: ["action"],
	render: () => null
};

function mount(props = {}, attrs = {}, stubs = {}) {
	return vueMount(ViewButton, {
		props,
		attrs,
		global: { stubs }
	});
}

describe("k-view-button", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-view-button");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("options prop", () => {
		it("renders a dropdown for an options array", () => {
			const wrapper = mount(
				{ options: [{ text: "Option A" }] },
				{},
				{ "k-dropdown": Dropdown }
			);
			expect(wrapper.findComponent(Dropdown).exists()).toBe(true);
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				dropdown: true
			});
		});

		it("renders no dropdown without options", () => {
			const wrapper = mount({}, {}, { "k-dropdown": Dropdown });
			expect(wrapper.findComponent(Dropdown).exists()).toBe(false);
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				dropdown: false
			});
		});

		it("passes an options array on as-is", () => {
			const openAsync = vi.spyOn(window.panel.dropdown, "openAsync");
			const options = [{ text: "Option A" }];
			const wrapper = mount({ options }, {}, { "k-dropdown": Dropdown });
			expect(wrapper.findComponent(Dropdown).props("options")).toStrictEqual(
				options
			);
			expect(openAsync).not.toHaveBeenCalled();
		});

		it("loads string options via $dropdown", () => {
			const loader = vi.fn();
			const openAsync = vi
				.spyOn(window.panel.dropdown, "openAsync")
				.mockReturnValue(loader as never);
			const wrapper = mount(
				{ options: "pages/test/buttons/open" },
				{},
				{ "k-dropdown": Dropdown }
			);
			expect(openAsync).toHaveBeenCalledWith("pages/test/buttons/open");
			expect(wrapper.findComponent(Dropdown).props("options")).toBe(loader);
		});
	});

	// events
	describe("action event", () => {
		it("forwards the dropdown action", () => {
			const wrapper = mount(
				{ options: [{ text: "Option A" }] },
				{},
				{ "k-dropdown": Dropdown }
			);
			wrapper.findComponent(Dropdown).vm.$emit("action", "edit");
			expect(wrapper.emitted("action")).toStrictEqual([["edit"]]);
		});
	});

	describe("click event", () => {
		it("emits click without dropdown", async () => {
			const wrapper = mount();
			await wrapper.findComponent(Button).trigger("click");
			expect(wrapper.emitted("click")).toHaveLength(1);
		});

		it("toggles the dropdown instead", async () => {
			const toggle = vi.fn();
			const wrapper = mount(
				{ options: [{ text: "Option A" }] },
				{},
				{ "k-dropdown": { template: "<div />", methods: { toggle } } }
			);
			await wrapper.findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalled();
			expect(wrapper.emitted("click")).toBeUndefined();
		});
	});
});
