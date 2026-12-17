import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Link from "@/components/Navigation/Link.vue";
import Headline from "./Headline.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Headline, { props, attrs, slots });
}

describe("k-headline", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "H2", "k-headline");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("link prop", () => {
		it("wraps content in a k-link", () => {
			const wrapper = mount({ link: "/foo" });
			expect(wrapper.findComponent(Link).props()).toMatchObject({
				to: "/foo"
			});
		});

		it("renders slot without k-link when not provided", () => {
			const wrapper = mount({}, {}, { default: "Hello" });
			expect(wrapper.find("a").exists()).toBe(false);
			expect(wrapper.findComponent(Link).exists()).toBe(false);
			expect(wrapper.text()).toBe("Hello");
		});
	});

	describe("tag prop", () => {
		it("defaults to h2", () => {
			const wrapper = mount();
			expect(wrapper.element.tagName).toBe("H2");
		});

		it("renders the given tag", () => {
			const wrapper = mount({ tag: "h3" });
			expect(wrapper.element.tagName).toBe("H3");
		});
	});

	// events
	describe("click event", () => {
		it("emits click on click", async () => {
			const wrapper = mount();
			await wrapper.trigger("click");
			expect(wrapper.emitted("click")).toHaveLength(1);
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "Hello" });
			expect(wrapper.text()).toBe("Hello");
		});
	});
});
