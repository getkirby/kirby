import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import SelectInput from "../Input/SelectInput.vue";
import SelectField from "./SelectField.vue";

const options = [{ text: "A", value: "a" }];

function mount(props = {}, attrs = {}) {
	return vueMount(SelectField, {
		props: { options, ...props },
		attrs
	});
}

describe("k-select-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-select-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("options prop", () => {
		it("passes the options to the input", () => {
			const wrapper = mount({ value: "a" });
			expect(wrapper.findComponent(SelectInput).props()).toMatchObject({
				options
			});
		});

		it("adds an option for a value without option", () => {
			const wrapper = mount({ value: "b" });
			expect(wrapper.findComponent(SelectInput).props()).toMatchObject({
				options: [...options, { text: "[unknown]", value: "b" }]
			});
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "a");
			expect(wrapper.emitted("input")).toStrictEqual([["a"]]);
		});
	});
});
