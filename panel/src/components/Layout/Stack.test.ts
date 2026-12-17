import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Stack from "./Stack.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Stack, { props, attrs, slots });
}

describe("k-stack", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-stack");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("align prop", () => {
		it("is not set by default", () => {
			const wrapper = mount();
			expect(wrapper.element.style.alignItems).toBe("");
		});

		it("sets align-items inline style", () => {
			const wrapper = mount({ align: "center" });
			expect(wrapper.element.style.alignItems).toBe("center");
		});
	});

	describe("direction prop", () => {
		it("is not set by default", () => {
			const wrapper = mount();
			expect(wrapper.element.style.flexDirection).toBe("");
		});

		it("sets flex-direction inline style", () => {
			const wrapper = mount({ direction: "row" });
			expect(wrapper.element.style.flexDirection).toBe("row");
		});
	});

	describe("gap prop", () => {
		it("is not set by default", () => {
			const wrapper = mount();
			expect(wrapper.element.style.gap).toBe("");
		});

		it("sets gap inline style", () => {
			const wrapper = mount({ gap: "1rem" });
			expect(wrapper.element.style.gap).toBe("1rem");
		});
	});

	describe("justify prop", () => {
		it("is not set by default", () => {
			const wrapper = mount();
			expect(wrapper.element.style.justifyContent).toBe("");
		});

		it("sets justify-content inline style", () => {
			const wrapper = mount({ justify: "space-between" });
			expect(wrapper.element.style.justifyContent).toBe("space-between");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "<p>Hello</p>" });
			expect(wrapper.find("p").text()).toBe("Hello");
		});
	});
});
