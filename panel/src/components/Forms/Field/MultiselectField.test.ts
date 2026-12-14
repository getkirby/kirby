import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import MultiselectInput from "../Input/MultiselectInput.vue";
import MultiselectField from "./MultiselectField.vue";

const options = [{ text: "A", value: "a" }];

function mount(props = {}, attrs = {}) {
	return vueMount(MultiselectField, {
		props: { options, ...props },
		attrs
	});
}

describe("k-multiselect-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-multiselect-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("icon prop", () => {
		it("falls back to the checklist icon in the empty state", () => {
			const wrapper = mount({ accept: "options", options: [] });
			expect(wrapper.findComponent(Empty).props()).toMatchObject({
				icon: "checklist"
			});
		});
	});

	describe("options prop", () => {
		it("passes the options to the input", () => {
			const wrapper = mount({ value: ["a"] });
			expect(wrapper.findComponent(MultiselectInput).props()).toMatchObject({
				options
			});
		});

		it("adds an option for a value without option", () => {
			const wrapper = mount({ value: ["a", "b"] });
			expect(wrapper.findComponent(MultiselectInput).props()).toMatchObject({
				options: [...options, { text: "[unknown]", value: "b" }]
			});
		});

		it("renders an empty state without options when accepting only options", () => {
			const wrapper = mount({ accept: "options", options: [] });
			expect(wrapper.findComponent(Empty).exists()).toBe(true);
			expect(wrapper.findComponent(Input).exists()).toBe(false);
		});

		it("renders the input for a value without options when accepting only options", () => {
			const wrapper = mount({ accept: "options", options: [], value: ["b"] });
			expect(wrapper.findComponent(Empty).exists()).toBe(false);
			expect(wrapper.findComponent(MultiselectInput).props()).toMatchObject({
				options: [{ text: "[unknown]", value: "b" }]
			});
		});

		it("renders the input without options when accepting all", () => {
			const wrapper = mount({ accept: "all", options: [] });
			expect(wrapper.findComponent(Empty).exists()).toBe(false);
			expect(wrapper.findComponent(Input).exists()).toBe(true);
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", ["a"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["a"]]]);
		});
	});
});
