import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import LineField from "./LineField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(LineField, { props, attrs });
}

describe("k-line-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-line-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a separator", () => {
			const wrapper = mount();
			expect(wrapper.find("hr").exists()).toBe(true);
		});
	});

	// props
	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "divider" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				name: "divider"
			});
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "line" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				type: "line"
			});
		});
	});
});
