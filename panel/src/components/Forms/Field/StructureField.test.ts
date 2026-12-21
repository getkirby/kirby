import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import { nextTick } from "vue";
import { helper } from "@/helpers";
import Table from "@/components/Layout/Table.vue";
import type { DialogState } from "@/panel/dialog";
import type { DrawerState } from "@/panel/drawer";
import Field from "../Field.vue";
import StructureField from "./StructureField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(StructureField, {
		props: {
			fields: {
				title: { type: "text" },
				label: { type: "text" }
			},
			...props
		},
		attrs
	});
}

/**
 * Submits the dialog the field opened last
 */
function confirm(open: { mock: { calls: unknown[][] } }) {
	(open.mock.calls.at(-1)?.[0] as DialogState).on.submit();
}

function rows(wrapper: ReturnType<typeof mount>) {
	return wrapper.vm.items as Record<string, unknown>[];
}

describe("k-structure-field", () => {
	// the helpers are shared by all tests
	beforeEach(() => {
		vi.spyOn(helper, "uuid").mockReturnValue("uuid");
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-structure-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// computed
	describe("subfields computed", () => {
		it("passes the fields with their own endpoints to the table", () => {
			const wrapper = mount({
				endpoints: { field: "pages/x/fields/items", model: "pages/x" },
				value: [{ title: "A" }]
			});

			expect(wrapper.findComponent(Table).props("fields")).toStrictEqual({
				title: {
					type: "text",
					endpoints: { field: "pages/x/fields/items+title", model: "pages/x" }
				},
				label: {
					type: "text",
					endpoints: { field: "pages/x/fields/items+label", model: "pages/x" }
				}
			});
		});
	});

	// watch
	describe("value watcher", () => {
		it("converts the value to items", () => {
			const wrapper = mount({ value: [{ _id: "a", title: "A" }] });

			expect(wrapper.vm.items).toStrictEqual([{ _id: "a", title: "A" }]);
		});

		it("adds missing ids", () => {
			const wrapper = mount({ value: [{ title: "A" }] });

			expect(wrapper.vm.items).toStrictEqual([{ _id: "uuid", title: "A" }]);
		});

		it("replaces duplicate ids", () => {
			const wrapper = mount({
				value: [
					{ _id: "a", title: "A" },
					{ _id: "a", title: "B" },
					{ _id: "", title: "C" }
				]
			});

			expect(rows(wrapper)).toStrictEqual([
				{ _id: "a", title: "A" },
				{ _id: "uuid", title: "B" },
				{ _id: "uuid", title: "C" }
			]);
		});

		it("keeps the key order of the rows", () => {
			const wrapper = mount({
				value: [{ title: "A", _id: "a" }, { title: "B" }]
			});

			expect(rows(wrapper).map((row) => Object.keys(row))).toStrictEqual([
				["title", "_id"],
				["title", "_id"]
			]);
		});

		it("syncs rows that are updated in place", async () => {
			// a new row gets added in the block drawer and its items
			// are passed on as value to the field in the block preview
			const drawer = mount();
			rows(drawer).push({ _id: "a", title: "", label: "" });

			const preview = mount({ value: drawer.vm.items });

			expect(rows(preview)[0].title).toBe("");

			// the row gets updated in place via the structure drawer
			rows(drawer)[0].title = "Title";
			await nextTick();

			expect(rows(preview)[0].title).toBe("Title");
		});

		it("keeps the selection when its own rows are updated in place", async () => {
			const wrapper = mount();
			const items = rows(wrapper);
			items.push({ _id: "a", title: "A" });

			await wrapper.setProps({ value: items });
			wrapper.vm.startSelecting();
			wrapper.vm.onSelect(["a"]);

			items[0].title = "B";
			await nextTick();

			expect(wrapper.vm.isSelecting).toBe(true);
			expect(wrapper.vm.selected).toStrictEqual(["a"]);
		});

		it("stops selecting when the rows get replaced", async () => {
			const wrapper = mount({ value: [{ _id: "a", title: "A" }] });
			wrapper.vm.startSelecting();

			await wrapper.setProps({ value: [{ _id: "b", title: "B" }] });

			expect(wrapper.vm.isSelecting).toBe(false);
		});

		it("keeps its own items when its own value is passed back", async () => {
			const wrapper = mount();
			const items = rows(wrapper);

			await wrapper.setProps({ value: items });
			items.push({ _id: "a", title: "A" });
			await nextTick();

			expect(wrapper.vm.items).toBe(items);
		});
	});

	// methods
	describe("add()", () => {
		const fields = { title: { type: "text", default: "New" } };
		const value = [{ _id: "a", title: "A" }];

		it("appends a new row and opens it", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ fields, value });
			wrapper.vm.add();

			const row = { _id: "uuid", title: "New" };
			expect(wrapper.emitted("input")).toStrictEqual([[[...value, row]]]);
			expect(open).toHaveBeenCalledWith(
				expect.objectContaining({
					component: "k-structure-drawer",
					props: expect.objectContaining({ value: row })
				})
			);
		});

		it("prepends the new row with the prepend prop", () => {
			const wrapper = mount({ fields, prepend: true, value });
			wrapper.vm.add();

			expect(wrapper.emitted("input")).toStrictEqual([
				[[{ _id: "uuid", title: "New" }, ...value]]
			]);
		});

		it("adds no row when the max is reached", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ fields, max: 1, value });

			expect(wrapper.vm.add()).toBe(false);
			expect(wrapper.emitted("input")).toBeUndefined();
			expect(open).not.toHaveBeenCalled();
		});
	});

	describe("onTableInput()", () => {
		it("emits the rows of the table", () => {
			const wrapper = mount({ value: [{ _id: "a" }, { _id: "b" }] });
			wrapper
				.findComponent(Table)
				.vm.$emit("input", [{ _id: "b" }, { _id: "a" }]);

			expect(wrapper.emitted("input")).toStrictEqual([
				[[{ _id: "b" }, { _id: "a" }]]
			]);
		});

		it("writes the rows of the current page back into all rows", async () => {
			const wrapper = mount({
				limit: 2,
				value: [
					{ _id: "a" },
					{ _id: "b" },
					{ _id: "c" },
					{ _id: "d" },
					{ _id: "e" }
				]
			});
			const table = wrapper.findComponent(Table);
			table.vm.$emit("paginate", { page: 2 });
			await nextTick();

			expect(table.props("rows")).toStrictEqual([{ _id: "c" }, { _id: "d" }]);

			table.vm.$emit("input", [{ _id: "c" }, { _id: "d", title: "D" }]);

			expect(wrapper.emitted("input")).toStrictEqual([
				[
					[
						{ _id: "a" },
						{ _id: "b" },
						{ _id: "c" },
						{ _id: "d", title: "D" },
						{ _id: "e" }
					]
				]
			]);
		});
	});

	describe("open()", () => {
		it("ignores drawer input for a row that is gone", async () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ value: [{ _id: "a", title: "A" }] });

			wrapper.vm.open(rows(wrapper)[0]);
			const { on } = open.mock.calls[0][0] as DrawerState;

			await wrapper.setProps({ value: [{ _id: "b", title: "B" }] });
			on.input({ _id: "a", title: "Edited" });

			expect(rows(wrapper)).toStrictEqual([{ _id: "b", title: "B" }]);
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("passes the position of the row on to the open drawer", async () => {
			const wrapper = mount({ value: [{ _id: "a" }, { _id: "b" }] });
			wrapper.vm.open(rows(wrapper)[0], "title");
			await flushPromises();
			expect(window.panel.drawer.props).toMatchObject({
				next: true,
				prev: false
			});

			await wrapper.setProps({ value: [{ _id: "b" }, { _id: "a" }] });
			expect(window.panel.drawer.props).toMatchObject({
				next: false,
				prev: true
			});
		});
	});

	describe("option()", () => {
		it("duplicates a row with a new id", () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ value: [{ _id: "a", title: "A" }] });
			const table = wrapper.findComponent(Table);
			table.vm.$emit("option", "duplicate", table.props("rows")?.[0]);

			expect(wrapper.emitted("input")).toStrictEqual([
				[
					[
						{ _id: "a", title: "A" },
						{ _id: "uuid", title: "A" }
					]
				]
			]);
			expect(open).toHaveBeenCalledOnce();
		});
	});

	describe("remove()", () => {
		it("removes the row once the dialog is submitted", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const close = vi.spyOn(window.panel.dialog, "close");
			const closeDrawer = vi.spyOn(window.panel.drawer, "close");
			const wrapper = mount({ value: [{ _id: "a" }, { _id: "b" }] });
			const table = wrapper.findComponent(Table);
			table.vm.$emit("option", "remove", table.props("rows")?.[0]);

			expect(wrapper.emitted("input")).toBeUndefined();

			confirm(open);

			expect(wrapper.emitted("input")).toStrictEqual([[[{ _id: "b" }]]]);
			expect(close).toHaveBeenCalledOnce();
			expect(closeDrawer).toHaveBeenCalledOnce();
		});

		it("goes back a page when the last row of a page is removed", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ limit: 1, value: [{ _id: "a" }, { _id: "b" }] });
			const table = wrapper.findComponent(Table);
			table.vm.$emit("paginate", { page: 2 });
			await nextTick();

			table.vm.$emit("option", "remove", table.props("rows")?.[0]);
			confirm(open);
			await nextTick();

			expect(table.props()).toMatchObject({ pagination: { page: 1 } });
			expect(table.props("rows")).toStrictEqual([{ _id: "a" }]);
		});
	});
});
