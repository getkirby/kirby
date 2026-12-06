import { describe, expect, it, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import ModelPickerField from "./ModelPickerField.vue";

// renders the options slot of each item like the real collection
const Collection = {
	props: ["items"],
	emits: ["sort"],
	template:
		'<div><slot v-for="(_, index) in items" name="options" :index="index" /></div>'
};

function mount(props = {}, attrs = {}) {
	return vueMount(ModelPickerField, {
		props: {
			endpoints: { field: "pages/test/fields/related" },
			...props
		},
		attrs,
		global: {
			stubs: { "k-collection": Collection },
			mocks: {
				// the abstract base leaves `emptyProps` to its subclasses
				emptyProps: {}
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

describe("k-model-picker-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-models-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// watch
	describe("$panel.language.code watcher", () => {
		it("reloads the items", async () => {
			const get = vi
				.spyOn(window.panel.api, "get")
				.mockResolvedValueOnce([{ id: "a", text: "Home" }]);

			const wrapper = mount({ value: ["a"] });
			await flushPromises();

			expect(wrapper.vm.selected).toStrictEqual([{ id: "a", text: "Home" }]);

			get.mockResolvedValueOnce([{ id: "a", text: "Startseite" }]);
			window.panel.language.code = "de";
			await flushPromises();

			expect(get).toHaveBeenCalledTimes(2);
			expect(wrapper.vm.selected).toStrictEqual([
				{ id: "a", text: "Startseite" }
			]);
		});
	});

	describe("value watcher", () => {
		const endpoint = "pages/test/fields/related/items";

		it("fetches only the items that are not loaded yet", async () => {
			const get = vi
				.spyOn(window.panel.api, "get")
				.mockResolvedValueOnce([{ id: "a", text: "A" }]);

			const wrapper = mount({ value: ["a"] });
			await flushPromises();

			get.mockResolvedValueOnce([{ id: "b", text: "B" }]);
			await wrapper.setProps({ value: ["a", "b"] });

			// a placeholder holds the place of the item while it loads
			expect(items(wrapper)).toStrictEqual([
				{ id: "a", text: "A" },
				{ id: "b", theme: "skeleton", image: { icon: "loader" } }
			]);

			await flushPromises();

			expect(get).toHaveBeenLastCalledWith(endpoint, {
				items: ["b"]
			});
			expect(items(wrapper)).toStrictEqual([
				{ id: "a", text: "A" },
				{ id: "b", text: "B" }
			]);
		});

		it("keeps the order of the value", async () => {
			// the items arrive in a different order
			const get = vi
				.spyOn(window.panel.api, "get")
				.mockResolvedValueOnce([{ id: "b" }, { id: "a" }]);

			const wrapper = mount({ value: ["a", "b"] });
			await flushPromises();

			expect(items(wrapper)).toStrictEqual([{ id: "a" }, { id: "b" }]);

			await wrapper.setProps({ value: ["b", "a"] });
			await flushPromises();

			expect(get).toHaveBeenCalledOnce();
			expect(items(wrapper)).toStrictEqual([{ id: "b" }, { id: "a" }]);
		});

		it("matches the items by their uuid", async () => {
			const a = { id: "a", uuid: "page://a" };
			const b = { id: "b", uuid: "page://b" };
			const get = vi.spyOn(window.panel.api, "get").mockResolvedValueOnce([a]);

			const wrapper = mount({ value: ["page://a"] });
			await flushPromises();

			expect(items(wrapper)).toStrictEqual([a]);

			get.mockResolvedValueOnce([b]);
			await wrapper.setProps({ value: ["page://a", "page://b"] });
			await flushPromises();

			expect(get).toHaveBeenLastCalledWith(endpoint, {
				items: ["page://b"]
			});
			expect(items(wrapper)).toStrictEqual([a, b]);
		});
	});

	// methods
	describe("onSort()", () => {
		it("emits the uuids or ids of the sorted items", () => {
			const wrapper = mount();
			wrapper
				.findComponent(Collection)
				.vm.$emit("sort", [{ id: "b", uuid: "page://b" }, { id: "a" }]);

			expect(wrapper.emitted("input")).toStrictEqual([[["page://b", "a"]]]);
		});
	});

	describe("remove()", () => {
		it("removes the item of the clicked button", async () => {
			vi.spyOn(window.panel.api, "get").mockResolvedValueOnce([
				{ id: "a" },
				{ id: "b" },
				{ id: "c" }
			]);

			const wrapper = mount({ value: ["a", "b", "c"] });
			await flushPromises();
			await wrapper
				.findComponent(Collection)
				.findAllComponents(Button)[1]
				.trigger("click");

			expect(wrapper.emitted("input")).toStrictEqual([[["a", "c"]]]);
		});
	});

	describe("removeById()", () => {
		it("removes all given ids from the value", () => {
			vi.spyOn(window.panel.api, "get").mockResolvedValueOnce([]);
			const wrapper = mount({ value: ["a", "file://b", "c"] });
			wrapper.vm.removeById("a", "file://b");
			expect(wrapper.emitted("input")).toStrictEqual([[["c"]]]);
		});

		it("does not emit when nothing has been removed", () => {
			vi.spyOn(window.panel.api, "get").mockResolvedValueOnce([]);
			const wrapper = mount({ value: ["a", "b"] });
			wrapper.vm.removeById("c");
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});
});
