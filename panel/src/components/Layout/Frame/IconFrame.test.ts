import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Icon from "@/components/Misc/Icon.vue";
import Frame from "./Frame.vue";
import IconFrame from "./IconFrame.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(IconFrame, { props, attrs });
}

describe("k-icon-frame", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Frame, "k-icon-frame");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("passes props to k-frame", () => {
			const wrapper = mount({ ratio: "16/9", theme: "positive" });
			expect(wrapper.findComponent(Frame).props()).toMatchObject({
				element: "figure",
				ratio: "16/9",
				theme: "positive"
			});
		});
	});

	// props
	describe("alt prop", () => {
		it("passes to k-icon", () => {
			const wrapper = mount({ icon: "edit", alt: "Edit item" });
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				alt: "Edit item"
			});
		});
	});

	describe("color prop", () => {
		it("passes to k-icon", () => {
			const wrapper = mount({ icon: "edit", color: "red" });
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				color: "red"
			});
		});
	});

	describe("icon prop", () => {
		it("passes as type to k-icon", () => {
			const wrapper = mount({ icon: "edit" });
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "edit"
			});
		});
	});
});
