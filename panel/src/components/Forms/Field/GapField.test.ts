import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import GapField from "./GapField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(GapField, { props, attrs });
}

describe("k-gap-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-gap-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders no content", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Field).vm.$slots).toStrictEqual({});
		});
	});

	// props
	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "spacer" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				name: "spacer"
			});
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "gap" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				type: "gap"
			});
		});
	});
});
