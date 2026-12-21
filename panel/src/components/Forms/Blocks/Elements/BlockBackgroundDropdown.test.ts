import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import ColorFrame from "@/components/Layout/Frame/ColorFrame.vue";
import Button from "@/components/Navigation/Button.vue";
import BlockBackgroundDropdown from "./BlockBackgroundDropdown.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(BlockBackgroundDropdown, {
		props: { value: "var(--pattern)", ...props },
		attrs,
		global: { stubs: { "k-dropdown": true } }
	});
}

describe("k-block-background-dropdown", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-block-background-dropdown");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders a small dropdown button", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				dropdown: true,
				size: "xs",
				title: "field.blocks.figure.back",
				variant: "filled"
			});
		});

		it("offers the backgrounds", () => {
			const wrapper = mount();
			const dropdown = wrapper.findComponent(Dropdown);
			expect(dropdown.props("alignX")).toBe("end");
			expect(dropdown.props("options")).toStrictEqual([
				{
					click: "var(--block-color-back)",
					text: "field.blocks.figure.back.plain"
				},
				{
					click: "var(--pattern-light)",
					text: "field.blocks.figure.back.pattern.light"
				},
				{
					click: "var(--pattern)",
					text: "field.blocks.figure.back.pattern.dark"
				}
			]);
		});

		it("toggles the dropdown on click", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await wrapper.findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	// props
	describe("value prop", () => {
		it("shows the background", () => {
			const frame = mount().findComponent(ColorFrame);
			expect(frame.props()).toMatchObject({
				color: "var(--pattern)",
				ratio: "1/1"
			});
		});

		it("shows transparent as the plain background", () => {
			const wrapper = mount({ value: "transparent" });
			expect(wrapper.findComponent(ColorFrame).props()).toMatchObject({
				color: "var(--block-color-back)"
			});
		});
	});

	// events
	describe("input event", () => {
		it("emits the selected background", () => {
			const wrapper = mount();
			wrapper
				.findComponent(Dropdown)
				.vm.$emit("action", "var(--pattern-light)");
			expect(wrapper.emitted("input")).toStrictEqual([
				["var(--pattern-light)"]
			]);
		});
	});
});
