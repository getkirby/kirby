<template>
	<component
		:is="element"
		:class="{ 'k-draggable': !dragOptions.disabled }"
		@keydown="onKeydown"
	>
		<!-- @slot Items to be sortable via drag and drop -->
		<slot />

		<template v-if="$slots.footer">
			<!-- @slot Non-sortable footer -->
			<slot name="footer" />
		</template>
	</component>
</template>

<script>
/* eslint-disable vue/no-mutating-props */

// the mounted lists by their element, to find
// the lists an item is dragged between
const lists = new WeakMap();

// the node the dragged item was rendered before
let next = null;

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
		 * Callback to determine if an item can be moved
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
		dragOptions: {
			handler(newOptions, oldOptions) {
				if (this.sortable === null) {
					return;
				}

				for (const option in newOptions) {
					if (newOptions[option] !== oldOptions[option]) {
						this.sortable.option(option, newOptions[option]);
					}
				}
			},
			deep: true
		}
	},
	mounted() {
		lists.set(this.$el, this);
		this.disableFooter();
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

			this.sortable = Sortable.create(this.$el, {
				...this.dragOptions,

				// Item dragging started
				onStart: (event) => {
					next = event.item.nextSibling;
					this.$panel.drag.start("data", {});
					this.$emit("start", event);
				},
				// Item dragging ended
				onEnd: (event) => {
					this.$panel.drag.stop();
					this.$emit("end", event);
				},
				// Item is dropped into the list from another list
				// (uses `oldIndex` and `newIndex` instead of the draggable
				// indexes, as those skip children that are not draggable,
				// e.g. unsortable items, but still are part of `list`)
				onAdd: (evt) => {
					if (this.list) {
						evt.item.remove();
						const oldIndex = evt.oldIndex;
						const newIndex = evt.newIndex;
						const element = lists.get(evt.from).list[oldIndex];
						this.list.splice(newIndex, 0, element);
						this.$emit("change", { added: { element, newIndex } });
					}
				},
				// Changed sorting within list
				onUpdate: (evt) => {
					if (this.list) {
						// Vue moves the element when it renders `list`, which
						// it can only do right if the element is where it left it
						evt.from.insertBefore(evt.item, next);
						const oldIndex = evt.oldIndex;
						const newIndex = evt.newIndex;
						const element = this.list[oldIndex];
						this.list.splice(oldIndex, 1);
						this.list.splice(newIndex, 0, element);
						this.$emit("change", { moved: { element, newIndex, oldIndex } });
					}
				},
				// Item is removed from the list into another list
				onRemove: (evt) => {
					if (this.list) {
						const oldIndex = evt.oldIndex;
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
					// ensure footer stays non-sortable at the bottom
					if (event.dragged.classList.contains("k-draggable-footer")) {
						return false;
					}

					if (this.move) {
						// bind data props for the element, source and target
						// component to the event object
						const element = event.dragged.__vue__;
						event.draggedData = element.$props;
						event.fromData = lists.get(event.from)?.data;
						event.toData = lists.get(event.to)?.data;

						// call the provided move callback
						// to determine if the move is allowed
						return this.move(event);
					}

					return true;
				}
			});
		},
		disableFooter() {
			if (this.$slots.footer) {
				// get as many nodes from the back of the list
				// as footer elements are present
				const nodes = [...this.$el.childNodes].slice(
					-1 * this.$slots.footer().length
				);

				// add class to any node in the footer slot
				// to allow filtering it as non-draggable
				for (const node of nodes) {
					node.classList?.add("k-draggable-footer");
				}
			}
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
