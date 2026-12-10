import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import SortHandle from "./SortHandle.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(SortHandle, {
		props,
		attrs
	});
}

describe("k-sort-handle", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Button, "k-sort-handle");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("is not hidden from assistive technology", () => {
			const wrapper = mount();
			expect(wrapper.attributes("aria-hidden")).toBeUndefined();
		});

		it("uses the sort icon", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "sort"
			});
		});

		it("uses sort.drag as title", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				title: "sort.drag"
			});
		});
	});
});
