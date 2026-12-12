import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import TagsInput from "../Input/TagsInput.vue";
import TagsField from "./TagsField.vue";

const options = [{ text: "Alpha", value: "a" }];

function mount(props = {}, attrs = {}) {
	return vueMount(TagsField, {
		props,
		attrs
	});
}

describe("k-tags-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-tags-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a tags k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "tags"
			});
		});
	});

	// props
	describe("accept prop", () => {
		it("passes accept and options to the k-input", () => {
			const wrapper = mount({ accept: "options", options });
			expect(wrapper.findComponent(TagsInput).props()).toMatchObject({
				accept: "options",
				options
			});
		});
	});

	describe("counter prop", () => {
		it("counts the tags", () => {
			const wrapper = mount({ max: 3, value: ["a", "b"] });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: {
					count: 2,
					max: 3,
					min: undefined
				}
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "tags" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "tags"
			});
			expect(wrapper.findComponent(TagsInput).props()).toMatchObject({
				id: "tags"
			});
		});
	});

	describe("icon prop", () => {
		it("falls back to the tag icon in the empty state", () => {
			const wrapper = mount({ accept: "options" });
			expect(wrapper.findComponent(Empty).props()).toMatchObject({
				icon: "tag"
			});
		});
	});

	describe("options prop", () => {
		it("keeps a value without option as custom tag when accepting all", () => {
			const wrapper = mount({ accept: "all", options, value: ["a", "b"] });
			expect(wrapper.findComponent(TagsInput).props()).toMatchObject({
				options
			});
		});

		it("adds an option for a value without option when accepting only options", () => {
			const wrapper = mount({ accept: "options", options, value: ["a", "b"] });
			expect(wrapper.findComponent(TagsInput).props()).toMatchObject({
				options: [...options, { text: "[unknown]", value: "b" }]
			});
		});

		it("renders the input for a value without options when accepting only options", () => {
			const wrapper = mount({ accept: "options", options: [], value: ["b"] });
			expect(wrapper.findComponent(Empty).exists()).toBe(false);
			expect(wrapper.findComponent(TagsInput).props()).toMatchObject({
				options: [{ text: "[unknown]", value: "b" }]
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: ["a"] });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: ["a"]
			});
		});
	});

	// computed
	describe("hasNoOptions computed", () => {
		it("shows an empty state for options only without options", () => {
			const wrapper = mount({ accept: "options", icon: "tag" });
			expect(wrapper.findComponent(Empty).props()).toMatchObject({
				icon: "tag",
				text: "options.none"
			});
			expect(wrapper.findComponent(Input).exists()).toBe(false);
		});

		it("renders the input for custom tags without options", () => {
			const wrapper = mount();
			expect(wrapper.vm.hasNoOptions).toBe(false);
			expect(wrapper.findComponent(Empty).exists()).toBe(false);
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the k-input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(Input).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the k-input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", ["a"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["a"]]]);
		});
	});
});
