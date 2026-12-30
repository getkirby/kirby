import {
	beforeEach,
	describe,
	expect,
	it,
	vi,
	type MockInstance
} from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Collection from "@/components/Collection/Collection.vue";
import Field from "../Field.vue";
import PageListField from "./PageListField.vue";

let dropdown: MockInstance;
let get: MockInstance;

const state = {
	add: true,
	models: [],
	pagination: { limit: 20, offset: 0, page: 1, total: 0 },
	sortable: true
};

function page(id: string, permissions = {}) {
	return {
		id,
		link: `pages/${id}`,
		permissions: {
			changeStatus: true,
			delete: true,
			sort: true,
			...permissions
		},
		status: "listed",
		template: "article",
		text: id
	};
}

/**
 * Lets the field load the given pages
 */
function pages(models: object[], merge = {}) {
	get.mockResolvedValue({
		...state,
		models,
		pagination: { ...state.pagination, total: models.length },
		...merge
	});
}

function mount(props = {}, attrs = {}) {
	return vueMount(PageListField, {
		props: {
			endpoints: { field: "pages/test/fields/children" },
			name: "children",
			...props
		},
		attrs,
		global: { stubs: { "k-collection": true } }
	});
}

function items(wrapper: ReturnType<typeof mount>) {
	return (
		wrapper.findComponent(Collection).props() as {
			items?: {
				[key: string]: unknown;
				buttons: object[];
				flag: { disabled: boolean };
			}[];
		}
	).items!;
}

describe("k-pagelist-field", () => {
	beforeEach(() => {
		// the dropdown of each page
		dropdown = vi.spyOn(window.panel.dropdown, "openAsync");
		get = vi.spyOn(window.panel.api, "get").mockResolvedValue(state);
		window.panel.permissions = { pages: { create: true } };
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-modellist-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "pages" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				type: "pages"
			});
		});
	});

	// computed
	describe("canAdd computed", () => {
		it("can add pages with permission", async () => {
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.canAdd).toBe(true);
		});

		it("cannot add pages without permission", async () => {
			window.panel.permissions.pages.create = false;
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.canAdd).toBe(false);
		});

		it("cannot add pages when the field does not allow it", async () => {
			pages([], { add: false });
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.canAdd).toBe(false);
		});
	});

	describe("icon computed", () => {
		it("is page", () => {
			const wrapper = mount();
			expect(wrapper.vm.icon).toBe("page");
		});
	});

	describe("items computed", () => {
		it("adds the status flag and data of each page", async () => {
			pages([page("a")]);
			const wrapper = mount();
			await flushPromises();
			const [item] = items(wrapper);
			expect(item.flag).toMatchObject({
				class: "k-page-status-icon-option",
				dialog: "pages/a/changeStatus",
				disabled: false,
				icon: "status-listed"
			});
			expect(item.buttons).toStrictEqual([item.flag]);
			expect(item.data).toStrictEqual({
				"data-id": "a",
				"data-status": "listed",
				"data-template": "article"
			});
			expect(item.options).toBeTypeOf("function");
			expect(dropdown).toHaveBeenCalledWith("pages/a", {
				query: { delete: true, sort: true, view: "list" }
			});
		});

		it("keeps the buttons of a page after the flag", async () => {
			pages([{ ...page("a"), buttons: [{ icon: "heart" }] }]);
			const wrapper = mount();
			await flushPromises();
			expect(items(wrapper)[0].buttons[1]).toStrictEqual({ icon: "heart" });
		});

		it("disables the flag without permission to change the status", async () => {
			pages([page("a", { changeStatus: false })]);
			const wrapper = mount();
			await flushPromises();
			expect(items(wrapper)[0].flag.disabled).toBe(true);
		});

		it("keeps pages from being deleted at the min", async () => {
			pages([page("a"), page("b")]);
			const wrapper = mount({ min: 2 });
			await flushPromises();
			expect(items(wrapper)[0].deletable).toBe(false);
			expect(dropdown).toHaveBeenCalledWith("pages/a", {
				query: expect.objectContaining({ delete: false })
			});
		});

		it("keeps pages without permission from being sorted", async () => {
			pages([page("a", { sort: false })]);
			const wrapper = mount();
			await flushPromises();
			expect(items(wrapper)[0].sortable).toBe(false);
		});
	});

	// methods
	describe("onAdd()", () => {
		it("opens the create dialog", async () => {
			const open = vi
				.spyOn(window.panel.dialog, "open")
				.mockResolvedValue(window.panel.dialog.state());
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAdd();
			expect(open).toHaveBeenCalledWith("pages/test/fields/children/create");
		});

		it("opens nothing without permission", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			window.panel.permissions.pages.create = false;
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAdd();
			expect(open).not.toHaveBeenCalled();
		});
	});

	describe("onChange()", () => {
		it.each([["added"], ["moved"]])(
			"lists the %s page at its new position",
			async (type) => {
				const changeStatus = vi
					.spyOn(window.panel.api.pages, "changeStatus")
					.mockResolvedValue({});
				pages([page("a"), page("b")], {
					pagination: { ...state.pagination, offset: 20, total: 22 }
				});
				const wrapper = mount();
				await flushPromises();
				await wrapper.vm.onChange({
					[type]: { element: page("b"), newIndex: 0 }
				});
				expect(changeStatus).toHaveBeenCalledWith("b", "listed", 21);
			}
		);

		it("ignores removed pages", async () => {
			const changeStatus = vi.spyOn(window.panel.api.pages, "changeStatus");
			const wrapper = mount();
			await flushPromises();
			await wrapper.vm.onChange({ removed: { element: page("a") } });
			expect(changeStatus).not.toHaveBeenCalled();
		});
	});

	describe("refreshEvents()", () => {
		it("reloads the pages after page changes", async () => {
			const on = vi.spyOn(window.panel.events, "on");
			const wrapper = mount();
			await flushPromises();
			for (const event of wrapper.vm.refreshEvents()) {
				expect(on).toHaveBeenCalledWith(event, wrapper.vm.onRefresh);
			}
			expect(wrapper.vm.refreshEvents()).toContain("page.changeStatus");
		});
	});
});
