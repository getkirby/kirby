import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import { h, isReactive, nextTick, reactive, ref, type VNode } from "vue";
import Draggable from "./Draggable.vue";

// the options and callbacks Sortable was created with
type Sortable = {
	option: (name: string, value: unknown) => void;
	options: Record<string, unknown> & {
		[callback: `on${string}`]: (event: unknown, original?: unknown) => unknown;
	};
};

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Draggable, {
		props,
		attrs,
		slots: { default: "<p>A</p><p>B</p><p>C</p>", ...slots },
		attachTo: document.body
	});
}

// drags the child at one index to another one within the list,
// and moves it in the DOM like Sortable before telling the list
function drop(
	wrapper: ReturnType<typeof mount>,
	instance: Sortable,
	oldIndex: number,
	newIndex: number,
	indexes = {}
) {
	const children = [...wrapper.element.children];
	const item = children[oldIndex];
	instance.options.onStart?.({ item } as never);

	if (newIndex > oldIndex) {
		children[newIndex].after(item);
	} else {
		children[newIndex].before(item);
	}

	instance.options.onUpdate?.({
		from: wrapper.element,
		item,
		newIndex,
		oldIndex,
		...indexes
	} as never);
}

// an item for each entry, with a sort handle named after
// the entry that comes after any other content of the item
function items(list: string[], content: (item: string) => VNode[] = () => []) {
	return () =>
		list.map((item) =>
			h("div", { key: item }, [
				...content(item),
				h("button", { class: "k-sort-handle", title: item })
			])
		);
}

// focuses the sort handle named after the item and presses the key
async function press(
	wrapper: ReturnType<typeof mount>,
	item: string,
	key: string,
	init: KeyboardEventInit = {}
) {
	const handle = wrapper.find(`[title="${item}"]`).element as HTMLElement;
	const event = new KeyboardEvent("keydown", {
		key,
		bubbles: true,
		cancelable: true,
		...init
	});
	handle.focus();
	handle.dispatchEvent(event);
	await nextTick();
	return event;
}

// the Sortable instance is created after a dynamic import,
// which can take longer than a tick before the module is cached
async function sortable(wrapper: ReturnType<typeof mount>) {
	await vi.waitUntil(() => wrapper.vm.sortable !== null, { interval: 1 });
	return wrapper.vm.sortable as unknown as Sortable;
}

describe("k-draggable", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-draggable");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("disabled prop", () => {
		it("drops the class", () => {
			expect(mount({ disabled: true }).classes()).not.toContain("k-draggable");
		});

		it("disables sorting", async () => {
			const instance = await sortable(mount({ disabled: true }));
			expect(instance.options.disabled).toBe(true);
		});
	});

	describe("element prop", () => {
		it("renders the element", () => {
			expect(mount({ element: "ul" }).element.tagName).toBe("UL");
		});
	});

	describe("group prop", () => {
		it("sets the group", async () => {
			const instance = await sortable(mount({ group: "blocks" }));
			expect(instance.options.group).toMatchObject({ name: "blocks" });
		});
	});

	describe("handle prop", () => {
		it("uses the sort handle", async () => {
			const instance = await sortable(mount({ handle: true }));
			expect(instance.options.handle).toBe(".k-sort-handle");
		});

		it("uses a custom handle", async () => {
			const instance = await sortable(mount({ handle: ".grip" }));
			expect(instance.options.handle).toBe(".grip");
		});
	});

	describe("move prop", () => {
		it("allows any move without callback", async () => {
			const wrapper = mount();
			const instance = await sortable(wrapper);
			const dragged = wrapper.element.firstElementChild!;
			expect(instance.options.onMove?.({ dragged } as never, {} as never)).toBe(
				true
			);
		});

		it("asks the move callback with the dragged item and the data of both lists", async () => {
			const move = vi.fn(() => false);
			const list = [{ type: "text" }, { type: "image" }];
			const source = mount({ data: { name: "source" }, list, move });
			const target = mount({ data: { name: "target" }, list: [] });
			const instance = await sortable(source);

			// Sortable.js calls the list the item is dragged from
			const item = source.element.children[1];
			instance.options.onStart?.({ item, oldIndex: 1 } as never);

			const event = {
				dragged: item,
				from: source.element,
				to: target.element
			};
			expect(instance.options.onMove?.(event as never, {} as never)).toBe(
				false
			);
			expect(move).toHaveBeenCalledWith({
				...event,
				draggedData: { type: "image" },
				fromData: { name: "source" },
				toData: { name: "target" }
			});
		});

		it("forgets the dragged item when the drag ends", async () => {
			const move = vi.fn(() => true);
			const source = mount({ list: [{ type: "text" }], move });
			const instance = await sortable(source);
			const dragged = source.element.children[0];
			instance.options.onStart?.({ item: dragged, oldIndex: 0 } as never);
			instance.options.onEnd?.({} as never);

			instance.options.onMove?.(
				{ dragged, from: source.element, to: source.element } as never,
				{} as never
			);
			expect(move).toHaveBeenCalledWith(
				expect.objectContaining({ draggedData: null })
			);
		});
	});

	describe("options prop", () => {
		it("overrides the default options", async () => {
			const instance = await sortable(
				mount({ options: { draggable: ".item" } })
			);
			expect(instance.options.draggable).toBe(".item");
		});
	});

	// computed
	describe("dragOptions computed", () => {
		it("creates Sortable with the defaults", async () => {
			const instance = await sortable(mount());
			expect(instance.options).toMatchObject({
				disabled: false,
				draggable: ">*",
				fallbackClass: "k-sortable-fallback",
				fallbackOnBody: true,
				filter: ".k-draggable-footer",
				forceFallback: true,
				ghostClass: "k-sortable-ghost",
				scroll: true
			});
		});
	});

	// watch
	describe("dragOptions watcher", () => {
		it("updates the changed options", async () => {
			const wrapper = mount();
			const instance = await sortable(wrapper);
			const option = vi.spyOn(instance, "option");
			await wrapper.setProps({ disabled: true } as never);
			expect(option).toHaveBeenCalledExactlyOnceWith("disabled", true);
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		it("keeps Sortable out of Vue's reactivity", async () => {
			const instance = await sortable(mount());
			expect(isReactive(instance)).toBe(false);
		});
	});

	describe("beforeUnmount hook", () => {
		it("destroys Sortable", async () => {
			const wrapper = mount();
			const instance = await sortable(wrapper);
			const destroy = vi.spyOn(instance as never, "destroy");
			wrapper.unmount();
			expect(destroy).toHaveBeenCalledOnce();
			expect(wrapper.vm.sortable).toBeNull();
		});

		it("creates no Sortable for a list that is gone", async () => {
			// once loaded, Sortable reaches the next list within a tick
			await sortable(mount());
			const wrapper = mount();
			wrapper.unmount();
			await new Promise((resolve) => setTimeout(resolve));
			expect(wrapper.vm.sortable).toBeNull();
		});
	});

	// methods
	describe("getInstance()", () => {
		it("finds the list of an element", () => {
			const wrapper = mount({ list: [] });
			expect(wrapper.vm.getInstance(wrapper.element)).toBe(wrapper.vm);
		});
	});

	// events
	describe("change event", () => {
		it("moves an item within the list", async () => {
			const list = ["a", "b", "c"];
			const wrapper = mount({ list });
			const instance = await sortable(wrapper);
			drop(wrapper, instance, 0, 2);
			expect(list).toStrictEqual(["b", "c", "a"]);
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ moved: { element: "a", newIndex: 2, oldIndex: 0 } }]
			]);
		});

		it("moves an item within a list with undraggable items", async () => {
			// the draggable indexes skip undraggable items (here: "b"),
			// which are still part of the list
			const list = ["a", "b", "c", "d"];
			const wrapper = mount(
				{ list },
				{},
				{ default: "<p>A</p><p>B</p><p>C</p><p>D</p>" }
			);
			const instance = await sortable(wrapper);
			drop(wrapper, instance, 3, 2, {
				newDraggableIndex: 1,
				oldDraggableIndex: 2
			});
			expect(list).toStrictEqual(["a", "b", "d", "c"]);
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ moved: { element: "d", newIndex: 2, oldIndex: 3 } }]
			]);
		});

		it("leaves moving the element to Vue", async () => {
			const list = ["a", "b", "c"];
			const wrapper = mount({ list });
			const instance = await sortable(wrapper);
			const [a, b, c] = [...wrapper.element.children];
			drop(wrapper, instance, 0, 2);
			expect([...wrapper.element.children]).toStrictEqual([a, b, c]);
		});

		it("copes with a sibling that is removed during the drag", async () => {
			const order = ref(["a", "b", "c", "d"]);
			const wrapper = mount(
				{ list: ["a", "b", "c", "d"] },
				{},
				{
					default: () => order.value.map((item) => h("p", { key: item }, item))
				}
			);
			const instance = await sortable(wrapper);
			const [item] = wrapper.element.children;
			instance.options.onStart?.({ item, oldIndex: 0 } as never);

			// the list refreshes without the item after the dragged one
			wrapper.element.lastElementChild!.after(item);
			order.value = ["a", "c", "d"];
			await wrapper.setProps({ list: ["a", "c", "d"] } as never);

			wrapper.element.lastElementChild!.after(item);
			instance.options.onUpdate?.({
				from: wrapper.element,
				item,
				newIndex: 2,
				oldIndex: 0
			} as never);

			// back in front of the next sibling that is left
			expect(wrapper.text()).toBe("acd");
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ moved: { element: "a", newIndex: 2, oldIndex: 0 } }]
			]);
		});

		it("keeps the order on screen in line with the data", async () => {
			// the owner renders its data and only gets the new
			// order back from the server, like a pages section
			const order = ref(["a", "b", "c"]);
			const wrapper = mount(
				{ list: [...order.value] },
				{},
				{
					default: () => order.value.map((item) => h("p", { key: item }, item))
				}
			);
			const instance = await sortable(wrapper);
			drop(wrapper, instance, 0, 2);

			// the save failed and the old order came back
			order.value = ["a", "b", "c"];
			await nextTick();
			expect(wrapper.text()).toBe("abc");

			order.value = ["c", "a", "b"];
			await nextTick();
			expect(wrapper.text()).toBe("cab");
		});

		it("removes an item moved into another list", async () => {
			const list = ["a", "b", "c"];
			const wrapper = mount({ list });
			const instance = await sortable(wrapper);
			instance.options.onRemove?.({ oldIndex: 1 } as never);
			expect(list).toStrictEqual(["a", "c"]);
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ removed: { element: "b", oldIndex: 1 } }]
			]);
		});

		it("adds an item from another list", async () => {
			const source = mount({ list: ["x", "y"] });
			const list = ["a", "b"];
			const wrapper = mount({ list });
			const instance = await sortable(wrapper);
			const item = source.element.children[1];
			wrapper.element.insertBefore(item, wrapper.element.children[1]);
			instance.options.onAdd?.({
				from: source.element,
				item,
				newIndex: 1,
				oldIndex: 1
			} as never);
			expect(list).toStrictEqual(["a", "y", "b"]);
			expect(item.isConnected).toBe(false);
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ added: { element: "y", newIndex: 1 } }]
			]);
		});

		it("adds an item from a list that is the root of another component", async () => {
			const source = mount({ list: ["x", "y"] });
			// the Panel's global mixin links the element to the outer component
			Object.assign(source.element, { __vue__: { $props: {} } });
			const list = ["a"];
			const wrapper = mount({ list });
			const instance = await sortable(wrapper);
			const item = source.element.children[1];
			wrapper.element.append(item);
			instance.options.onAdd?.({
				from: source.element,
				item,
				newIndex: 1,
				oldIndex: 1
			} as never);
			expect(list).toStrictEqual(["a", "y"]);
		});

		it("leaves a list it doesn't sync alone", async () => {
			const wrapper = mount();
			const instance = await sortable(wrapper);
			drop(wrapper, instance, 0, 1);
			expect(wrapper.emitted("change")).toBeUndefined();
		});
	});

	describe("end event", () => {
		it("stops dragging", async () => {
			const stop = vi.spyOn(window.panel.drag, "stop");
			const wrapper = mount();
			const instance = await sortable(wrapper);
			instance.options.onEnd?.({} as never);
			expect(stop).toHaveBeenCalledOnce();
			expect(wrapper.emitted("end")).toHaveLength(1);
		});
	});

	describe("keydown event", () => {
		it("moves an item down with ArrowDown on its handle", async () => {
			const list = ["a", "b", "c"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list) }
			);
			await press(wrapper, "a", "ArrowDown");
			expect(list).toStrictEqual(["b", "a", "c"]);
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ moved: { element: "a", newIndex: 1, oldIndex: 0 } }]
			]);
			expect(wrapper.emitted("sort")).toHaveLength(1);
			expect(wrapper.emitted("end")).toHaveLength(1);
		});

		it("moves an item up with ArrowUp on its handle", async () => {
			const list = ["a", "b", "c"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list) }
			);
			await press(wrapper, "c", "ArrowUp");
			expect(list).toStrictEqual(["a", "c", "b"]);
		});

		it("emits the same sort and end payload as Sortable", async () => {
			const list = ["a", "b", "c"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list) }
			);
			const item = wrapper.find('[title="a"]').element.parentElement;
			await press(wrapper, "a", "ArrowDown");
			const payload = {
				item,
				from: wrapper.element,
				to: wrapper.element,
				oldIndex: 0,
				newIndex: 1,
				oldDraggableIndex: 0,
				newDraggableIndex: 1
			};
			expect(wrapper.emitted("sort")).toStrictEqual([[payload]]);
			expect(wrapper.emitted("end")).toStrictEqual([[payload]]);
		});

		it("moves the item across items that cannot be sorted", async () => {
			// e.g. a page whose blueprint doesn't allow sorting
			const list = ["a", "locked", "b"];
			const wrapper = mount(
				{ handle: true, list, options: { draggable: ".item" } },
				{},
				{
					default: () =>
						list.map((item) =>
							item === "locked"
								? h("div", { key: item })
								: h("div", { key: item, class: "item" }, [
										h("button", { class: "k-sort-handle", title: item })
									])
						)
				}
			);
			await press(wrapper, "b", "ArrowUp");
			expect(list).toStrictEqual(["b", "a", "locked"]);
			expect(wrapper.emitted("change")).toStrictEqual([
				[{ moved: { element: "b", newIndex: 0, oldIndex: 2 } }]
			]);
			expect(wrapper.emitted("sort")?.[0][0]).toMatchObject({
				oldIndex: 2,
				newIndex: 0,
				oldDraggableIndex: 1,
				newDraggableIndex: 0
			});
		});

		it("accepts Sortable's selectors for children", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list, options: { draggable: ">div" } },
				{},
				{ default: items(list) }
			);
			await press(wrapper, "a", "ArrowDown");
			expect(list).toStrictEqual(["b", "a"]);
		});

		it("keeps the focus on the handle it was pressed on", async () => {
			// the handles of the inner list come first,
			// like those of the blocks in a layout
			const list = reactive(["a", "b"]);
			const wrapper = mount(
				{ handle: true, list },
				{},
				{
					default: items(list, (item) => [
						h(Draggable, { handle: true }, () => [
							h("div", [
								h("button", { class: "k-sort-handle", title: item + "1" })
							])
						])
					])
				}
			);
			// Vue moves the element of "b", which loses the focus
			await press(wrapper, "b", "ArrowUp");
			expect([...list]).toStrictEqual(["b", "a"]);
			expect(document.activeElement).toBe(wrapper.find('[title="b"]').element);
		});

		it("focuses the moved item in a list patched in place", async () => {
			const list = reactive(["a", "b"]);
			const wrapper = mount(
				{ handle: true, list },
				{},
				{
					default: () =>
						list.map((item, index) =>
							h("div", { key: index }, [
								h("button", { class: "k-sort-handle", title: item })
							])
						)
				}
			);
			await press(wrapper, "a", "ArrowDown");
			expect(document.activeElement).toBe(wrapper.find('[title="a"]').element);
		});

		it("focuses the moved item in a list rendered anew", async () => {
			const list = reactive(["a", "b"]);
			let renders = 0;
			const wrapper = mount(
				{ handle: true, list },
				{},
				{
					default: () => {
						renders++;
						return list.map((item) =>
							h("div", { key: item + renders }, [
								h("button", { class: "k-sort-handle", title: item })
							])
						);
					}
				}
			);
			await press(wrapper, "a", "ArrowDown");
			expect(document.activeElement).toBe(wrapper.find('[title="a"]').element);
		});

		it("stops at the ends of the list", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list) }
			);
			await press(wrapper, "a", "ArrowUp");
			await press(wrapper, "b", "ArrowDown");
			expect(list).toStrictEqual(["a", "b"]);
			expect(wrapper.emitted("change")).toBeUndefined();
		});

		it("keeps the key at the end of the list from reaching outer lists", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list) }
			);
			const event = await press(wrapper, "b", "ArrowDown");
			expect(event.defaultPrevented).toBe(true);
		});

		it("leaves the handles of an inner list to the inner list", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{
					default: items(list, (item) => [
						h(Draggable, { handle: true }, () => [
							h("div", [
								h("button", { class: "k-sort-handle", title: item + "1" })
							]),
							h("div", [
								h("button", { class: "k-sort-handle", title: item + "2" })
							])
						])
					])
				}
			);
			const event = await press(wrapper, "a1", "ArrowDown");
			expect(event.defaultPrevented).toBe(true);
			expect(list).toStrictEqual(["a", "b"]);
			await press(wrapper, "a", "ArrowDown");
			expect(list).toStrictEqual(["b", "a"]);
		});

		it("ignores keys a handle already handled", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list) }
			);
			wrapper
				.find('[title="a"]')
				.element.addEventListener("keydown", (event) => event.preventDefault());
			await press(wrapper, "a", "ArrowDown");
			expect(list).toStrictEqual(["a", "b"]);
		});

		it.each(["altKey", "ctrlKey", "metaKey", "shiftKey"])(
			"ignores arrow keys with %s",
			async (modifier) => {
				const list = ["a", "b"];
				const wrapper = mount(
					{ handle: true, list },
					{},
					{ default: items(list) }
				);
				const event = await press(wrapper, "a", "ArrowDown", {
					[modifier]: true
				});
				expect(event.defaultPrevented).toBe(false);
				expect(list).toStrictEqual(["a", "b"]);
			}
		);

		it("ignores keys outside of a handle", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list },
				{},
				{ default: items(list, (item) => [h("input", { title: item + "1" })]) }
			);
			const event = await press(wrapper, "a1", "ArrowDown");
			expect(event.defaultPrevented).toBe(false);
			expect(list).toStrictEqual(["a", "b"]);
		});

		it("does nothing without a list", async () => {
			const wrapper = mount(
				{ handle: true },
				{},
				{ default: items(["a", "b"]) }
			);
			const event = await press(wrapper, "a", "ArrowDown");
			expect(event.defaultPrevented).toBe(true);
			expect(wrapper.emitted("change")).toBeUndefined();
		});

		it("does nothing when disabled", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ disabled: true, handle: true, list },
				{},
				{ default: items(list) }
			);
			await press(wrapper, "a", "ArrowDown");
			expect(list).toStrictEqual(["a", "b"]);
			expect(wrapper.emitted("change")).toBeUndefined();
		});

		it("does nothing when sorting is off", async () => {
			const list = ["a", "b"];
			const wrapper = mount(
				{ handle: true, list, options: { sort: false } },
				{},
				{ default: items(list) }
			);
			await press(wrapper, "a", "ArrowDown");
			expect(list).toStrictEqual(["a", "b"]);
			expect(wrapper.emitted("change")).toBeUndefined();
		});
	});

	describe("sort event", () => {
		it("passes on the sorting", async () => {
			const wrapper = mount();
			const instance = await sortable(wrapper);
			instance.options.onSort?.({ newIndex: 1 } as never);
			expect(wrapper.emitted("sort")).toStrictEqual([[{ newIndex: 1 }]]);
		});
	});

	describe("start event", () => {
		it("starts dragging", async () => {
			const start = vi.spyOn(window.panel.drag, "start");
			const wrapper = mount();
			const instance = await sortable(wrapper);
			const event = { item: wrapper.element.firstElementChild };
			instance.options.onStart?.(event as never);
			expect(start).toHaveBeenCalledWith("data", {});
			expect(wrapper.emitted("start")).toStrictEqual([[event]]);
		});
	});

	// slots
	describe("footer slot", () => {
		it("renders the footer after the items", () => {
			const wrapper = mount({}, {}, { footer: `<footer>Add</footer>` });
			expect(wrapper.element.lastElementChild?.tagName).toBe("FOOTER");
		});
	});
});
