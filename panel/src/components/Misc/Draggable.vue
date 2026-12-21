<template>
	<component
		:is="element"
		:class="{ 'k-draggable': dragOptions.disabled !== true }"
		@keydown="onKeydown"
	>
		<!-- @slot Items to be sortable via drag and drop -->
		<slot />

		<!-- @slot Content after the items. It stays in place when the `draggable` option names the items or its elements have the `k-draggable-footer` class. -->
		<slot name="footer" />
	</component>
</template>

<script>
/* eslint-disable vue/no-mutating-props */
import { markRaw } from "vue";

// the mounted lists by their element, to find
// the lists an item is dragged between
const lists = new WeakMap();

// the nodes that were rendered after the dragged item
let following = [];

/**
 * The Draggable component implements the widespread
 * [Sortable.js](https://github.com/RubaXa/Sortable) library.
 *
 * @example
 * <k-draggable>
 *   <li>Drag me.</li>
 *   <li>Or me.</li>
 *   <li>Drop it!</li>
 * </k-draggable>
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	props: {
		/**
		 * Data to bind to the event object
		 */
		data: Object,
		/**
		 * Whether sorting is disabled
		 */
		disabled: Boolean,
		/**
		 * HTML element for the wrapper
		 */
		element: {
			type: String,
			default: "div"
		},
		/**
		 * Group name for sorting between lists
		 */
		group: String,
		/**
		 * Whether to show a sort handle or, if yes,
		 * which CSS selector to use
		 */
		handle: [String, Boolean],
		/**
		 * Array of items to sync when sorting
		 */
		list: Array,
		/**
		 * Callback to determine if an item can be moved,
		 * gets the Sortable.js move event with the dragged item
		 * of the list as `draggedData` (only available with `list`)
		 * and the `data` of the source and target list as `fromData`
		 * and `toData`
		 */
		move: Function,
		/**
		 * Custom options for Sortable.js
		 */
		options: {
			type: Object,
			default: () => ({})
		}
	},
	emits: ["change", "end", "sort", "start"],
	data() {
		return {
			// the item of the list that is being dragged
			dragged: null,
			sortable: null
		};
	},
	computed: {
		dragOptions() {
			return {
				group: this.group,
				disabled: this.disabled,
				handle: this.handle === true ? ".k-sort-handle" : this.handle,
				draggable: ">*",
				filter: ".k-draggable-footer",
				ghostClass: "k-sortable-ghost",
				fallbackClass: "k-sortable-fallback",
				forceFallback: true,
				fallbackOnBody: true,
				...this.options
			};
		}
	},
	watch: {
		dragOptions(newOptions, oldOptions) {
			if (this.sortable === null) {
				return;
			}

			for (const option in newOptions) {
				if (newOptions[option] !== oldOptions[option]) {
					this.sortable.option(option, newOptions[option]);
				}
			}
		}
	},
	mounted() {
		lists.set(this.$el, this);
		this.create();
	},
	beforeUnmount() {
		lists.delete(this.$el);

		// Sortable keeps every list it was created for
		// and checks all of them during each drag
		this.sortable?.destroy();
		this.sortable = null;
	},
	methods: {
		async create() {
			const Sortable = (await import("sortablejs")).default;

			// the list might be gone by the time Sortable has loaded
			if (this.$.isUnmounted === true) {
				return;
			}

			// Sortable works on its own, so Vue doesn't need to watch it
			this.sortable = markRaw(
				Sortable.create(this.$el, {
					...this.dragOptions,

					// Item dragging started
					onStart: (event) => {
						const siblings = [...event.item.parentNode.childNodes];
						following = siblings.slice(siblings.indexOf(event.item) + 1);
						this.dragged = this.list?.[event.oldIndex];
						this.$panel.drag.start("data", {});
						this.$emit("start", event);
					},
					// Item dragging ended
					onEnd: (event) => {
						following = [];
						this.dragged = null;
						this.$panel.drag.stop();
						this.$emit("end", event);
					},
					// Item is dropped into the list from another list
					// (uses `oldIndex` and `newIndex` instead of the draggable
					// indexes, as those skip children that are not draggable,
					// e.g. unsortable items, but still are part of `list`)
					onAdd: (event) => {
						if (Array.isArray(this.list) === true) {
							event.item.remove();
							const oldIndex = event.oldIndex;
							const newIndex = event.newIndex;
							const element = lists.get(event.from).list[oldIndex];
							this.list.splice(newIndex, 0, element);
							this.$emit("change", { added: { element, newIndex } });
						}
					},
					// Changed sorting within list
					onUpdate: (event) => {
						if (Array.isArray(this.list) === true) {
							// Vue moves the element when it renders `list`, which
							// it can only do right if the element is where it left it
							// (siblings might have been removed during the drag)
							const next = following.find(
								(node) => node.parentNode === event.from
							);
							event.from.insertBefore(event.item, next ?? null);
							const oldIndex = event.oldIndex;
							const newIndex = event.newIndex;
							const element = this.list[oldIndex];
							this.list.splice(oldIndex, 1);
							this.list.splice(newIndex, 0, element);
							this.$emit("change", { moved: { element, newIndex, oldIndex } });
						}
					},
					// Item is removed from the list into another list
					onRemove: (event) => {
						if (Array.isArray(this.list) === true) {
							const oldIndex = event.oldIndex;
							const element = this.list[oldIndex];
							this.list.splice(oldIndex, 1);
							this.$emit("change", { removed: { element, oldIndex } });
						}
					},

					// Called by any change to the list
					onSort: (event) => {
						this.$emit("sort", event);
					},

					// Event when you move an item in the list or between lists
					onMove: (event) => {
						if (typeof this.move === "function") {
							// Sortable.js asks the list the item comes from,
							// which knows the item since the drag started
							event.draggedData = this.dragged;
							event.fromData = lists.get(event.from)?.data;
							event.toData = lists.get(event.to)?.data;

							// call the provided move callback
							// to determine if the move is allowed
							return this.move(event);
						}

						return true;
					}
				})
			);
		},
		/**
		 * @deprecated 6.1.0 `k-draggable` finds the lists of a drag itself
		 */
		getInstance(element) {
			return lists.get(element);
		},
		async onKeydown(event) {
			const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
			const handle = this.dragOptions.handle;

			if (
				step === undefined ||
				event.defaultPrevented === true ||
				event.altKey === true ||
				event.ctrlKey === true ||
				event.metaKey === true ||
				event.shiftKey === true ||
				typeof handle !== "string" ||
				event.target.matches(handle) === false
			) {
				return;
			}

			const { draggable, filter } = this.dragOptions;
			const root = this.$el;

			function children() {
				return [...root.children];
			}

			// like Sortable, which drops the `>` of a selector for children
			function items() {
				return children().filter(
					(element) =>
						element.matches(draggable.replace(/^>/, "")) &&
						element.matches(filter) === false
				);
			}

			const before = items();
			const oldDraggableIndex = before.findIndex((item) =>
				item.contains(event.target)
			);
			const newDraggableIndex = oldDraggableIndex + step;

			if (oldDraggableIndex === -1) {
				return;
			}

			// the key is this list's, even if it can't sort,
			// so outer lists leave the handle alone
			event.preventDefault();

			if (
				this.dragOptions.disabled === true ||
				this.dragOptions.sort === false ||
				Array.isArray(this.list) === false
			) {
				return;
			}

			if (newDraggableIndex < 0 || newDraggableIndex >= before.length) {
				return;
			}

			// like Sortable's `oldIndex` and `newIndex`, these also count
			// the items that can't be sorted, which `list` contains as well
			const oldIndex = children().indexOf(before[oldDraggableIndex]);
			const newIndex = children().indexOf(before[newDraggableIndex]);
			const element = this.list[oldIndex];
			const payload = {
				item: before[oldDraggableIndex],
				from: root,
				to: root,
				oldIndex,
				newIndex,
				oldDraggableIndex,
				newDraggableIndex
			};

			this.list.splice(oldIndex, 1);
			this.list.splice(newIndex, 0, element);
			this.$emit("change", { moved: { element, newIndex, oldIndex } });
			this.$emit("sort", payload);
			this.$emit("end", payload);

			await this.$nextTick();

			// the moved item keeps its handle,
			// unless it was patched in place or rendered anew
			const moved = items()[newDraggableIndex];
			const target =
				moved?.contains(event.target) === true
					? event.target
					: moved?.querySelector(handle);

			target?.focus();
		}
	}
};
</script>
