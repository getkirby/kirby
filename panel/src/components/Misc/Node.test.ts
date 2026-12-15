import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import { defineComponent, h } from "vue";
import { HtmlString } from "@/panel/html";
import Node, { isAttr, isTag } from "./Node.vue";

const Box = defineComponent({
	props: { label: String },
	render() {
		return h("div", { class: "k-test-box" }, [
			h("b", this.label),
			this.$slots.default?.(),
			this.$slots.footer?.()
		]);
	}
});

function mount(node: string | Record<string, unknown>) {
	return vueMount(Node, {
		props: { node },
		global: { components: { "k-test-box": Box } }
	});
}

describe("k-node", () => {
	describe("elements", () => {
		it("renders an element with attrs like a template", () => {
			const wrapper = mount({
				tag: "section",
				attrs: { class: "k-section", "data-invalid": false, hidden: true }
			});

			expect(wrapper.html()).toBe(
				'<section class="k-section" data-invalid="false" hidden=""></section>'
			);
		});

		it("renders children and escapes text", () => {
			const wrapper = mount({
				tag: "p",
				children: ["<b>Text</b> ", { tag: "em", children: ["more"] }]
			});

			expect(wrapper.html()).toBe(
				"<p>&lt;b&gt;Text&lt;/b&gt; <em>more</em></p>"
			);
		});

		it("renders svg elements in the svg namespace", () => {
			const wrapper = mount({
				tag: "svg",
				attrs: { class: "k-icon" },
				children: [{ tag: "use", attrs: { href: "#icon-alert" } }]
			});

			const use = wrapper.find("use").element;
			expect(use.namespaceURI).toBe("http://www.w3.org/2000/svg");
			expect(use.getAttribute("href")).toBe("#icon-alert");
		});

		it("renders trusted html", () => {
			const wrapper = mount({
				tag: "p",
				html: new HtmlString("<b>Trusted</b>")
			});

			expect(wrapper.html()).toBe("<p><b>Trusted</b></p>");
		});

		it("ignores html that isn't trusted", () => {
			const wrapper = mount({ tag: "p", html: "<b>Plain</b>" });
			expect(wrapper.html()).toBe("<p></p>");
		});

		it("blocks tags that can run code", () => {
			const warn = vi.spyOn(console, "warn").mockImplementation(() => {});
			const wrapper = mount({
				tag: "div",
				children: [{ tag: "script", children: ["alert(1)"] }]
			});

			expect(wrapper.find("script").exists()).toBe(false);
			expect(warn).toHaveBeenCalledWith('Blocked element "script"');
		});

		it("drops unsafe attrs", () => {
			const wrapper = mount({
				tag: "a",
				attrs: {
					href: " java\tscript:alert(1)",
					innerHTML: "<img>",
					onclick: "alert(1)",
					title: "Safe"
				}
			});

			expect(wrapper.html()).toBe('<a title="Safe"></a>');
		});
	});

	describe("components", () => {
		it("renders a component with props and slots", () => {
			const wrapper = mount({
				component: "k-test-box",
				props: { label: "Box" },
				slots: {
					default: ["Text", { tag: "i", children: ["Element"] }],
					footer: [{ component: "k-test-box", props: { label: "Nested" } }]
				}
			});

			expect(wrapper.html().replace(/\s*\n\s*|<!---->/g, "")).toBe(
				'<div class="k-test-box"><b>Box</b>Text<i>Element</i>' +
					'<div class="k-test-box"><b>Nested</b></div></div>'
			);
		});

		it("renders nothing for unknown components", () => {
			const warn = vi.spyOn(console, "warn").mockImplementation(() => {});
			const wrapper = mount({ component: "script" });

			expect(wrapper.find("script").exists()).toBe(false);
			expect(warn).toHaveBeenCalledWith('Unknown component "script"');
		});

		it("doesn't render children again that haven't changed", async () => {
			const render = vi.fn(() => h("span"));
			const Leaf = defineComponent({ render });

			const leaf = { component: "k-test-leaf" };
			const wrapper = vueMount(Node, {
				props: {
					node: { component: "k-test-box", slots: { default: [leaf] } }
				},
				global: { components: { "k-test-box": Box, "k-test-leaf": Leaf } }
			});

			await wrapper.setProps({
				node: {
					component: "k-test-box",
					props: { label: "Changed" },
					slots: { default: [leaf] }
				}
			});

			expect(wrapper.find("b").text()).toBe("Changed");
			expect(render).toHaveBeenCalledOnce();
		});
	});

	describe("isAttr()", () => {
		it.each([
			["class", "k-a", true],
			["data-has-diff", false, true],
			["aria-hidden", true, true],
			["href", "/panel/site", true],
			["href", "https://getkirby.com", true],
			["href", "JavaScript:alert(1)", false],
			["src", "\u0001javascript:alert(1)", false],
			["href", "vbscript:x", false],
			["innerHTML", "<b>", false],
			["textContent", "x", false],
			["onclick", "alert(1)", false],
			["onmouseover", "alert(1)", false],
			['data-x"', "x", false]
		])("%s=%s → %s", (name, value, expected) => {
			expect(isAttr(name, value)).toBe(expected);
		});
	});

	describe("isTag()", () => {
		it.each([
			["div", true],
			["svg", true],
			["k-custom", true],
			["script", false],
			["style", false],
			["iframe", false],
			["Script", false],
			["img onerror", false],
			[undefined, false]
		])("%s → %s", (tag, expected) => {
			expect(isTag(tag)).toBe(expected);
		});
	});
});
