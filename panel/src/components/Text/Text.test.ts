import { beforeEach, describe, it, expect, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Text from "./Text.vue";
import html from "@/panel/html";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Text, { props, attrs, slots });
}

describe("k-text", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-text");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("align prop", () => {
		it("renders value as attribute", () => {
			const wrapper = mount({ align: "center" });
			expect(wrapper.attributes("data-align")).toBe("center");
		});
	});

	describe("html prop", () => {
		beforeEach(() => {
			vi.spyOn(window.panel, "deprecated").mockImplementation(() => {});
		});

		it("renders html content", () => {
			const wrapper = mount({ html: "<b>Hello</b>" });
			expect(wrapper.html()).toContain("<b>Hello</b>");
		});

		it("does not render slot when html is provided", () => {
			const wrapper = mount(
				{ html: "<b>Hello</b>" },
				{},
				{ default: "Slot content" }
			);
			expect(wrapper.text()).not.toContain("Slot content");
		});

		it("warns that the prop is deprecated", () => {
			mount({ html: "<b>Hello</b>" });
			expect(window.panel.deprecated).toHaveBeenCalledWith(
				expect.stringContaining("`html` prop has been deprecated")
			);
		});
	});

	describe("size prop", () => {
		it("renders value as attribute", () => {
			const wrapper = mount({ size: "large" });
			expect(wrapper.attributes("data-size")).toBe("large");
		});
	});

	describe("text prop", () => {
		it("escapes a plain string", () => {
			const wrapper = mount({ text: "<b>Hello</b>" });
			expect(wrapper.html()).toContain("&lt;b&gt;Hello&lt;/b&gt;");
		});

		it("renders trusted HTML as-is", () => {
			const wrapper = mount({ text: html("<b>Hello</b>") });
			expect(wrapper.html()).toContain("<b>Hello</b>");
		});

		it("does not render slot when text is provided", () => {
			const wrapper = mount({ text: "Hello" }, {}, { default: "Slot content" });
			expect(wrapper.text()).not.toContain("Slot content");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "Hello" });
			expect(wrapper.html()).toContain("Hello");
		});
	});
});
