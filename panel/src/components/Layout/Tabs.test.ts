import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Collapsible from "@/components/Misc/Collapsible.vue";
import Button from "@/components/Navigation/Button.vue";
import Tabs from "./Tabs.vue";

const tabs = [
	{ label: "Content", link: "/content", name: "content" },
	{ badge: 3, label: "Settings", link: "/settings", name: "settings" },
	{ link: "/seo", name: "seo", text: "SEO" }
];

function mount(props = {}, attrs = {}) {
	return vueMount(Tabs, {
		props: { tab: "settings", tabs, ...props },
		attrs,
		global: { stubs: { "k-dropdown": true } }
	});
}

/**
 * `k-collapsible` cannot measure without a layout:
 * collapses it after the given number of tabs
 */
async function collapse(wrapper: ReturnType<typeof mount>, offset: number) {
	await wrapper
		.findComponent(Collapsible)
		.setData({ isCollapsed: true, offset });
	return wrapper;
}

function buttons(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(Button);
}

describe("k-tabs", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Collapsible, "k-tabs");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders a button per tab", () => {
			const wrapper = mount();
			expect(buttons(wrapper).map((button) => button.props())).toMatchObject([
				{ text: "Content" },
				{ text: "Settings" },
				{ text: "SEO" }
			]);
			expect(buttons(wrapper)[0].classes()).toContain("k-tabs-button");
			expect(buttons(wrapper)[0].props()).toMatchObject({
				current: false,
				link: "/content",
				title: "Content",
				variant: "dimmed"
			});
		});

		it("moves the tabs that don't fit into a dropdown", async () => {
			const wrapper = await collapse(mount(), 1);
			const more = buttons(wrapper)[1];
			expect(buttons(wrapper)).toHaveLength(2);
			expect(more.classes()).toContain("k-tabs-dropdown-button");
			expect(more.props()).toMatchObject({
				current: true,
				icon: "dots",
				title: "more",
				variant: "dimmed"
			});
			expect(wrapper.findComponent(Dropdown).props()).toMatchObject({
				alignX: "end",
				options: [{ name: "settings" }, { name: "seo" }]
			});
		});

		it("doesn't mark the dropdown without the current tab in it", async () => {
			const wrapper = await collapse(mount({ tab: "content" }), 1);
			expect(buttons(wrapper)[1].props()).toMatchObject({ current: false });
		});

		it("toggles the dropdown", async () => {
			const wrapper = await collapse(mount(), 1);
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await buttons(wrapper)[1].trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	// props
	describe("tab prop", () => {
		it("marks the current tab", () => {
			const wrapper = mount();
			expect(buttons(wrapper).map((button) => button.props())).toMatchObject([
				{ current: false },
				{ current: true },
				{ current: false }
			]);
		});

		it("marks the first tab without a matching tab", () => {
			const wrapper = mount({ tab: "unknown" });
			expect(buttons(wrapper)[0].props()).toMatchObject({ current: true });
		});
	});

	describe("tabs prop", () => {
		it("renders nothing for a single tab", () => {
			const wrapper = mount({ tabs: [tabs[0]] });
			expect(wrapper.html()).toBe("<!--v-if-->");
		});

		it("names a tab by its label, text or name", () => {
			const wrapper = mount({ tabs: [tabs[0], { name: "files" }] });
			expect(buttons(wrapper).map((button) => button.text())).toStrictEqual([
				"Content",
				"files"
			]);
		});

		it("turns a number or string into a badge", () => {
			const wrapper = mount();
			expect(buttons(wrapper)[1].props()).toMatchObject({
				badge: { text: 3, theme: "passive" }
			});
		});

		it("keeps the theme of a badge", () => {
			const wrapper = mount({
				tabs: [tabs[0], { badge: { text: "!", theme: "negative" }, name: "a" }]
			});
			expect(buttons(wrapper)[1].props()).toMatchObject({
				badge: { text: "!", theme: "negative" }
			});
		});

		it("drops a disabled badge", () => {
			const wrapper = mount({ tabs: [tabs[0], { badge: false, name: "a" }] });
			expect(buttons(wrapper)[1].props()).toMatchObject({ badge: undefined });
		});

		it("leaves the badges of the tabs untouched", () => {
			const badge = { text: "!" };
			mount({ tabs: [tabs[0], { badge, name: "a" }] });
			expect(badge).toStrictEqual({ text: "!" });
		});
	});

	describe("theme prop", () => {
		it("themes the badges", () => {
			const wrapper = mount({ theme: "notice" });
			expect(buttons(wrapper)[1].props()).toMatchObject({
				badge: { text: 3, theme: "notice" }
			});
		});

		it("themes a badge object when the theme changes", async () => {
			const wrapper = mount({
				tabs: [tabs[0], { badge: { text: "!" }, name: "a" }]
			});
			await wrapper.setProps({ theme: "notice" });
			expect(buttons(wrapper)[1].props()).toMatchObject({
				badge: { text: "!", theme: "notice" }
			});
		});
	});

	// methods
	describe("hasCurrent()", () => {
		it("finds the current tab among the hidden ones", () => {
			const wrapper = mount();
			expect(wrapper.vm.hasCurrent(1)).toBe(true);
			expect(wrapper.vm.hasCurrent(2)).toBe(false);
		});
	});
});
