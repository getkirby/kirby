import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import ListInput from "../Input/ListInput.vue";
import ListField from "./ListField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(ListField, {
		props,
		attrs
	});
}

describe("k-list-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-list-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a list k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "list"
			});
		});

		it("shows no counter", () => {
			const wrapper = mount({ value: "<ul><li>A</li></ul>" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: false
			});
		});
	});

	// props
	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "list" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "list"
			});
			expect(wrapper.findComponent(ListInput).props()).toMatchObject({
				id: "list"
			});
		});
	});

	describe("nodes prop", () => {
		it("offers both lists by default", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(ListInput).props()).toMatchObject({
				nodes: ["bulletList", "orderedList"]
			});
		});

		it("passes the marks and nodes to the k-input", () => {
			const wrapper = mount({ marks: ["bold"], nodes: ["orderedList"] });
			expect(wrapper.findComponent(ListInput).props()).toMatchObject({
				marks: ["bold"],
				nodes: ["orderedList"]
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "<ul><li>A</li></ul>" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "<ul><li>A</li></ul>"
			});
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
			wrapper.findComponent(Input).vm.$emit("input", "<ul><li>A</li></ul>");
			expect(wrapper.emitted("input")).toStrictEqual([["<ul><li>A</li></ul>"]]);
		});
	});
});
