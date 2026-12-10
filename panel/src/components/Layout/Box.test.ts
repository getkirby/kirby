import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Box from "./Box.vue";
import Text from "@/components/Text/Text.vue";
import html from "@/panel/html";

// mounts with the real k-text to render the text it passes on
function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Box, {
		props,
		attrs,
		slots,
		global: { components: { "k-text": Text } }
	});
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
			expect(wrapper.find(".k-text b").text()).toBe("Hello");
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
			expect(wrapper.find("k-icon").attributes("type")).toBe("add");
		});

		it("does not render a k-icon when not provided", () => {
			const wrapper = mount();
			expect(wrapper.find("k-icon").exists()).toBe(false);
		});
	});

	describe("text prop", () => {
		it("escapes a plain string", () => {
			const wrapper = mount({ text: "<b>Hello</b>" });
			expect(wrapper.find(".k-text b").exists()).toBe(false);
			expect(wrapper.find(".k-text").text()).toBe("<b>Hello</b>");
		});

		it("renders trusted HTML as-is", () => {
			const wrapper = mount({ text: html("<b>Hello</b>") });
			expect(wrapper.find(".k-text b").text()).toBe("Hello");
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
