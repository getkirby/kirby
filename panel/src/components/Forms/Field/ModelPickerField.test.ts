import { describe, expect, it, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import { reactive } from "vue";
import ModelPickerField from "./ModelPickerField.vue";

// renders the options slot of each item like the real collection
const Collection = {
	props: ["items", "pagination"],
	emits: ["paginate", "sort"],
	template:
		'<div><slot v-for="(_, index) in items" name="options" :index="index" /></div>'
};

function panel() {
	return reactive({
		api: { get: vi.fn() },
		language: { code: "en" }
	});
}

function mount(props = {}, attrs = {}, $panel = panel()) {
	return vueMount(ModelPickerField, {
		props: {
			endpoints: { field: "pages/test/fields/related" },
			...props
		},
		attrs,
		global: {
			// registered globally in the Panel
			components: { "k-collection": Collection },
			mocks: {
				// the abstract base leaves `emptyProps` to its subclasses
				emptyProps: {},
				$panel
			}
		}
	});
}

/**
 * The items passed to the collection
 */
function items(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Collection).props("items");
}

/**
 * Mounts a field with three items on two pages
 * and switches to the second page
 */
async function paginated() {
	const $panel = panel();
	$panel.api.get.mockResolvedValueOnce([{ id: "a" }, { id: "b" }]);

	const wrapper = mount({ limit: 2, value: ["a", "b", "c"] }, {}, $panel);
	await flushPromises();

	$panel.api.get.mockResolvedValueOnce([{ id: "c" }]);
	wrapper.findComponent(Collection).vm.$emit("paginate", { page: 2 });
	await flushPromises();

	return { $panel, wrapper };
}

describe("k-model-picker-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "K-FIELD", "k-models-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("limit prop", () => {
		it("shows all items without a limit", async () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([]);

			const wrapper = mount({ value: ["a", "b", "c"] }, {}, $panel);
			await flushPromises();

			expect($panel.api.get).toHaveBeenCalledWith(
				"pages/test/fields/related/items",
				{ items: ["a", "b", "c"] }
			);
			expect(wrapper.findComponent(Collection).props("pagination")).toBe(false);
		});

		it("paginates the items", async () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([{ id: "a" }, { id: "b" }]);

			const wrapper = mount({ limit: 2, value: ["a", "b", "c"] }, {}, $panel);
			await flushPromises();

			// only the items of the current page are loaded
			expect($panel.api.get).toHaveBeenCalledWith(
				"pages/test/fields/related/items",
				{ items: ["a", "b"] }
			);
			expect(items(wrapper)).toStrictEqual([{ id: "a" }, { id: "b" }]);
			expect(
				wrapper.findComponent(Collection).props("pagination")
			).toStrictEqual({
				limit: 2,
				offset: 0,
				page: 1,
				total: 3
			});
		});
	});

	// computed
	describe("pagination computed", () => {
		it("stays on the last page when its items are removed", async () => {
			const { $panel, wrapper } = await paginated();

			$panel.api.get.mockResolvedValueOnce([{ id: "a" }, { id: "b" }]);
			await wrapper.setProps({ value: ["a", "b"] });
			await flushPromises();

			expect(wrapper.vm.pagination).toMatchObject({ offset: 0, page: 1 });
			expect(items(wrapper)).toStrictEqual([{ id: "a" }, { id: "b" }]);
		});
	});

	// watch
	describe("$panel.language.code watcher", () => {
		it("reloads the items", async () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([{ id: "a", text: "Home" }]);

			const wrapper = mount({ value: ["a"] }, {}, $panel);
			await flushPromises();

			expect(wrapper.vm.selected).toStrictEqual([{ id: "a", text: "Home" }]);

			$panel.api.get.mockResolvedValueOnce([{ id: "a", text: "Startseite" }]);
			$panel.language.code = "de";
			await flushPromises();

			expect($panel.api.get).toHaveBeenCalledTimes(2);
			expect(wrapper.vm.selected).toStrictEqual([
				{ id: "a", text: "Startseite" }
			]);
		});
	});

	describe("ids watcher", () => {
		const endpoint = "pages/test/fields/related/items";

		it("fetches the items of another page", async () => {
			const { $panel, wrapper } = await paginated();

			expect($panel.api.get).toHaveBeenLastCalledWith(endpoint, {
				items: ["c"]
			});
			expect(items(wrapper)).toStrictEqual([{ id: "c" }]);
		});

		it("fetches only the items that are not loaded yet", async () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([{ id: "a", text: "A" }]);

			const wrapper = mount({ value: ["a"] }, {}, $panel);
			await flushPromises();

			$panel.api.get.mockResolvedValueOnce([{ id: "b", text: "B" }]);
			await wrapper.setProps({ value: ["a", "b"] });

			// a placeholder holds the place of the item while it loads
			expect(items(wrapper)).toStrictEqual([
				{ id: "a", text: "A" },
				{ id: "b", theme: "skeleton", image: { icon: "loader" } }
			]);

			await flushPromises();

			expect($panel.api.get).toHaveBeenLastCalledWith(endpoint, {
				items: ["b"]
			});
			expect(items(wrapper)).toStrictEqual([
				{ id: "a", text: "A" },
				{ id: "b", text: "B" }
			]);
		});

		it("keeps the order of the value", async () => {
			const $panel = panel();

			// the items arrive in a different order
			$panel.api.get.mockResolvedValueOnce([{ id: "b" }, { id: "a" }]);

			const wrapper = mount({ value: ["a", "b"] }, {}, $panel);
			await flushPromises();

			expect(items(wrapper)).toStrictEqual([{ id: "a" }, { id: "b" }]);

			await wrapper.setProps({ value: ["b", "a"] });
			await flushPromises();

			expect($panel.api.get).toHaveBeenCalledOnce();
			expect(items(wrapper)).toStrictEqual([{ id: "b" }, { id: "a" }]);
		});

		it("matches the items by their uuid", async () => {
			const a = { id: "a", uuid: "page://a" };
			const b = { id: "b", uuid: "page://b" };
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([a]);

			const wrapper = mount({ value: ["page://a"] }, {}, $panel);
			await flushPromises();

			expect(items(wrapper)).toStrictEqual([a]);

			$panel.api.get.mockResolvedValueOnce([b]);
			await wrapper.setProps({ value: ["page://a", "page://b"] });
			await flushPromises();

			expect($panel.api.get).toHaveBeenLastCalledWith(endpoint, {
				items: ["page://b"]
			});
			expect(items(wrapper)).toStrictEqual([a, b]);
		});
	});

	// methods
	describe("onPaginate()", () => {
		it("switches to the given page", async () => {
			const { wrapper } = await paginated();

			expect(wrapper.vm.page).toBe(2);
			expect(wrapper.vm.pagination).toMatchObject({ offset: 2, page: 2 });
		});
	});

	describe("onSort()", () => {
		it("emits the uuids or ids of the sorted items", () => {
			const wrapper = mount();
			wrapper
				.findComponent(Collection)
				.vm.$emit("sort", [{ id: "b", uuid: "page://b" }, { id: "a" }]);

			expect(wrapper.emitted("input")).toStrictEqual([[["page://b", "a"]]]);
		});

		it("keeps the items of other pages", async () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValue([]);

			const wrapper = mount(
				{ limit: 2, value: ["a", "b", "c", "d"] },
				{},
				$panel
			);
			await flushPromises();

			wrapper.findComponent(Collection).vm.$emit("paginate", { page: 2 });
			wrapper
				.findComponent(Collection)
				.vm.$emit("sort", [{ id: "d" }, { id: "c" }]);

			expect(wrapper.emitted("input")).toStrictEqual([[["a", "b", "d", "c"]]]);
		});
	});

	describe("remove()", () => {
		it("removes the item of the clicked button", async () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([
				{ id: "a" },
				{ id: "b" },
				{ id: "c" }
			]);

			const wrapper = mount({ value: ["a", "b", "c"] }, {}, $panel);
			await flushPromises();
			await wrapper.findAll("k-button")[1].trigger("click");

			expect(wrapper.emitted("input")).toStrictEqual([[["a", "c"]]]);
		});

		it("removes the item on the current page", async () => {
			const { wrapper } = await paginated();
			await wrapper.findAll("k-button")[0].trigger("click");

			expect(wrapper.emitted("input")).toStrictEqual([[["a", "b"]]]);
		});
	});

	describe("removeById()", () => {
		it("removes all given ids from the value", () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([]);
			const wrapper = mount({ value: ["a", "file://b", "c"] }, {}, $panel);
			wrapper.vm.removeById("a", "file://b");
			expect(wrapper.emitted("input")).toStrictEqual([[["c"]]]);
		});

		it("does not emit when nothing has been removed", () => {
			const $panel = panel();
			$panel.api.get.mockResolvedValueOnce([]);
			const wrapper = mount({ value: ["a", "b"] }, {}, $panel);
			wrapper.vm.removeById("c");
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});
});
