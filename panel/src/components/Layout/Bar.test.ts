import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Bar from "./Bar.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Bar, { props, attrs, slots });
}

describe("k-bar", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-bar");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("align prop", () => {
		it("defaults to start", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-align")).toBe("start");
		});

		it("reflects the prop as data-align attribute", () => {
			const wrapper = mount({ align: "center" });
			expect(wrapper.attributes("data-align")).toBe("center");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "<button>Foo</button>" });
			expect(wrapper.find("button").text()).toBe("Foo");
		});
	});
});
