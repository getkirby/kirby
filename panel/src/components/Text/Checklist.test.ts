import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Checklist from "./Checklist.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Checklist, { props, attrs, slots });
}

describe("k-checklist", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "UL", "k-checklist");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("theme prop", () => {
		it("defaults to positive", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-theme")).toBe("positive");
		});

		it("renders value as attribute", () => {
			const wrapper = mount({ theme: "negative" });
			expect(wrapper.attributes("data-theme")).toBe("negative");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "<li>Foo</li>" });
			expect(wrapper.html())
				.toBe(`<ul class="k-checklist k-stack" data-theme="positive">
  <li>Foo</li>
</ul>`);
		});
	});
});
