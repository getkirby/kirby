import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import TogglesInput from "../Input/TogglesInput.vue";
import TogglesField from "./TogglesField.vue";

const options = [{ text: "A", value: "a" }];

function mount(props = {}, attrs = {}) {
	return vueMount(TogglesField, {
		props: { options, ...props },
		attrs
	});
}

describe("k-toggles-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-toggles-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("options prop", () => {
		it("passes the options to the input", () => {
			const wrapper = mount({ value: "a" });
			expect(wrapper.findComponent(TogglesInput).props()).toMatchObject({
				options
			});
		});

		it("adds an option for a value without option", () => {
			const wrapper = mount({ value: "b" });
			expect(wrapper.findComponent(TogglesInput).props()).toMatchObject({
				options: [...options, { text: "[unknown]", value: "b" }]
			});
		});

		it("renders the input for a value without options", () => {
			const wrapper = mount({ options: [], value: "b" });
			expect(wrapper.findComponent(Empty).exists()).toBe(false);
			expect(wrapper.findComponent(TogglesInput).props()).toMatchObject({
				options: [{ text: "[unknown]", value: "b" }]
			});
		});

		it("renders an empty state without options", () => {
			const wrapper = mount({ options: [] });
			expect(wrapper.findComponent(Empty).exists()).toBe(true);
			expect(wrapper.findComponent(Input).exists()).toBe(false);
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
