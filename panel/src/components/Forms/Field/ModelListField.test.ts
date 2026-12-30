import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	vi,
	type MockInstance
} from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import { nextTick } from "vue";
import Collection from "@/components/Collection/Collection.vue";
import Field from "../Field.vue";
import ModelListField from "./ModelListField.vue";

let dropdown: MockInstance;
let emit: MockInstance;
let get: MockInstance;

const state = {
	columns: { title: { label: "Title", type: "url" } },
	models: [],
	pagination: { limit: 20, offset: 0, page: 1, total: 0 },
	sortable: true
};

function model(id: string, permissions = {}) {
	return {
		id,
		link: `pages/${id}`,
		permissions: { delete: true, sort: true, ...permissions },
		template: "default",
		text: id
	};
}

/**
 * Lets the field load the given entries
 */
function entries(models: object[], merge = {}) {
	get.mockResolvedValue({
		...state,
		models,
		pagination: { ...state.pagination, total: models.length },
		...merge
	});
}

function mount(props = {}, attrs = {}) {
	return vueMount(ModelListField, {
		props: {
			endpoints: { field: "pages/test/fields/drafts" },
			name: "drafts",
			...props
		},
		attrs,
		global: {
			stubs: { "k-collection": true }
		}
	});
}

/**
 * The entries passed to the collection
 */
function items(wrapper: ReturnType<typeof mount>) {
	return (
		wrapper.findComponent(Collection).props() as {
			items?: { selectable: boolean; sortable: boolean }[];
		}
	).items!;
}

/**
 * Mounts the field with the sort handle of entry `a`
 * in focus, as if it was just used to sort the list
 */
async function sorting() {
	// saving neither reloads the field nor shows a notification
	emit.mockImplementation(() => {});
	vi.spyOn(window.panel.notification, "success").mockImplementation(
		() => ({}) as never
	);
	const wrapper = mount();
	await flushPromises();
	document.body.append(wrapper.element);
	wrapper.element.insertAdjacentHTML(
		"beforeend",
		`<div data-id="a"><button class="k-sort-handle"></button></div>`
	);
	const handle: HTMLButtonElement = wrapper.element.querySelector("button");
	handle.focus();

	return { handle, wrapper };
}

/**
 * The arguments of the last emitted event. The instance
 * is compared by identity, as enumerating its keys warns.
 */
function lastEmit() {
	return emit.mock.calls.at(-1) ?? [];
}

describe("k-model-list-field", () => {
	beforeEach(() => {
		// the dropdown of each entry
		dropdown = vi.spyOn(window.panel.dropdown, "openAsync");
		emit = vi.spyOn(window.panel.events, "emit");
		get = vi.spyOn(window.panel.api, "get").mockResolvedValue(state);
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-modellist-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// computed
	describe("items computed", () => {
		it("passes the entries with their dropdown to the collection", async () => {
			entries([model("a")]);
			const wrapper = mount();
			await flushPromises();

			expect(items(wrapper)).toStrictEqual([
				{
					...model("a"),
					data: { "data-id": "a", "data-template": "default" },
					options: expect.any(Function),
					selectable: false,
					sortable: true
				}
			]);
			expect(dropdown).toHaveBeenCalledWith("pages/a", {
				query: { delete: true, sort: true, view: "list" }
			});
		});

		it("keeps entries from being deleted at the min", async () => {
			entries([model("a"), model("b")]);
			mount({ min: 2 });
			await flushPromises();

			expect(dropdown).toHaveBeenCalledWith("pages/a", {
				query: expect.objectContaining({ delete: false })
			});
		});

		it("keeps entries without permission from being deleted", async () => {
			entries([model("a", { delete: false })]);
			mount();
			await flushPromises();

			expect(dropdown).toHaveBeenCalledWith("pages/a", {
				query: expect.objectContaining({ delete: false })
			});
		});

		it("makes deletable entries selectable while selecting", async () => {
			entries([model("a"), model("b", { delete: false })]);
			const wrapper = mount({ batch: true });
			await flushPromises();

			expect(items(wrapper)[0].selectable).toBe(false);

			wrapper.vm.startSelecting();
			await nextTick();

			expect(items(wrapper)[0].selectable).toBe(true);
			expect(items(wrapper)[1].selectable).toBe(false);
		});

		it("makes entries with permission sortable", async () => {
			entries([model("a"), model("b", { sort: false })]);
			const wrapper = mount();
			await flushPromises();

			expect(items(wrapper)[0].sortable).toBe(true);
			expect(items(wrapper)[1].sortable).toBe(false);
			expect(dropdown).toHaveBeenCalledWith("pages/b", {
				query: expect.objectContaining({ sort: false })
			});
		});

		it("makes no entry sortable while the list is not sortable", async () => {
			entries([model("a")], { sortable: false });
			const wrapper = mount();
			await flushPromises();

			expect(items(wrapper)[0].sortable).toBe(false);
			expect(dropdown).toHaveBeenCalledWith("pages/a", {
				query: expect.objectContaining({ sort: false })
			});
		});
	});

	// watch
	describe("$panel.language.code watcher", () => {
		afterEach(() => {
			vi.useRealTimers();
		});

		it("reloads the entries", async () => {
			mount();
			await flushPromises();

			vi.useFakeTimers();

			window.panel.language.code = "de";
			await vi.advanceTimersByTimeAsync(1);

			expect(get).toHaveBeenCalledTimes(2);
		});
	});

	describe("$panel.view.timestamp watcher", () => {
		afterEach(() => {
			vi.useRealTimers();
		});

		it("reloads the entries", async () => {
			mount();
			await flushPromises();

			vi.useFakeTimers();

			// e.g. after `$panel.view.reload()`
			window.panel.view.timestamp = 2;
			await vi.advanceTimersByTimeAsync(1);

			expect(get).toHaveBeenCalledTimes(2);
		});

		it("triggers a single reload together with a new language", async () => {
			mount();
			await flushPromises();

			vi.useFakeTimers();

			// a new view state for another language
			window.panel.language.code = "de";
			window.panel.view.timestamp = 2;
			await vi.advanceTimersByTimeAsync(1);

			expect(get).toHaveBeenCalledTimes(2);
		});
	});

	describe("endpoints.field watcher", () => {
		afterEach(() => {
			vi.useRealTimers();
		});

		it("reloads the entries from the new endpoint", async () => {
			const wrapper = mount();
			await flushPromises();

			vi.useFakeTimers();

			// the slug of the parent page changed
			await wrapper.setProps({
				endpoints: { field: "pages/new-slug/fields/drafts" }
			});
			await vi.advanceTimersByTimeAsync(1);

			expect(get).toHaveBeenCalledTimes(2);
			expect(get).toHaveBeenLastCalledWith("pages/new-slug/fields/drafts", {
				page: 1,
				searchterm: null
			});
		});

		it("does not reload for the same endpoint", async () => {
			const wrapper = mount();
			await flushPromises();

			vi.useFakeTimers();

			await wrapper.setProps({
				endpoints: { field: "pages/test/fields/drafts" }
			});
			await vi.advanceTimersByTimeAsync(1);

			expect(get).toHaveBeenCalledOnce();
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		it("fetches its entries once it is mounted", async () => {
			const wrapper = mount();

			// no page, so the server can start on the `page` prop
			expect(get).toHaveBeenCalledWith("pages/test/fields/drafts", {
				page: null,
				searchterm: null
			});

			await flushPromises();

			expect(wrapper.vm.state).toStrictEqual(state);
			expect(wrapper.vm.isLoading).toBe(false);
		});

		it("shows a loading empty state until the entries arrive", async () => {
			const wrapper = mount({ max: 3, min: 1 });
			const collection = wrapper.findComponent(Collection);
			const validator = wrapper.find("k-validator");

			expect(collection.props()).toMatchObject({ items: [] });
			expect(collection.props("empty")).toStrictEqual({
				icon: "loader",
				text: "loading"
			});

			// the entries are unknown, so the list cannot be validated yet
			expect(validator.attributes()).toStrictEqual({ count: "0" });

			await flushPromises();

			expect(collection.props("empty")).toStrictEqual({
				icon: "box",
				text: "models.empty"
			});
			expect(validator.attributes()).toStrictEqual({
				count: "0",
				max: "3",
				min: "1"
			});
		});

		it("keeps the columns from the props while loading", async () => {
			const columns = { title: { label: "Title" } };
			const wrapper = mount({ columns });

			expect(wrapper.vm.state.columns).toStrictEqual(columns);

			await flushPromises();

			// the loaded columns carry the resolved types
			expect(wrapper.vm.state.columns).toStrictEqual(state.columns);
		});

		it("reports a failing load", async () => {
			const error = new Error("Nope");
			get.mockRejectedValue(error);
			const report = vi.spyOn(window.panel, "error");

			const wrapper = mount();
			await flushPromises();

			expect(report).toHaveBeenCalledWith(error);
			expect(wrapper.vm.isLoading).toBe(false);
			expect(wrapper.vm.isProcessing).toBe(false);

			// the list must not look empty when it could not be loaded
			expect(wrapper.vm.emptyProps).toStrictEqual({
				icon: "alert",
				text: "Nope"
			});
		});
	});

	// methods
	describe("reload()", () => {
		it("keeps the page of the current state", async () => {
			get.mockResolvedValue({
				...state,
				pagination: { ...state.pagination, page: 3 }
			});

			const wrapper = mount();
			await flushPromises();
			await wrapper.vm.reload();

			expect(get).toHaveBeenLastCalledWith("pages/test/fields/drafts", {
				page: 3,
				searchterm: null
			});
		});

		it("replaces the state with a fresh one", async () => {
			const wrapper = mount();
			await flushPromises();

			const reloaded = { ...state, pagination: { page: 2, total: 25 } };
			get.mockResolvedValue(reloaded);

			await wrapper.vm.reload({ page: 2 });

			expect(get).toHaveBeenLastCalledWith("pages/test/fields/drafts", {
				page: 2,
				searchterm: null
			});
			expect(wrapper.vm.state).toStrictEqual(reloaded);
		});

		it("puts the focus back on the sort handle it was sorted with", async () => {
			const { handle, wrapper } = await sorting();

			// the handle is gone while the list is saving
			await wrapper.vm.request(async () => handle.blur());
			await wrapper.vm.reload();

			expect(document.activeElement).toBe(handle);
		});

		it("leaves the focus where it went in the meantime", async () => {
			const { wrapper } = await sorting();
			const input = document.createElement("input");
			document.body.append(input);

			await wrapper.vm.request(async () => input.focus());
			await wrapper.vm.reload();

			expect(document.activeElement).toBe(input);
		});

		it("ignores the sort handles of other lists", async () => {
			const { wrapper } = await sorting();
			document.body.insertAdjacentHTML(
				"beforeend",
				`<div data-id="a"><button class="k-sort-handle"></button></div>`
			);
			const other = document.body.lastElementChild?.firstElementChild;
			(other as HTMLElement).focus();

			await wrapper.vm.request(async () => (other as HTMLElement).blur());
			await wrapper.vm.reload();

			expect(document.activeElement).toBe(document.body);
		});

		it("puts the focus back only once", async () => {
			const { handle, wrapper } = await sorting();

			await wrapper.vm.request(async () => handle.blur());
			await wrapper.vm.reload();
			handle.blur();
			await wrapper.vm.reload();

			expect(document.activeElement).toBe(document.body);
		});
	});

	describe("reorder()", () => {
		it("shows the new order before the server confirms it", async () => {
			entries([model("a"), model("b"), model("c")]);
			const wrapper = mount();
			await flushPromises();
			const [a, b, c] = items(wrapper);
			wrapper.vm.reorder([b, c, a]);
			await nextTick();
			expect(items(wrapper)).toMatchObject([
				{ id: "b" },
				{ id: "c" },
				{ id: "a" }
			]);
		});

		it("passes the sorted entries on", async () => {
			entries([model("a"), model("b")]);
			const wrapper = mount();
			await flushPromises();
			const onSort = vi.spyOn(wrapper.vm, "onSort");
			const [a, b] = items(wrapper);
			wrapper.vm.reorder([b, a]);
			expect(onSort).toHaveBeenCalledExactlyOnceWith([b, a]);
		});

		it("brings the old order back when neither saving nor reloading works", async () => {
			entries([model("a"), model("b"), model("c")]);
			const report = vi
				.spyOn(window.panel, "error")
				.mockImplementation(() => {});
			const wrapper = mount();
			await flushPromises();
			const [a, b, c] = items(wrapper);
			const offline = new Error("Offline");
			get.mockRejectedValue(offline);

			// pages are saved before the list is told about the new order
			const request = wrapper.vm.request(() => Promise.reject(offline));
			wrapper.vm.reorder([b, c, a]);
			await request;
			await wrapper.vm.reload();

			expect(report).toHaveBeenCalledWith(offline);
			expect(items(wrapper)).toMatchObject([
				{ id: "a" },
				{ id: "b" },
				{ id: "c" }
			]);
		});

		it("keeps the new order once it is saved", async () => {
			entries([model("a"), model("b")]);
			emit.mockImplementation(() => {});
			vi.spyOn(window.panel, "error").mockImplementation(() => {});
			const wrapper = mount();
			await flushPromises();
			const [a, b] = items(wrapper);
			wrapper.vm.reorder([b, a]);
			await wrapper.vm.request(async () => {});

			// a later request that fails has nothing to do with the order
			await wrapper.vm.request(() => Promise.reject(new Error("Nope")));
			expect(items(wrapper)).toMatchObject([{ id: "b" }, { id: "a" }]);
		});
	});

	// events
	describe("click event", () => {
		it("calls the listener once", async () => {
			const handler = vi.fn();
			const wrapper = mount({}, { onClick: handler });
			await wrapper.trigger("click");

			expect(handler).toHaveBeenCalledOnce();
		});
	});

	describe("field.loaded event", () => {
		it("is emitted once the entries have arrived", async () => {
			const wrapper = mount();

			expect(emit).not.toHaveBeenCalled();

			await flushPromises();

			expect(emit).toHaveBeenCalledTimes(1);
			expect(lastEmit()[0]).toBe("field.loaded");
			expect(lastEmit()[1]).toBe(wrapper.vm);
		});

		it("is emitted again after a reload", async () => {
			const wrapper = mount();
			await flushPromises();
			await wrapper.vm.reload();

			// once after the initial load, once after the reload
			expect(emit).toHaveBeenCalledTimes(2);
			expect(lastEmit()[0]).toBe("field.loaded");
			expect(lastEmit()[1]).toBe(wrapper.vm);
		});

		it("is emitted even when the load fails", async () => {
			get.mockRejectedValue(new Error("Nope"));

			const wrapper = mount();
			await flushPromises();

			expect(emit).toHaveBeenCalledOnce();
			expect(lastEmit()[0]).toBe("field.loaded");
			expect(lastEmit()[1]).toBe(wrapper.vm);
		});
	});

	describe.each([
		["focus", "onFocus"],
		["input", "onInput"],
		["submit", "onSubmit"]
	])("%s event", (event, listener) => {
		it("does not call the listener of the form", async () => {
			const handler = vi.fn();
			const wrapper = mount({}, { [listener]: handler });
			await wrapper.trigger(event);

			expect(handler).not.toHaveBeenCalled();
		});
	});

	describe("model.update event", () => {
		afterEach(() => {
			vi.useRealTimers();
		});

		it("is listened to while mounted", async () => {
			const on = vi.spyOn(window.panel.events, "on");
			const off = vi.spyOn(window.panel.events, "off");
			const wrapper = mount();
			await flushPromises();

			const handler = wrapper.vm.onRefresh;
			expect(on).toHaveBeenCalledWith("model.update", handler);
			expect(off).not.toHaveBeenCalled();

			wrapper.unmount();

			// any other handler would leave the registered one listening
			expect(off).toHaveBeenCalledWith("model.update", handler);
		});

		it("triggers a single reload when fired in quick succession", async () => {
			mount();
			await flushPromises();
			get.mockClear();

			vi.useFakeTimers();

			// a dialog that answers with two events is worth one reload
			window.panel.events.emit("model.update");
			window.panel.events.emit("model.update");

			await vi.advanceTimersByTimeAsync(1);

			expect(get).toHaveBeenCalledOnce();
		});

		it("does not reload when the view redirects", async () => {
			mount();
			await flushPromises();
			get.mockClear();

			vi.useFakeTimers();

			// the new view hands the field its new endpoint
			window.panel.events.emit("model.update", { redirect: "/pages/new-slug" });

			await vi.advanceTimersByTimeAsync(1);

			expect(get).not.toHaveBeenCalled();
		});

		it("does not reload when the view reloads", async () => {
			mount();
			await flushPromises();
			get.mockClear();

			vi.useFakeTimers();

			// the reloaded view refreshes the field with its new timestamp
			window.panel.events.emit("model.update", { reload: true });

			await vi.advanceTimersByTimeAsync(1);

			expect(get).not.toHaveBeenCalled();
		});
	});
});
