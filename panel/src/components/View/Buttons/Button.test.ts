import { describe, it, expect, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import ViewButton from "./Button.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(ViewButton, {
		props,
		attrs,
		global: { stubs: { "k-dropdown": true } }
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
			const wrapper = mount({ options: [{ text: "Option A" }] });
			expect(wrapper.findComponent(Dropdown).exists()).toBe(true);
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				dropdown: true
			});
		});

		it("renders no dropdown without options", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Dropdown).exists()).toBe(false);
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				dropdown: false
			});
		});

		it("passes an options array on as-is", () => {
			const openAsync = vi.spyOn(window.panel.dropdown, "openAsync");
			const options = [{ text: "Option A" }];
			const wrapper = mount({ options });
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
			const wrapper = mount({ options: "pages/test/buttons/open" });
			expect(openAsync).toHaveBeenCalledWith("pages/test/buttons/open");
			expect(wrapper.findComponent(Dropdown).props("options")).toBe(loader);
		});
	});

	// events
	describe("action event", () => {
		it("forwards the dropdown action", () => {
			const wrapper = mount({ options: [{ text: "Option A" }] });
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
			const wrapper = mount({ options: [{ text: "Option A" }] });
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await wrapper.findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalled();
			expect(wrapper.emitted("click")).toBeUndefined();
		});
	});

	describe("success event", () => {
		it("passes on the success event of the button", async () => {
			const wrapper = mount({ request: () => "done" });
			await wrapper.findComponent(Button).trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toStrictEqual([["done"]]);
		});
	});
});
