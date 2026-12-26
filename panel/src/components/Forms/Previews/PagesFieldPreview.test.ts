import { describe, expect, it, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import PagesFieldPreview from "./PagesFieldPreview.vue";
import TagsFieldPreview from "./TagsFieldPreview.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(PagesFieldPreview, {
		props,
		attrs
	});
}

describe("k-pages-field-preview", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, TagsFieldPreview, "k-pages-field-preview");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("keeps the class of all model previews", () => {
			const wrapper = mount();
			expect(wrapper.classes()).toContain("k-models-field-preview");
		});
	});

	// options
	describe("endpoint option", () => {
		it("loads the items from the pages endpoint", async () => {
			const get = vi.spyOn(window.panel, "get").mockResolvedValueOnce({
				items: [{ text: "Home" }, { text: "Blog" }]
			});
			mount({ value: ["page://a", "page://b"] });
			await flushPromises();

			expect(get).toHaveBeenCalledExactlyOnceWith("items/pages", {
				query: { items: ["page://a", "page://b"] }
			});
		});
	});

	// watch
	describe("$panel.language.code watcher", () => {
		it("reloads the items", async () => {
			const get = vi
				.spyOn(window.panel, "get")
				.mockResolvedValueOnce({ items: [{ text: "Home" }] });
			const wrapper = mount({ value: ["page://a"] });
			await flushPromises();

			expect(wrapper.vm.tags).toStrictEqual([{ id: "page://a", text: "Home" }]);

			get.mockResolvedValueOnce({ items: [{ text: "Startseite" }] });
			window.panel.language.code = "de";
			await flushPromises();

			expect(get).toHaveBeenCalledTimes(2);
			expect(wrapper.vm.tags).toStrictEqual([
				{ id: "page://a", text: "Startseite" }
			]);
		});

		it("ignores a late response for the previous language", async () => {
			let en: (response: object) => void = () => {};
			let de: (response: object) => void = () => {};

			vi.spyOn(window.panel, "get")
				.mockReturnValueOnce(new Promise((resolve) => (en = resolve)))
				.mockReturnValueOnce(new Promise((resolve) => (de = resolve)));

			const wrapper = mount({ value: ["page://a"] });
			window.panel.language.code = "de";
			await flushPromises();

			de({ items: [{ text: "Startseite" }] });
			await flushPromises();
			en({ items: [{ text: "Home" }] });
			await flushPromises();

			expect(wrapper.vm.tags).toStrictEqual([
				{ id: "page://a", text: "Startseite" }
			]);
		});
	});

	// methods
	describe("collect()", () => {
		it("shows the stored ID for unknown items", async () => {
			vi.spyOn(window.panel, "get").mockResolvedValueOnce({
				items: [{ text: "Home" }, null]
			});
			const wrapper = mount({ value: ["page://a", "page://b"] });
			await flushPromises();

			expect(wrapper.vm.tags).toStrictEqual([
				{ id: "page://a", text: "Home" },
				{
					id: "page://b",
					text: "page://b",
					image: { icon: "alert" },
					theme: "negative"
				}
			]);
		});

		it("reuses the tags of known IDs", async () => {
			const get = vi
				.spyOn(window.panel, "get")
				.mockResolvedValueOnce({ items: [{ text: "Home" }] });
			const wrapper = mount({ value: ["page://a"] });
			await flushPromises();

			get.mockResolvedValueOnce({ items: [{ text: "Blog" }] });
			await wrapper.setProps({ value: ["page://b", "page://a"] });
			await flushPromises();

			expect(get).toHaveBeenLastCalledWith("items/pages", {
				query: { items: ["page://b"] }
			});
			expect(wrapper.vm.tags).toStrictEqual([
				{ id: "page://b", text: "Blog" },
				{ id: "page://a", text: "Home" }
			]);
		});

		it("drops a response for a tag removed while loading", async () => {
			const request = Promise.withResolvers<unknown>();
			const get = vi
				.spyOn(window.panel, "get")
				.mockReturnValueOnce(request.promise);
			const wrapper = mount({ value: ["page://a", "page://b"] });

			// the loading tag of `page://b` is reused, nothing is refetched
			await wrapper.setProps({ value: ["page://b"] });
			request.resolve({ items: [{ text: "Home" }, { text: "Blog" }] });
			await flushPromises();

			// the removed tag must not be written to a missing index
			expect(wrapper.vm.tags).not.toHaveProperty("-1");

			expect(get).toHaveBeenCalledOnce();
			expect(wrapper.vm.tags).toStrictEqual([{ id: "page://b", text: "Blog" }]);
		});
	});

	describe("load()", () => {
		it("loads the items from the field's own route", async () => {
			const get = vi
				.spyOn(window.panel, "get")
				.mockResolvedValueOnce([
					{ text: "Home" },
					{ text: "page://b", theme: "negative" }
				]);
			window.panel.urls.api = "/api";
			const wrapper = mount({
				field: { endpoints: { field: "pages/x/fields/items+link" } },
				value: ["page://a", "page://b"]
			});
			await flushPromises();

			expect(get).toHaveBeenCalledExactlyOnceWith(
				"/api/pages/x/fields/items+link/items",
				{ query: { items: ["page://a", "page://b"] } }
			);

			// the route's stand-in for a missing page keeps its theme
			expect(wrapper.vm.tags).toStrictEqual([
				{ id: "page://a", text: "Home" },
				{ id: "page://b", text: "page://b", theme: "negative" }
			]);
		});
	});
});
