import { afterEach, beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Collection from "@/components/Collection/Collection.vue";
import Input from "@/components/Forms/Input.vue";
import TextInput from "@/components/Forms/Input/TextInput.vue";
import Header from "@/components/Layout/Header.vue";
import Tabs from "@/components/Layout/Tabs.vue";
import Inside from "@/components/View/Inside.vue";
import SearchView from "./SearchView.vue";

const results = [{ id: "a", text: "A" }];

function mount(props = {}, attrs = {}) {
	return vueMount(SearchView, {
		// no debounce, searches run after a timeout of 0
		props: { delay: 0, ...props },
		attrs,
		global: {
			stubs: {
				"k-collection": true,
				"k-panel-inside": true,
				"k-tabs": true
			}
		}
	});
}

// visits the search view with the query
function visit(query: string) {
	window.history.replaceState(null, "", "/panel/search?" + query);
}

async function searched() {
	await new Promise((resolve) => setTimeout(resolve, 5));
}

describe("k-search-view", () => {
	const url = window.location.href;

	beforeEach(() => {
		window.panel.set({
			searches: {
				pages: { icon: "page", id: "pages", label: "Pages" },
				users: { icon: "users", id: "users", label: "Users" }
			}
		});
		vi.spyOn(window.panel, "search").mockResolvedValue({
			pagination: { page: 1, total: 1 },
			results
		});
	});

	afterEach(() => {
		window.history.replaceState(null, "", url);
	});

	// $el
	describe("element", () => {
		const component = (attrs = {}) => {
			visit("query=kirby");
			return mount({}, attrs);
		};

		it.rendersAs(component, Inside, "k-search-view");
		it.acceptsClass(component);
		it.acceptsStyle(component);

		it("renders a search input in the header", () => {
			visit("query=kirby");
			const wrapper = mount();
			expect(wrapper.findComponent(Header).text()).toBe("search");
			expect(wrapper.findComponent(Input).classes()).toContain(
				"k-search-view-input"
			);
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				autofocus: true,
				icon: "search",
				type: "text",
				value: "kirby"
			});
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				ariaLabel: "search",
				placeholder: "search …",
				spellcheck: false
			});
		});

		it("renders a tab per search type", () => {
			visit("query=kirby");
			const wrapper = mount();
			expect(wrapper.findComponent(Tabs).props()).toMatchObject({
				tab: "pages",
				tabs: [
					{
						label: "Pages",
						link: "/search/?type=pages&query=kirby",
						name: "pages"
					},
					{
						label: "Users",
						link: "/search/?type=users&query=kirby",
						name: "users"
					}
				]
			});
		});
	});

	// props
	describe("type prop", () => {
		it("searches the type", async () => {
			visit("query=kirby");
			const wrapper = mount({ type: "users" });
			await searched();
			expect(wrapper.findComponent(Tabs).props("tab")).toBe("users");
			expect(window.panel.search).toHaveBeenCalledWith("users", "kirby", {
				limit: 15,
				page: 1
			});
		});

		it("searches the first type for an unknown type", async () => {
			visit("query=kirby");
			mount({ type: "files" });
			await searched();
			expect(window.panel.search).toHaveBeenCalledWith("pages", "kirby", {
				limit: 15,
				page: 1
			});
		});
	});

	// data
	describe("query data", () => {
		it("starts empty without a query in the URL", async () => {
			visit("");
			const wrapper = mount();
			await searched();
			expect(wrapper.findComponent(Input).props()).toMatchObject({ value: "" });
			expect(wrapper.findComponent(Collection).props("empty").text).toBe(
				"search.min"
			);
			expect(wrapper.findComponent(Tabs).props()).toMatchObject({
				tabs: [
					{ link: "/search/?type=pages&query=" },
					{ link: "/search/?type=users&query=" }
				]
			});
		});

		it("encodes the query in the tab links", () => {
			visit("query=" + encodeURIComponent("tom & jerry#1"));
			const wrapper = mount();
			expect(wrapper.findComponent(Tabs).props()).toMatchObject({
				tabs: [
					{ link: "/search/?type=pages&query=tom+%26+jerry%231" },
					{ link: "/search/?type=users&query=tom+%26+jerry%231" }
				]
			});
		});
	});

	// computed
	describe("empty computed", () => {
		it("hints at a too short query", async () => {
			visit("query=k");
			const wrapper = mount();
			await searched();
			expect(wrapper.findComponent(Collection).props("empty")).toStrictEqual({
				icon: "search",
				text: "search.min"
			});
		});

		it("says when nothing was found", async () => {
			visit("query=kirby");
			const wrapper = mount();
			await searched();
			expect(wrapper.findComponent(Collection).props("empty").text).toBe(
				"search.results.none"
			);
		});

		it("says while searching", async () => {
			visit("query=kirby");
			window.panel.searcher.requests = 1;
			const wrapper = mount();
			expect(wrapper.findComponent(Collection).props("empty")).toStrictEqual({
				icon: "loader",
				text: "searching…"
			});
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "loader"
			});
		});
	});

	// watch
	describe("isLoading watcher", () => {
		it("shows the Panel's loader while searching", async () => {
			visit("query=kirby");
			mount();
			window.panel.searcher.requests = 1;
			await new Promise((resolve) => setTimeout(resolve));
			expect(window.panel.isLoading).toBe(true);
		});
	});

	describe("query watcher", () => {
		it("searches the first page of the query", async () => {
			visit("query=kirby&page=3");
			const wrapper = mount();
			await searched();
			expect(window.panel.search).toHaveBeenLastCalledWith("pages", "kirby", {
				limit: 15,
				page: 1
			});
			expect(wrapper.findComponent(Collection).props()).toMatchObject({
				items: results,
				pagination: { page: 1, total: 1 }
			});
			expect(new URL(window.location.href).searchParams.toString()).toBe(
				"query=kirby&page=1&type=pages"
			);
		});

		it("searches the new query", async () => {
			visit("query=kirby");
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "cms");
			await searched();
			expect(window.panel.search).toHaveBeenLastCalledWith("pages", "cms", {
				limit: 15,
				page: 1
			});
		});
	});

	describe("type watcher", () => {
		it("searches the new type on the page of the URL", async () => {
			visit("query=kirby&page=2");
			const wrapper = mount();
			await searched();
			await wrapper.setProps({ type: "users" } as never);
			await searched();
			expect(window.panel.search).toHaveBeenLastCalledWith("users", "kirby", {
				limit: 15,
				page: "1"
			});
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the input", () => {
			visit("query=kirby");
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(Input).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("onPaginate()", () => {
		it("searches the page of the pagination", async () => {
			visit("query=kirby");
			const wrapper = mount();
			await searched();
			wrapper.findComponent(Collection).vm.$emit("paginate", { page: 2 });
			await searched();
			expect(window.panel.search).toHaveBeenLastCalledWith("pages", "kirby", {
				limit: 15,
				page: 2
			});
		});
	});
});
