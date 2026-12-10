import { describe, it, expect, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Icon from "@/components/Misc/Icon.vue";
import Link from "@/components/Navigation/Link.vue";
import Stat from "./Stat.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(Stat, { props, attrs });
}

describe("k-stat", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-stat");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("click prop", () => {
		it("renders the stat as button", () => {
			const wrapper = mount({ click: vi.fn() });
			expect(wrapper.element.tagName).toBe("BUTTON");
			expect(wrapper.attributes("type")).toBe("button");
			expect(wrapper.attributes("href")).toBeUndefined();
		});

		it("is called when the stat is clicked", async () => {
			const click = vi.fn();
			const wrapper = mount({ click });
			await wrapper.trigger("click");
			expect(click).toHaveBeenCalledOnce();
		});
	});

	describe("dialog prop", () => {
		it("renders the stat as button", () => {
			const wrapper = mount({ dialog: "pages/create" });
			expect(wrapper.element.tagName).toBe("BUTTON");
		});

		it("opens the dialog when the stat is clicked", async () => {
			const open = vi
				.spyOn(window.panel.dialog, "open")
				.mockResolvedValue({} as never);
			const wrapper = mount({ dialog: "pages/create" });
			await wrapper.trigger("click");
			expect(open).toHaveBeenCalledWith("pages/create");
		});
	});

	describe("drawer prop", () => {
		it("renders the stat as button", () => {
			const wrapper = mount({ drawer: "pages/preview" });
			expect(wrapper.element.tagName).toBe("BUTTON");
		});

		it("opens the drawer when the stat is clicked", async () => {
			const open = vi
				.spyOn(window.panel.drawer, "open")
				.mockResolvedValue({} as never);
			const wrapper = mount({ drawer: "pages/preview" });
			await wrapper.trigger("click");
			expect(open).toHaveBeenCalledWith("pages/preview");
		});
	});

	describe("icon prop", () => {
		it("renders a k-icon with the correct type", () => {
			const wrapper = mount({ label: "Pages", icon: "page" });
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "page"
			});
		});

		it("does not render a k-icon when not provided", () => {
			const wrapper = mount({ label: "Pages" });
			expect(wrapper.findComponent(Icon).exists()).toBe(false);
		});
	});

	describe("info prop", () => {
		it("renders info text", () => {
			const wrapper = mount({ info: "Last week" });
			expect(wrapper.find(".k-stat-info").text()).toBe("Last week");
		});

		it("does not render info element when not provided", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-stat-info").exists()).toBe(false);
		});
	});

	describe("label prop", () => {
		it("renders label text", () => {
			const wrapper = mount({ label: "Pages" });
			expect(wrapper.find(".k-stat-label").text()).toBe("Pages");
		});

		it("does not render label element when not provided", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-stat-label").exists()).toBe(false);
		});
	});

	describe("link prop", () => {
		it("links the stat to the URL", () => {
			const wrapper = mount({ link: "https://getkirby.com" });
			expect(wrapper.findComponent(Link).element).toBe(wrapper.element);
			expect(wrapper.findComponent(Link).props()).toMatchObject({
				to: "https://getkirby.com"
			});
		});

		it("prefers the link over the click handler", () => {
			const wrapper = mount({ link: "https://getkirby.com", click: vi.fn() });
			expect(wrapper.findComponent(Link).element).toBe(wrapper.element);
			expect(wrapper.findComponent(Link).props()).toMatchObject({
				to: "https://getkirby.com"
			});
		});
	});

	describe("theme prop", () => {
		it("renders value as attribute", () => {
			const wrapper = mount({ theme: "positive" });
			expect(wrapper.attributes("data-theme")).toBe("positive");
		});
	});

	describe("value prop", () => {
		it("renders value text", () => {
			const wrapper = mount({ value: "123" });
			expect(wrapper.find(".k-stat-value").text()).toBe("123");
		});

		it("does not render value element when not provided", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-stat-value").exists()).toBe(false);
		});
	});
});
