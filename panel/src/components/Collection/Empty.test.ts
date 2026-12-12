import { describe, it, expect, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Box from "@/components/Layout/Box.vue";
import Empty from "./Empty.vue";

function mount(
	props: Record<string, unknown> = {},
	attrs: Record<string, unknown> = {},
	slots = {}
) {
	return vueMount(Empty, {
		props,
		attrs,
		slots
	});
}

describe("k-empty", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Box, "k-empty");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("icon prop", () => {
		it("passes to k-box as icon attribute", () => {
			const wrapper = mount({ icon: "image" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				icon: "image"
			});
		});

		it("passes false to k-box", () => {
			const warn = vi.spyOn(console, "warn");
			const wrapper = mount({ icon: false });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				icon: false
			});
			expect(warn).not.toHaveBeenCalled();
		});
	});

	describe("layout prop", () => {
		it("sets align to center in cards layout", () => {
			const wrapper = mount({ layout: "cards" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				align: "center"
			});
		});

		it("sets align to center in cardlets layout", () => {
			const wrapper = mount({ layout: "cardlets" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				align: "center"
			});
		});

		it("does not set align in list layout", () => {
			const wrapper = mount({ layout: "list" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				align: "start"
			});
		});

		it("sets a height in cards layout", () => {
			const wrapper = mount({ layout: "cards" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				height: expect.any(String)
			});
		});

		it("sets a height in cardlets layout", () => {
			const wrapper = mount({ layout: "cardlets" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				height: expect.any(String)
			});
		});

		it("does not set a height in list layout", () => {
			const wrapper = mount({ layout: "list" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				height: undefined
			});
		});
	});

	describe("text prop", () => {
		it("renders text content", () => {
			const wrapper = mount({ text: "No items yet" });
			expect(wrapper.text()).toBe("No items yet");
		});
	});

	// methods
	describe("attrs()", () => {
		it("always sets theme to empty", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				theme: "empty"
			});
		});

		it("sets button to true when onClick is provided", () => {
			const wrapper = mount({ onClick: () => {} });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				button: true
			});
		});

		it("sets button to true when onClick is added later", async () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				button: false
			});
			await wrapper.setProps({ onClick: () => {} });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				button: true
			});
		});

		it("sets button to false without onClick", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				button: false
			});
		});
	});

	// events
	describe("click event", () => {
		it("emits click when clicked", async () => {
			const wrapper = mount({ onClick: () => {} });
			await wrapper.trigger("click");
			expect(wrapper.emitted("click")).toBeTruthy();
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount(
				{},
				{},
				{ default: "<span>Custom empty message</span>" }
			);
			expect(wrapper.find("span").text()).toBe("Custom empty message");
		});

		it("prefers slot content over text prop", () => {
			const wrapper = mount(
				{ text: "fallback text" },
				{},
				{ default: "Slot content" }
			);
			expect(wrapper.text()).toBe("Slot content");
		});
	});
});
