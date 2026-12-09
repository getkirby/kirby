import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import GapField from "./GapField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(GapField, { props, attrs });
}

describe("k-gap-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "K-FIELD", "k-gap-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders no content", () => {
			const wrapper = mount();
			expect(wrapper.element.childNodes).toHaveLength(0);
		});
	});

	// props
	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "spacer" });
			expect(wrapper.attributes("name")).toBe("spacer");
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "gap" });
			expect(wrapper.attributes("type")).toBe("gap");
		});
	});
});
