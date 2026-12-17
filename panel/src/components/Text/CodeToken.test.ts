import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import CodeToken from "./CodeToken.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(CodeToken, { props, attrs, slots });
}

describe("k-code-token", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "CODE");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("type prop", () => {
		it("defaults to true", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-type")).toBe("true");
		});

		it("renders value as lowercased attribute", () => {
			const wrapper = mount({ type: "String" });
			expect(wrapper.attributes("data-type")).toBe("string");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "hello" });
			expect(wrapper.text()).toBe("hello");
		});
	});
});
