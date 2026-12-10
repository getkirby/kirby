import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Scrollable from "@/components/Layout/Scrollable.vue";
import TableCell from "@/components/Layout/TableCell.vue";
import Pagination from "@/components/Navigation/Pagination.vue";
import Text from "@/components/Text/Text.vue";
import Collection from "./Collection.vue";
import Empty from "./Empty.vue";
import Items from "./Items.vue";

const items = [
	{ id: "a", text: "A" },
	{ id: "b", text: "B" }
];

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Collection, {
		props: { items, ...props },
		attrs,
		slots
	});
}

// items as table, for its header and cell events
function table(props = {}) {
	return mount({
		columns: { text: { label: "Text" } },
		layout: "table",
		...props
	});
}

describe("k-collection", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-collection");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders the items", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-collection-body").element.tagName).toBe("DIV");
			expect(wrapper.findComponent(Items).props()).toMatchObject({
				columns: {},
				fields: {},
				index: 1,
				items,
				layout: "list",
				link: true,
				selected: [],
				selecting: false,
				selectmode: "multiple",
				size: "medium",
				sortable: false,
				theme: undefined
			});
		});

		it("has no footer without help and pagination", () => {
			expect(mount().find(".k-collection-footer").exists()).toBe(false);
		});
	});

	// props
	describe("empty prop", () => {
		it("shows the empty state without items", () => {
			const wrapper = mount({
				empty: { icon: "page", text: "No pages yet" },
				items: [],
				layout: "cards"
			});
			expect(wrapper.findComponent(Items).exists()).toBe(false);
			expect(wrapper.findComponent(Empty).props()).toMatchObject({
				icon: "page",
				layout: "cards",
				text: "No pages yet"
			});
		});
	});

	describe("help prop", () => {
		it("shows the help below the items", () => {
			const wrapper = mount({ help: "Some help" });
			const help = wrapper.findComponent(Text);
			expect(help.classes()).toContain("k-help");
			expect(help.classes()).toContain("k-collection-help");
			expect(help.props()).toMatchObject({ text: "Some help" });
		});
	});

	describe("index prop", () => {
		it("numbers the items from the index", () => {
			const wrapper = mount({ index: 5 });
			expect(wrapper.findComponent(Items).props()).toMatchObject({
				index: 5
			});
		});
	});

	describe("pagination prop", () => {
		it("paginates the items", () => {
			const wrapper = mount({
				pagination: { limit: 2, offset: 2, page: 2, total: 5 }
			});
			expect(wrapper.findComponent(Pagination).props()).toMatchObject({
				details: true,
				limit: 2,
				page: 2,
				total: 5
			});
		});

		it("numbers the items from the offset", () => {
			const wrapper = mount({
				pagination: { limit: 2, offset: 2, page: 2, total: 5 }
			});
			expect(wrapper.findComponent(Items).props()).toMatchObject({
				index: 3
			});
		});

		it("hides the pagination for a single page", () => {
			const wrapper = mount({ pagination: { limit: 10, total: 5 } });
			expect(wrapper.findComponent(Pagination).exists()).toBe(false);
		});

		it("hides the pagination for a single page by the default limit", () => {
			const wrapper = mount({ pagination: { total: 5 } });
			expect(wrapper.findComponent(Pagination).exists()).toBe(false);
		});

		it("shows the pagination for more items than the default limit", () => {
			const wrapper = mount({ pagination: { total: 11 } });
			expect(wrapper.findComponent(Pagination).props("limit")).toBe(10);
		});

		it("hides the pagination on request", () => {
			const wrapper = mount({
				pagination: { hide: true, limit: 2, total: 5 }
			});
			expect(wrapper.findComponent(Pagination).exists()).toBe(false);
		});

		it("has no pagination by default", () => {
			expect(mount().findComponent(Pagination).exists()).toBe(false);
		});
	});

	describe("scrollable prop", () => {
		it("scrolls the items", () => {
			const wrapper = mount({ scrollable: true });
			expect(wrapper.attributes("data-scrollable")).toBe("true");
			expect(wrapper.findComponent(Scrollable).classes()).toContain(
				"k-collection-body"
			);
		});
	});

	// methods
	describe("listeners()", () => {
		it("lets the empty state be without empty listener", async () => {
			const onClick = vi.fn();
			const wrapper = mount({ items: [] });
			wrapper.element.addEventListener("click", onClick);
			await wrapper.findComponent(Empty).trigger("click");
			expect(onClick).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("change event", () => {
		it("passes on the events of the items", () => {
			const wrapper = mount();
			const component = wrapper.findComponent(Items);
			component.vm.$emit("change", "changed");
			component.vm.$emit("item", items[1], 1);
			component.vm.$emit("select", ["a"]);
			component.vm.$emit("sort", "sorted");
			expect(wrapper.emitted("change")).toStrictEqual([["changed"]]);
			expect(wrapper.emitted("item")).toStrictEqual([[items[1], 1]]);
			expect(wrapper.emitted("select")).toStrictEqual([[["a"]]]);
			expect(wrapper.emitted("sort")).toStrictEqual([["sorted"]]);
		});
	});

	describe("empty event", () => {
		it("emits empty on a click of the empty state", async () => {
			const onEmpty = vi.fn();
			const onClick = vi.fn();
			const wrapper = mount({ items: [] }, { onEmpty });
			wrapper.element.addEventListener("click", onClick);
			await wrapper.findComponent(Empty).trigger("click");
			expect(onEmpty).toHaveBeenCalledOnce();
			expect(onClick).not.toHaveBeenCalled();
		});

		it("emits empty when the listener is added after the first render", async () => {
			const onEmpty = vi.fn();
			const wrapper = mount({ items: [] });
			await wrapper.setProps({ onEmpty });
			await wrapper.findComponent(Empty).trigger("click");
			expect(onEmpty).toHaveBeenCalledOnce();
		});
	});

	describe("header event", () => {
		it("passes on the header of the table", async () => {
			const column = { label: "Text", sorted: false };
			const wrapper = table({ columns: { text: column } });
			await wrapper.find('th[data-column-id="text"] button').trigger("click");
			expect(wrapper.emitted("header")).toStrictEqual([
				[{ column, columnIndex: "text" }]
			]);
		});
	});

	describe("item event", () => {
		it("adds the column to the item of a table cell click", async () => {
			const wrapper = table();
			await wrapper.findAllComponents(TableCell)[1].trigger("click");
			expect(wrapper.emitted("item")).toStrictEqual([[items[1], 1, "text"]]);
		});

		it("emits the item of an unselectable row while selecting", async () => {
			const wrapper = table({
				items: [{ id: "a", text: "A", selectable: false }],
				selecting: true
			});
			await wrapper.findComponent(TableCell).trigger("click");
			expect(wrapper.emitted("item")).toHaveLength(1);
			expect(wrapper.emitted("select")).toBeUndefined();
		});
	});

	describe("option event", () => {
		it("emits the option of an item as action and option", () => {
			const wrapper = mount();
			wrapper.findComponent(Items).vm.$emit("option", "remove", items[0], 0);
			expect(wrapper.emitted("action")).toStrictEqual([
				["remove", items[0], 0]
			]);
			expect(wrapper.emitted("option")).toStrictEqual([
				["remove", items[0], 0]
			]);
		});
	});

	describe("paginate event", () => {
		it("passes on the pagination", () => {
			const wrapper = mount({ pagination: { limit: 1, total: 2 } });
			wrapper.findComponent(Pagination).vm.$emit("paginate", { page: 2 });
			expect(wrapper.emitted("paginate")).toStrictEqual([[{ page: 2 }]]);
		});
	});

	describe("select event", () => {
		it("toggles the selection for a table cell click while selecting", async () => {
			const wrapper = table({ selecting: true });
			await wrapper.findAllComponents(TableCell)[1].trigger("click");
			expect(wrapper.emitted("item")).toBeUndefined();
			expect(wrapper.emitted("select")).toStrictEqual([[["b"]]]);
		});
	});

	// slots
	describe("options slot", () => {
		it("renders the options of each item", () => {
			const wrapper = mount(
				{},
				{},
				{
					options: `<template #options="{ item, index }"><i>{{ index }}{{ item.text }}</i></template>`
				}
			);
			expect(wrapper.findComponent(Items).find("i").text()).toBe("0A");
		});
	});
});
