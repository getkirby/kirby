import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Box from "./Box.vue";
import Icon from "@/components/Misc/Icon.vue";
import Text from "@/components/Text/Text.vue";
import html from "@/panel/html";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Box, { props, attrs, slots });
}

describe("k-box", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-box");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("align prop", () => {
		it("defaults to start", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-align")).toBe("start");
		});

		it("renders value as attribute", () => {
			const wrapper = mount({ align: "center" });
			expect(wrapper.attributes("data-align")).toBe("center");
		});
	});

	describe("button prop", () => {
		it("renders as a button element", () => {
			const wrapper = mount({ button: true });
			expect(wrapper.element.tagName).toBe("BUTTON");
		});

		it("sets type attribute to button", () => {
			const wrapper = mount({ button: true });
			expect(wrapper.attributes("type")).toBe("button");
		});
	});

	describe("height prop", () => {
		it("sets the CSS custom property", () => {
			const wrapper = mount({ height: "10rem" });
			expect(wrapper.attributes("style")).toContain("--box-height: 10rem");
		});
	});

	describe("html prop", () => {
		beforeEach(() => {
			vi.spyOn(window.panel, "deprecated").mockImplementation(() => {});
		});

		it("does not warn when the deprecated prop is unused", () => {
			mount();
			expect(window.panel.deprecated).not.toHaveBeenCalled();
		});

		it("renders the text as trusted HTML", () => {
			const wrapper = mount({ html: true, text: "<b>Hello</b>" });
			expect(wrapper.findComponent(Text).props("text")).toStrictEqual(
				html("<b>Hello</b>")
			);
		});

		it("warns that the prop is deprecated", () => {
			mount({ html: true });
			expect(window.panel.deprecated).toHaveBeenCalledWith(
				expect.stringContaining("`html` prop has been deprecated")
			);
		});
	});

	describe("icon prop", () => {
		it("renders a k-icon with the correct type", () => {
			const wrapper = mount({ icon: "add" });
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "add"
			});
		});

		it("does not render a k-icon when not provided", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Icon).exists()).toBe(false);
		});

		it("does not render a k-icon when false", () => {
			const warn = vi.spyOn(console, "warn");
			const wrapper = mount({ icon: false });
			expect(wrapper.findComponent(Icon).exists()).toBe(false);
			expect(warn).not.toHaveBeenCalled();
		});
	});

	describe("text prop", () => {
		it("escapes a plain string", () => {
			const wrapper = mount({ text: "<b>Hello</b>" });
			expect(wrapper.findComponent(Text).props("text")).toBe("<b>Hello</b>");
		});

		it("renders trusted HTML as-is", () => {
			const wrapper = mount({ text: html("<b>Hello</b>") });
			expect(wrapper.findComponent(Text).props("text")).toStrictEqual(
				html("<b>Hello</b>")
			);
		});
	});

	describe("theme prop", () => {
		it("renders value as attribute", () => {
			const wrapper = mount({ theme: "positive" });
			expect(wrapper.attributes("data-theme")).toBe("positive");
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "<p>Hello</p>" });
			expect(wrapper.find("p").text()).toBe("Hello");
		});
	});
});
