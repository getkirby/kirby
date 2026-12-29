import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import PageTree from "./PageTree.vue";

type Item = {
	children?: Item[] | string;
	hasChildren: boolean;
	id: string;
	label: string;
	loading?: boolean;
	open?: boolean;
	pagination?: { page: number; pages: number; total: number };
	path?: string;
	uuid: string;
	value: string;
};

function page(id: string, children?: string): Item {
	return {
		children,
		hasChildren: children !== undefined,
		id,
		label: id,
		uuid: "page://" + id,
		value: "page://" + id
	};
}

// the branches the tree route returns by parent
const branches: Record<string, () => Item[]> = {
	"": () => [
		{ ...page("site", "/site"), id: "/", uuid: "site://", value: "site://" }
	],
	"/site": () => [page("blog", "/pages/blog"), page("about")],
	"/pages/blog": () => [page("article")]
};

const parents: Record<string, string[]> = {
	"page://article": ["site://", "page://blog"]
};

// the query the tree route gets without any props
const defaults = {
	current: null,
	limit: null,
	move: null,
	page: null,
	parent: null
};

function mount(props = {}, attrs = {}) {
	return vueMount(PageTree, { props, attrs });
}

function labels(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAll(".k-tree-folder-label").map((label) => label.text());
}

describe("k-page-tree", () => {
	beforeEach(() => {
		vi.spyOn(window.panel, "get").mockImplementation((async (
			path: string,
			{ query }: { query: Record<string, string> }
		) => {
			if (path === "site/tree/parents") {
				return { data: parents[query.page] ?? [] };
			}

			const items = branches[query.parent ?? ""]();

			if (query.parent === null) {
				return { items };
			}

			const limit = Number(query.limit ?? 50);
			const page = Number(query.page ?? 1);

			return {
				items: items.slice((page - 1) * limit, page * limit),
				pagination: {
					page,
					pages: Math.ceil(items.length / limit),
					total: items.length
				}
			};
		}) as never);
	});

	// $el
	describe("element", () => {
		const component = (attrs = {}) => mount({ items: [page("blog")] }, attrs);

		it.rendersAs(component, "UL", "k-page-tree");
		it.acceptsClass(component);
		it.acceptsStyle(component);
		it.inheritsNoAttrs(component);

		it("keeps the class of the tree", () => {
			expect(component().classes()).toContain("k-tree");
		});
	});

	// props
	describe("current prop", () => {
		it("selects a loaded page right away", async () => {
			const wrapper = mount({ current: "page://about", root: false });
			await flushPromises();
			expect(wrapper.emitted("select")?.[0][0]).toMatchObject({ id: "about" });
			expect(window.panel.get).not.toHaveBeenCalledWith(
				"site/tree/parents",
				expect.anything()
			);
		});

		it("opens the parents of a deeper page", async () => {
			const wrapper = mount({ current: "page://article" });
			await flushPromises();
			expect(window.panel.get).toHaveBeenCalledWith("site/tree/parents", {
				query: { page: "page://article", root: true }
			});
			expect(labels(wrapper)).toStrictEqual([
				"site",
				"blog",
				"article",
				"about"
			]);
			expect(wrapper.emitted("select")?.[0][0]).toMatchObject({
				id: "article"
			});
		});

		it("stops at a parent that isn't in the tree", async () => {
			parents["page://lost"] = ["site://", "page://unknown"];
			const wrapper = mount({ current: "page://lost" });
			await flushPromises();
			expect(wrapper.emitted("select")).toBeUndefined();
		});

		it("passes the page to the tree route", async () => {
			mount({ current: "page://about" });
			await flushPromises();
			expect(window.panel.get).toHaveBeenCalledWith("site/tree", {
				query: { ...defaults, current: "page://about", parent: "/site" }
			});
		});
	});

	describe("items prop", () => {
		it("shows the items without loading", async () => {
			const wrapper = mount({ items: [page("blog"), page("about")] });
			await flushPromises();
			expect(labels(wrapper)).toStrictEqual(["blog", "about"]);
			expect(window.panel.get).not.toHaveBeenCalled();
		});
	});

	describe("limit prop", () => {
		it("loads the children in pages", async () => {
			window.panel.translation.set({ data: { "tree.more": "{count} more" } });
			const wrapper = mount({ limit: 1 });
			await flushPromises();
			expect(window.panel.get).toHaveBeenCalledWith("site/tree", {
				query: { ...defaults, limit: 1, parent: "/site" }
			});
			expect(labels(wrapper)).toStrictEqual(["site", "blog"]);
			expect(wrapper.find(".k-tree-more").text()).toBe("1 more");
		});
	});

	describe("move prop", () => {
		it("passes the page to move to the tree route", async () => {
			mount({ move: "page://about" });
			await flushPromises();
			expect(window.panel.get).toHaveBeenCalledWith("site/tree", {
				query: { ...defaults, move: "page://about" }
			});
		});
	});

	describe("root prop", () => {
		it("loads the site with its first level", async () => {
			const wrapper = mount();
			expect(wrapper.vm.state).toStrictEqual([{ icon: "loader" }]);
			await flushPromises();
			expect(window.panel.get).toHaveBeenCalledWith("site/tree", {
				query: { ...defaults, parent: "/site" }
			});
			expect(labels(wrapper)).toStrictEqual(["site", "blog", "about"]);
		});

		it("shows the first level without the site", async () => {
			const wrapper = mount({ root: false });
			await flushPromises();
			expect(labels(wrapper)).toStrictEqual(["blog", "about"]);
		});

		it("loads more of the first level without the site", async () => {
			const wrapper = mount({ limit: 1, root: false });
			await flushPromises();
			expect(labels(wrapper)).toStrictEqual(["blog"]);
			await wrapper.find(".k-tree-more .k-button").trigger("click");
			await flushPromises();
			expect(labels(wrapper)).toStrictEqual(["blog", "about"]);
			expect(wrapper.find(".k-tree-more").exists()).toBe(false);
		});
	});

	// methods
	describe("isItem()", () => {
		it("matches the value, UUID or id", () => {
			const wrapper = mount({ items: [] });
			const item = { id: "blog", uuid: "page://x", value: "v" };
			expect(wrapper.vm.isItem(item, "v")).toBe(true);
			expect(wrapper.vm.isItem(item, "page://x")).toBe(true);
			expect(wrapper.vm.isItem(item, "blog")).toBe(true);
			expect(wrapper.vm.isItem(item, "about")).toBe(false);
		});
	});

	describe("more()", () => {
		it("loads the next page of children", async () => {
			const wrapper = mount({ items: [], limit: 1 });
			const item = page("site", "/site");
			await wrapper.vm.open(item);
			const promise = wrapper.vm.more(item);
			expect(item.loading).toBe(true);
			await promise;
			expect(window.panel.get).toHaveBeenLastCalledWith("site/tree", {
				query: { ...defaults, limit: 1, page: 2, parent: "/site" }
			});
			expect(item).toMatchObject({
				loading: false,
				pagination: { page: 2, pages: 2 }
			});
			expect((item.children as Item[]).map((child) => child.id)).toStrictEqual([
				"blog",
				"about"
			]);
		});
	});

	describe("open()", () => {
		it("loads the children once", async () => {
			const wrapper = mount({ items: [] });
			const item = page("blog", "/pages/blog");
			await wrapper.vm.open(item);
			expect(item).toMatchObject({
				loading: false,
				open: true,
				pagination: { page: 1, pages: 1 },
				path: "/pages/blog"
			});
			expect((item.children as Item[]).map((child) => child.id)).toStrictEqual([
				"article"
			]);
			await wrapper.vm.open(item);
			expect(window.panel.get).toHaveBeenCalledOnce();
		});

		it("doesn't open an item without children", async () => {
			const wrapper = mount({ items: [] });
			const item = page("about");
			expect(await wrapper.vm.open(item)).toBe(false);
			expect(item.open).toBeUndefined();
		});

		it("ignores a missing item", async () => {
			const wrapper = mount({ items: [] });
			expect(await wrapper.vm.open(undefined)).toBeUndefined();
		});
	});

	// events
	describe("more event", () => {
		it("loads more children of a branch", async () => {
			const wrapper = mount({ limit: 1 });
			await flushPromises();
			await wrapper.find(".k-tree-more .k-button").trigger("click");
			await flushPromises();
			expect(labels(wrapper)).toStrictEqual(["site", "blog", "about"]);
			expect(wrapper.emitted("more")).toBeUndefined();
		});
	});

	describe("select event", () => {
		it("selects a page on click", async () => {
			const wrapper = mount({ root: false });
			await flushPromises();
			await wrapper.findAll(".k-tree-folder")[1].trigger("click");
			expect(wrapper.emitted("select")?.[0][0]).toMatchObject({ id: "about" });
		});
	});

	describe("toggle event", () => {
		it("opens a branch with the arrow", async () => {
			const wrapper = mount({ root: false });
			await flushPromises();
			await wrapper.find(".k-tree-toggle").trigger("click");
			await flushPromises();
			expect(labels(wrapper)).toStrictEqual(["blog", "article", "about"]);
			expect(wrapper.emitted("toggle")).toHaveLength(1);
		});
	});
});
