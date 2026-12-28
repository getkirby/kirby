import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Link from "@/components/Navigation/Link.vue";
import Label from "./Label.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Label, {
		props,
		attrs,
		slots
	});
}

const component = (attrs = {}) => mount({ input: "field" }, attrs);

describe("k-label", () => {
	// $el
	describe("element", () => {
		it.rendersAs(component, "LABEL", "k-label");
		it.acceptsClass(component);
		it.acceptsStyle(component);

		it("hides the invalid marker from screen readers", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-label-invalid").attributes("aria-hidden")).toBe(
				"true"
			);
		});
	});

	// props
	describe("hasDiff prop", () => {
		it("sets data-has-diff attribute", () => {
			const wrapper = mount({ hasDiff: true });
			expect(wrapper.attributes("data-has-diff")).toBe("true");
		});
	});

	describe("input prop", () => {
		it("sets the for attribute", () => {
			const wrapper = mount({ input: "my-field" });
			expect(wrapper.attributes("for")).toBe("my-field");
		});

		it("gets an id for toolbars and other parts of the input", () => {
			const wrapper = mount({ input: "my-field" });
			expect(wrapper.attributes("id")).toBe("my-field-label");
		});

		it("renders as h2 when input is false", () => {
			const wrapper = mount({ input: false });
			expect(wrapper.element.tagName).toBe("H2");
		});

		it("sets no for attribute without input", () => {
			const wrapper = mount();
			expect(wrapper.attributes("for")).toBeUndefined();
		});

		it("sets no for attribute for a section", () => {
			const wrapper = mount({ input: "my-field", type: "section" });
			expect(wrapper.attributes("for")).toBeUndefined();
		});
	});

	describe("link prop", () => {
		it("wraps content in a k-link", () => {
			const wrapper = mount({ link: "/foo" });
			expect(wrapper.findComponent(Link).props()).toMatchObject({
				to: "/foo"
			});
		});

		it("renders slot without k-link when not provided", () => {
			const wrapper = mount({}, {}, { default: "My Label" });

			expect(wrapper.findComponent(Link).exists()).toBe(false);
			expect(wrapper.find(".k-label-text").text()).toBe("My Label");
		});
	});

	describe("required prop", () => {
		it("shows required marker when true", () => {
			const wrapper = mount({ required: true });
			expect(wrapper.find("abbr[title='field.required']").exists()).toBe(true);
		});

		it("keeps the required marker for screen readers", () => {
			const wrapper = mount({ required: true });
			const abbr = wrapper.find("abbr[title='field.required']");
			expect(abbr.attributes("aria-hidden")).toBeUndefined();
		});

		it("hides required marker when false", () => {
			const wrapper = mount({ required: false });
			expect(wrapper.find("abbr[title='field.required']").exists()).toBe(false);
		});
	});

	describe("type prop", () => {
		it("defaults to field", () => {
			const wrapper = mount({ input: "field" });
			expect(wrapper.classes()).toContain("k-field-label");
		});

		it("renders type as class", () => {
			const wrapper = mount({ type: "section" });
			expect(wrapper.classes()).toContain("k-section-label");
		});

		it("renders as h2 when type is section", () => {
			const wrapper = mount({ type: "section" });
			expect(wrapper.element.tagName).toBe("H2");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "My Label" });
			expect(wrapper.text()).toContain("My Label");
		});
	});
});
