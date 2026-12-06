import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Collapsible from "@/components/Misc/Collapsible.vue";
import Breadcrumb from "./Breadcrumb.vue";
import Button from "./Button.vue";

/**
 * Sets up `k-collapsible`, which cannot measure without
 * a layout: hands over the given offset and renders the
 * fallback first when the crumbs are collapsed
 */
async function collapsible(
	wrapper: ReturnType<typeof mount>,
	offset: number,
	collapsed = false
) {
	await wrapper
		.findComponent(Collapsible)
		.setData({ isCollapsed: collapsed, offset, total: 4 });
	return wrapper;
}

const crumbs = [
	{ icon: "home", label: "Site", link: "/site" },
	{ label: "Blog", link: "/pages/blog" },
	{ label: "Drafts" },
	{ label: "Article", link: "/pages/blog+article" }
];

function mount(props = {}, attrs = {}) {
	return vueMount(Breadcrumb, {
		props: { crumbs, ...props },
		attrs,
		global: { stubs: { "k-dropdown": true } }
	});
}

function buttons(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(Button);
}

describe("k-breadcrumb", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "NAV", "k-breadcrumb");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders the crumbs as list", () => {
			const wrapper = mount();
			expect(wrapper.find("ol").findAll("li")).toHaveLength(4);
			expect(buttons(wrapper).map((button) => button.props())).toMatchObject([
				{ text: "Site" },
				{ text: "Blog" },
				{ text: "Drafts" },
				{ text: "Article" }
			]);
		});

		it("collapses from the start", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Collapsible).props()).toMatchObject({
				direction: "start",
				element: "ol"
			});
		});

		it("keeps the first crumb and moves the hidden ones into a dropdown", async () => {
			const wrapper = await collapsible(mount(), 1, true);
			expect(buttons(wrapper).map((button) => button.props())).toMatchObject([
				{ text: "Site" },
				{ text: undefined },
				{ text: "Article" }
			]);
			expect(buttons(wrapper)[1].props()).toMatchObject({ icon: "dots" });
			expect(wrapper.findComponent(Dropdown).props("options")).toStrictEqual([
				{
					disabled: false,
					icon: "angle-right",
					label: "Blog",
					link: "/pages/blog",
					text: "Blog",
					variant: null
				},
				{
					disabled: true,
					icon: "angle-right",
					label: "Drafts",
					text: "Drafts",
					variant: null
				}
			]);
		});

		it("moves all crumbs into the dropdown when none fits", async () => {
			const wrapper = await collapsible(mount({ icon: "users" }), 0, true);
			expect(buttons(wrapper)).toHaveLength(1);
			// the icon of the first crumb wins
			expect(buttons(wrapper)[0].props()).toMatchObject({ icon: "home" });
			expect(wrapper.findComponent(Dropdown).props()).toMatchObject({
				options: [
					{ text: "Site" },
					{ text: "Blog" },
					{ text: "Drafts" },
					{ text: "Article" }
				]
			});
		});

		it("toggles the dropdown", async () => {
			const wrapper = await collapsible(mount(), 1, true);
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await buttons(wrapper)[1].trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	// props
	describe("crumbs prop", () => {
		it("renders each crumb as a small dimmed button", () => {
			const wrapper = mount();
			expect(buttons(wrapper)[1].props()).toMatchObject({
				current: false,
				disabled: false,
				icon: undefined,
				link: "/pages/blog",
				size: "sm",
				text: "Blog",
				title: "Blog",
				variant: "dimmed"
			});
		});

		it("marks the last crumb as current page", async () => {
			const wrapper = await collapsible(mount(), 4);
			expect(buttons(wrapper).map((button) => button.props())).toMatchObject([
				{ current: false },
				{ current: false },
				{ current: false },
				{ current: "page" }
			]);
		});

		it("marks the last crumb before the crumbs are measured", () => {
			const wrapper = mount();
			expect(buttons(wrapper).at(-1)?.props()).toMatchObject({
				current: "page"
			});
		});

		it("marks the last crumb when the others are collapsed", async () => {
			const wrapper = await collapsible(mount(), 1, true);
			expect(buttons(wrapper)[0].props()).toMatchObject({ current: false });
			expect(buttons(wrapper).at(-1)?.props()).toMatchObject({
				current: "page"
			});
		});

		it("disables crumbs without link, click, dialog or drawer", () => {
			const wrapper = mount({
				crumbs: [
					{ label: "A" },
					{ click: () => {}, label: "B" },
					{ dialog: "a", label: "C" },
					{ drawer: "a", label: "D" }
				]
			});
			expect(buttons(wrapper).map((button) => button.props())).toMatchObject([
				{ disabled: true },
				{ disabled: false },
				{ disabled: false },
				{ disabled: false }
			]);
		});

		it("shows a loader for loading crumbs", () => {
			const wrapper = mount({
				crumbs: [{ icon: "page", label: "A", loading: true }]
			});
			expect(buttons(wrapper)[0].props()).toMatchObject({ icon: "loader" });
		});

		it("prefers text and title over the label", () => {
			const wrapper = mount({
				crumbs: [{ label: "A", link: "/a", text: "Text", title: "Title" }]
			});
			expect(buttons(wrapper)[0].props()).toMatchObject({
				text: "Text",
				title: "Title"
			});
		});
	});

	describe("icon prop", () => {
		it("falls back to the icon prop when none fits", async () => {
			const wrapper = await collapsible(
				mount({ crumbs: crumbs.slice(1), icon: "users" }),
				0,
				true
			);
			expect(buttons(wrapper)[0].props()).toMatchObject({ icon: "users" });
		});
	});

	describe("label prop", () => {
		it("labels the navigation", () => {
			expect(mount().attributes("aria-label")).toBe("Breadcrumb");
			expect(mount({ label: "Path" }).attributes("aria-label")).toBe("Path");
		});
	});
});
