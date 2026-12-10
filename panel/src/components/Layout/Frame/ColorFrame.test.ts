import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import ColorFrame from "./ColorFrame.vue";
import Frame from "./Frame.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(ColorFrame, { props, attrs, slots });
}

describe("k-color-frame", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Frame, "k-color-frame");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("passes props to k-frame", () => {
			const wrapper = mount({ ratio: "16/9", theme: "positive" });
			expect(wrapper.findComponent(Frame).props()).toMatchObject({
				ratio: "16/9",
				theme: "positive"
			});
		});
	});

	// props
	describe("color prop", () => {
		it("sets the --color-frame-back CSS custom property", () => {
			const wrapper = mount({ color: "#efefef" });
			expect(wrapper.attributes("style")).toContain(
				"--color-frame-back: #efefef"
			);
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content as direct child of k-frame", () => {
			const slot = "<span>preview</span>";
			const wrapper = mount({}, {}, { default: slot });
			expect(wrapper.element.innerHTML).toBe(slot);
		});
	});
});
