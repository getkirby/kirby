import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import { h, nextTick } from "vue";
import Table from "@/components/Layout/Table.vue";
import Draggable from "@/components/Misc/Draggable.vue";
import Item from "./Item.vue";
import Items from "./Items.vue";

function items() {
	return [
		{ id: "a", link: "/pages/a", text: "A" },
		{ link: "/pages/b", text: "B", uuid: "page://b" },
		{ _id: 3, text: "C" }
	];
}

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Items, {
		props: { items: items(), ...props },
		attrs,
		slots
	});
}

function rendered(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(Item);
}

describe("k-items", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Draggable, "k-items");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders an item per entry in a draggable list", () => {
			const wrapper = mount();
			expect(wrapper.classes()).toContain("k-list-items");
			expect(wrapper.attributes()).toMatchObject({
				"data-layout": "list",
				"data-size": "medium"
			});
			expect(wrapper.findComponent(Draggable).props()).toMatchObject({
				handle: true,
				list: items()
			});
			expect(rendered(wrapper)[0].props()).toMatchObject({
				image: {},
				layout: "list",
				link: "/pages/a",
				selectable: true,
				selected: false,
				selecting: false,
				selectmode: "multiple",
				sortable: false,
				text: "A",
				theme: undefined
			});
		});

		it("keeps the id or UUID of an item and adds one otherwise", () => {
			const ids = mount().vm.itemsWithIds.map(
				(item: { id: string }) => item.id
			);
			expect(ids.slice(0, 2)).toStrictEqual(["a", "page://b"]);
			expect(ids[2]).toMatch(/^[a-z0-9-]+$/);
		});
	});

	// props
	describe("image prop", () => {
		it("merges the global options over those of each item", () => {
			const wrapper = mount({
				image: { back: "black", cover: true },
				items: [{ id: "a", image: { back: "white", icon: "page" } }]
			});
			expect(rendered(wrapper)[0].props()).toMatchObject({
				image: { back: "black", cover: true, icon: "page" }
			});
		});

		it("hides all images", () => {
			const wrapper = mount({
				image: false,
				items: [{ id: "a", image: { icon: "page" } }]
			});
			expect(rendered(wrapper)[0].props()).toMatchObject({ image: false });
		});

		it("hides the image of a single item", () => {
			const wrapper = mount({ items: [{ id: "a", image: false }] });
			expect(rendered(wrapper)[0].props()).toMatchObject({ image: false });
		});
	});

	describe("items prop", () => {
		it("keeps the elements of reordered items", async () => {
			const list = [{ id: "a" }, { id: "b" }, { id: "c" }];
			const wrapper = mount({ items: list });
			const before = rendered(wrapper).map((item) => item.element);
			await wrapper.setProps({ items: [list[2], list[0], list[1]] } as never);
			const after = rendered(wrapper).map((item) => item.element);
			expect(after.map((element) => before.indexOf(element))).toStrictEqual([
				2, 0, 1
			]);
		});

		it("shows the new order of a list that is not reactive", async () => {
			const list = [{ id: "a" }, { id: "b" }, { id: "c" }];
			// props of a mounted component are always reactive,
			// so the list has to come from a parent
			const wrapper = vueMount({
				render: () => h(Items, { items: list, sortable: true })
			});
			const before = [...wrapper.element.children];

			// what `k-draggable` does when an item is dropped
			const draggable = wrapper.findComponent(Draggable);
			const items = draggable.props("list") as { id: string }[];
			items.push(...items.splice(0, 1));
			await nextTick();
			const after = [...wrapper.element.children];
			expect(after.map((element) => before.indexOf(element))).toStrictEqual([
				1, 2, 0
			]);

			// the list of the parent is still kept in sync
			expect(list.map((item) => item.id)).toStrictEqual(["b", "c", "a"]);
		});
	});

	describe("default slot", () => {
		it("keeps the elements of items without an id", async () => {
			const list = () => [{ text: "A" }, { text: "B" }];
			const wrapper = mount({ items: list() }, {}, { default: "<input>" });
			const input = wrapper.element.firstElementChild;
			await wrapper.setProps({ items: [...list(), { text: "C" }] } as never);
			expect(wrapper.element.children.length).toBe(3);
			expect(wrapper.element.firstElementChild === input).toBe(true);
		});
	});

	describe("layout prop", () => {
		it("renders the layout", () => {
			const wrapper = mount({ layout: "cards" });
			expect(wrapper.classes()).toContain("k-cards-items");
			expect(wrapper.attributes("data-layout")).toBe("cards");
			expect(rendered(wrapper)[0].props()).toMatchObject({ layout: "cards" });
		});

		it("renders a table", () => {
			const wrapper = mount(
				{
					columns: { title: {} },
					fields: { title: { type: "text" } },
					index: 11,
					layout: "table",
					selected: ["a"],
					selecting: true,
					selectmode: "single",
					sortable: true
				},
				{ class: "custom", style: "--x: 1" }
			);
			const table = wrapper.findComponent(Table);
			expect(table.props()).toMatchObject({
				columns: { title: {} },
				fields: { title: { type: "text" } },
				index: 11,
				rows: items(),
				selected: ["a"],
				selecting: true,
				selectmode: "single",
				sortable: true
			});
			expect(table.classes()).toContain("custom");
			expect(table.attributes("style")).toContain("--x: 1");
			expect(table.element).toBe(wrapper.element);
		});
	});

	describe("link prop", () => {
		it("turns off the links of all items", () => {
			const wrapper = mount({ link: false });
			expect(rendered(wrapper).map((item) => item.props("link"))).toStrictEqual(
				[false, false, false]
			);
		});
	});

	describe("selected prop", () => {
		it("marks the selected items by _id, UUID or id", () => {
			const wrapper = mount({ selected: ["a", "page://b", 3] });
			expect(
				rendered(wrapper).map((item) => item.props("selected"))
			).toStrictEqual([true, true, true]);
		});
	});

	describe("selecting prop", () => {
		it("lets items opt out of selecting", () => {
			const wrapper = mount({
				items: [{ id: "a" }, { id: "b", selectable: false }],
				selecting: true
			});
			expect(
				rendered(wrapper).map((item) => [
					item.props("selecting"),
					item.props("selectable")
				])
			).toStrictEqual([
				[true, true],
				[true, false]
			]);
		});
	});

	describe("size prop", () => {
		it("sets the card size", () => {
			expect(mount({ size: "small" }).attributes("data-size")).toBe("small");
		});
	});

	describe("sortable prop", () => {
		it("makes the items sortable", () => {
			const wrapper = mount({
				items: [{ id: "a" }, { id: "b", sortable: false }],
				sortable: true
			});
			expect(wrapper.findComponent(Draggable).props("options")).toStrictEqual({
				disabled: false,
				draggable: ".k-draggable-item",
				sort: true
			});
			expect(
				rendered(wrapper).map((item) => [
					item.props("sortable"),
					item.classes("k-draggable-item")
				])
			).toStrictEqual([
				[true, true],
				[false, false]
			]);
		});

		it("disables sorting by default", () => {
			expect(mount().findComponent(Draggable).props("options")).toStrictEqual({
				disabled: true,
				draggable: ".k-draggable-item",
				sort: false
			});
		});
	});

	describe("theme prop", () => {
		it("themes the items that have no theme of their own", () => {
			const wrapper = mount({
				items: [{ id: "a" }, { id: "b", theme: "negative" }],
				theme: "disabled"
			});
			expect(
				rendered(wrapper).map((item) => item.props("theme"))
			).toStrictEqual(["disabled", "negative"]);
		});
	});

	// methods
	describe("onDragStart()", () => {
		it("starts dragging the text of an item", () => {
			const start = vi.spyOn(window.panel.drag, "start");
			const wrapper = mount({ items: [{ dragText: "(link: a)", id: "a" }] });
			rendered(wrapper)[0].vm.$emit("drag", new Event("dragstart"));
			expect(start).toHaveBeenCalledWith("text", "(link: a)");
		});
	});

	describe("onSelect()", () => {
		it("adds an item to the selection", () => {
			const wrapper = mount({ selected: ["a"] });
			wrapper.vm.onSelect(items()[1]);
			expect(wrapper.emitted("select")).toStrictEqual([[["a", "page://b"]]]);
		});

		it("removes a selected item", () => {
			const wrapper = mount({ selected: ["a", "page://b"] });
			wrapper.vm.onSelect(items()[0]);
			expect(wrapper.emitted("select")).toStrictEqual([[["page://b"]]]);
		});

		it("replaces the selection in single mode", () => {
			const wrapper = mount({ selected: ["a"], selectmode: "single" });
			wrapper.vm.onSelect(items()[2]);
			expect(wrapper.emitted("select")).toStrictEqual([[[3]]]);
		});
	});

	// events
	describe("change event", () => {
		it("passes on the changes and the sorting", () => {
			const wrapper = mount();
			const draggable = wrapper.findComponent(Draggable);
			draggable.vm.$emit("change", { moved: {} });
			draggable.vm.$emit("end", { newIndex: 1 });
			expect(wrapper.emitted("change")).toStrictEqual([[{ moved: {} }]]);
			expect(wrapper.emitted("sort")).toStrictEqual([
				[items(), { newIndex: 1 }]
			]);
		});

		it("passes on the events of the table", () => {
			const wrapper = mount({ layout: "table" });
			const table = wrapper.findComponent(Table);
			table.vm.$emit("change", "changed");
			table.vm.$emit("select", ["a"]);
			table.vm.$emit("sort", "sorted");
			table.vm.$emit("option", "remove", items()[0], 0);
			expect(wrapper.emitted("change")).toStrictEqual([["changed"]]);
			expect(wrapper.emitted("select")).toStrictEqual([[["a"]]]);
			expect(wrapper.emitted("sort")).toStrictEqual([["sorted"]]);
			expect(wrapper.emitted("option")).toStrictEqual([
				["remove", items()[0], 0]
			]);
		});
	});

	describe("hover event", () => {
		it("emits the hovered item", async () => {
			const wrapper = mount();
			await rendered(wrapper)[0].trigger("mouseover");
			const [event, item, index] = wrapper.emitted("hover")?.[0] ?? [];
			expect(event).toBeInstanceOf(Event);
			expect(item).toMatchObject({ id: "a" });
			expect(index).toBe(0);
		});
	});

	describe("item event", () => {
		it("emits the clicked item with its index", () => {
			const wrapper = mount();
			rendered(wrapper)[1].vm.$emit("click");
			expect(wrapper.emitted("item")?.[0]).toMatchObject([
				{ text: "B", uuid: "page://b" },
				1
			]);
		});
	});

	describe("option event", () => {
		it("emits the option of an item", () => {
			const wrapper = mount();
			rendered(wrapper)[2].vm.$emit("option", "remove");
			expect(wrapper.emitted("option")?.[0]).toMatchObject([
				"remove",
				{ text: "C" },
				2
			]);
		});
	});

	describe("select event", () => {
		it("toggles the selection of an item", () => {
			const wrapper = mount({ selected: ["a"] });
			rendered(wrapper)[0].vm.$emit("select");
			expect(wrapper.emitted("select")).toStrictEqual([[[]]]);
		});
	});

	// slots
	describe("default slot", () => {
		it("replaces each item", () => {
			const wrapper = mount(
				{},
				{},
				{
					default: `<template #default="{ item, itemIndex }"><p>{{ itemIndex }}: {{ item.text }}</p></template>`
				}
			);
			expect(wrapper.findAll("p").map((p) => p.text())).toStrictEqual([
				"0: A",
				"1: B",
				"2: C"
			]);
			expect(rendered(wrapper)).toHaveLength(0);
		});
	});

	describe("options slot", () => {
		it("renders the options of each item", () => {
			const wrapper = mount(
				{},
				{},
				{
					options: `<template #options="{ item, index }"><i>{{ index }}{{ item.text }}</i></template>`
				}
			);
			expect(
				rendered(wrapper).map((item) => item.find("i").text())
			).toStrictEqual(["0A", "1B", "2C"]);
		});

		it("renders the options of each table row", () => {
			const wrapper = mount(
				{ layout: "table" },
				{},
				{
					options: `<template #options="{ item, index }"><i>{{ index }}{{ item.text }}</i></template>`
				}
			);
			expect(wrapper.findComponent(Table).find("i").text()).toBe("0A");
		});
	});
});
