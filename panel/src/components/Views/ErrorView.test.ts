import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Box from "@/components/Layout/Box.vue";
import Header from "@/components/Layout/Header.vue";
import Inside from "@/components/View/Inside.vue";
import Outside from "@/components/View/Outside.vue";
import ErrorView from "./ErrorView.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(ErrorView, {
		props: { error: "Not found", layout: "inside", ...props },
		attrs,
		global: {
			// the real inside layout needs the whole Panel
			renderStubDefaultSlot: true,
			stubs: { "k-panel-inside": true }
		}
	});
}

describe("k-error-view", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Inside, "k-error-view");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("error prop", () => {
		it("shows the error in a negative box", () => {
			const box = mount().findComponent(Box);
			expect(box.props()).toMatchObject({
				icon: "alert",
				theme: "negative"
			});
			expect(box.text()).toBe("Not found");
		});
	});

	describe("layout prop", () => {
		it("shows a header inside the Panel", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Header).text()).toBe("error");
		});

		it("shows only the error outside the Panel", () => {
			const wrapper = mount({ layout: "outside" });
			expect(wrapper.findComponent(Outside).element).toBe(wrapper.element);
			expect(wrapper.findComponent(Header).exists()).toBe(false);
			expect(wrapper.find(":scope > div").findComponent(Box).text()).toBe(
				"Not found"
			);
		});
	});
});
