import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import Input from "../Input.vue";
import WriterInput from "../Input/WriterInput.vue";
import WriterField from "./WriterField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(WriterField, {
		props,
		attrs
	});
}

describe("k-writer-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-writer-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a writer k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "writer"
			});
		});
	});

	// props
	describe("after prop", () => {
		it("passes the text after to the k-input", () => {
			const wrapper = mount({ after: "after", before: "before", icon: "text" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				after: "after",
				before: "before",
				icon: "text"
			});
		});
	});

	describe("counter prop", () => {
		it("counts the characters of the text", () => {
			const wrapper = mount({
				maxlength: 100,
				value: "<p>a &amp; <b>b</b></p>"
			});
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				counter: {
					count: 5,
					max: 100,
					min: undefined
				}
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "text" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "text"
			});
			expect(wrapper.findComponent(WriterInput).props()).toMatchObject({
				id: "text"
			});
		});
	});

	describe("marks prop", () => {
		it("passes the editor options to the k-input", () => {
			const wrapper = mount({ inline: true, marks: ["bold"], nodes: false });
			expect(wrapper.findComponent(WriterInput).props()).toMatchObject({
				inline: true,
				marks: ["bold"],
				nodes: false
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "<p>Hello</p>" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "<p>Hello</p>"
			});
		});
	});

	// computed
	describe("counterValue computed", () => {
		it("is the plain text of the value", () => {
			const wrapper = mount({ value: "<p>a &amp; <b>b</b></p>" });
			expect(wrapper.vm.counterValue).toBe("a & b");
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
			wrapper.findComponent(Input).vm.$emit("input", "<p>Hello</p>");
			expect(wrapper.emitted("input")).toStrictEqual([["<p>Hello</p>"]]);
		});
	});
});
