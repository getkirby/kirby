<template>
	<div
		:data-axis="axis"
		:style="{
			'--split': current + '%',
			'--split-max': max,
			'--split-min': min
		}"
		class="k-split"
		@resize="box = $event.detail"
	>
		<div
			:id="id"
			ref="pane"
			class="k-split-pane"
			@resize="pane = $event.detail"
		>
			<!-- @slot The first pane, left of or above the handle -->
			<slot name="start" />
		</div>
		<div
			:aria-controls="id"
			:aria-label="label ?? $t('resize')"
			:aria-orientation="axis === 'block' ? 'horizontal' : 'vertical'"
			:aria-valuenow="Math.round(share)"
			class="k-split-handle"
			role="separator"
			tabindex="0"
			@keydown="onKey"
			@pointerdown="onDrag"
		/>
		<div class="k-split-pane">
			<!-- @slot The second pane, which takes the remaining space -->
			<slot name="end" />
		</div>
	</div>
</template>

<script>
import { useId } from "vue";

/**
 * Places two panes next to or above each other, with a handle
 * between them to resize them by dragging or with the arrow keys.
 * With the block axis, the split needs a height.
 * A pane doesn't get narrower than its content, an empty
 * slot leaves the whole space to the other pane.
 *
 * @example
 * <k-split :value="split" min="20rem" @input="split = $event">
 *   <template #start>…</template>
 *   <template #end>…</template>
 * </k-split>
 *
 * @since 6.1.0
 */
export default {
	props: {
		/**
		 * Whether the panes sit next to (`inline`) or above each other (`block`)
		 * @values "inline", "block"
		 */
		axis: {
			type: String,
			default: "inline"
		},
		/**
		 * Accessible label of the handle, best the name of the first pane
		 */
		label: String,
		/**
		 * Largest size of the first pane, as CSS length
		 */
		max: String,
		/**
		 * Smallest size of each pane, as CSS length
		 */
		min: String,
		/**
		 * Share of the first pane in percent
		 */
		value: {
			type: Number,
			default: 50
		}
	},
	emits: ["change", "input"],
	data() {
		return {
			// the measured sizes of the split and its first pane
			box: { height: 0, width: 0 },
			current: this.value,
			id: useId(),
			pane: { height: 0, width: 0 }
		};
	},
	computed: {
		dimension() {
			return this.axis === "block" ? "height" : "width";
		},
		/**
		 * Whether the handle moves against the pointer and keys
		 */
		isFlipped() {
			return this.axis === "inline" && this.$panel.direction === "rtl";
		},
		/**
		 * Share of the first pane as shown, which the
		 * sizes may keep from following the value
		 */
		share() {
			const size = this.box[this.dimension];
			return size > 0 ? (this.pane[this.dimension] / size) * 100 : this.current;
		}
	},
	watch: {
		value(value) {
			this.current = value;
		}
	},
	mounted() {
		this.$panel.observers.resize.observe(this.$el);
		this.$panel.observers.resize.observe(this.$refs.pane);
	},
	beforeUnmount() {
		this.$panel.observers.resize.unobserve(this.$el);
		this.$panel.observers.resize.unobserve(this.$refs.pane);
	},
	methods: {
		/**
		 * Drags the handle and emits the
		 * changed share when it is released
		 */
		onDrag(event) {
			event.preventDefault();

			const handle = event.currentTarget;
			const key = this.axis === "block" ? "clientY" : "clientX";
			const origin = event[key];
			const start = this.pane[this.dimension];
			const size = this.box[this.dimension];
			const before = this.current;

			const move = (event) => {
				const delta = event[key] - origin;
				const flip = this.isFlipped ? -1 : 1;
				this.resize(((start + delta * flip) / size) * 100);
			};

			handle.setPointerCapture(event.pointerId);
			handle.addEventListener("pointermove", move);
			handle.addEventListener(
				"lostpointercapture",
				() => {
					handle.removeEventListener("pointermove", move);

					if (this.current !== before) {
						this.$emit("change", this.current);
					}
				},
				{ once: true }
			);
		},
		/**
		 * Moves the handle with the arrow keys along the axis,
		 * to the edges with home and end, and emits the changed share
		 */
		onKey(event) {
			const flip = this.isFlipped ? -1 : 1;
			const back = this.axis === "block" ? "ArrowUp" : "ArrowLeft";
			const next = this.axis === "block" ? "ArrowDown" : "ArrowRight";
			const values = {
				[back]: this.share - 2 * flip,
				[next]: this.share + 2 * flip,
				End: 100,
				Home: 0
			};

			if (event.key in values) {
				event.preventDefault();
				const before = this.current;
				this.resize(values[event.key]);

				if (this.current !== before) {
					this.$emit("change", this.current);
				}
			}
		},
		/**
		 * Sets the share of the first pane, as far as the sizes allow
		 */
		resize(value) {
			const size = this.box[this.dimension];
			const style = this.$el.style;

			// lays out the panes with the value and keeps
			// the share as shown, which the sizes may limit
			if (size > 0) {
				style.setProperty("--split", value + "%");
				const pane = this.$refs.pane.getBoundingClientRect();
				value = (pane[this.dimension] / size) * 100;
				style.setProperty("--split", value + "%");
			}

			value = Math.min(Math.max(value, 0), 100);

			if (value !== this.current) {
				this.current = value;
				this.$emit("input", value);
			}
		}
	}
};
</script>

<style>
.k-split {
	--split-gap: var(--spacing-3);
	--split-size: min(
		var(--split-max, 100%),
		clamp(
			var(--split-min, 0px),
			var(--split),
			100% - var(--split-gap) - var(--split-min, 0px)
		)
	);

	display: grid;
	/* the panes don't get narrower than their content */
	grid-template-columns: minmax(auto, var(--split-size)) var(--split-gap) 1fr;
	grid-template-rows: minmax(0, 1fr);
	/* like the panes, the split may get shorter than its content */
	min-height: 0;
}
/* content can't wrap to get shorter, so the panes may */
.k-split[data-axis="block"] {
	grid-template-columns: minmax(0, 1fr);
	grid-template-rows: var(--split-size) var(--split-gap) minmax(0, 1fr);
}
/* an empty pane leaves its space to the other one */
.k-split:has(> .k-split-pane:empty) {
	grid-template: minmax(0, 1fr) / minmax(0, 1fr);
}
.k-split:has(> .k-split-pane:empty)
	> :is(.k-split-handle, .k-split-pane:empty) {
	display: none;
}
.k-split-pane {
	display: grid;
	/* grid caps an automatic minimum at the first track's size */
	min-width: min-content;
}

.k-split-handle {
	position: relative;
	cursor: col-resize;
	touch-action: none;
}
.k-split[data-axis="block"] > .k-split-handle {
	cursor: row-resize;
}
.k-split-handle::after {
	content: "";
	position: absolute;
	inset: 0;
	margin: auto;
	width: 4px;
	height: 2rem;
	border-radius: var(--rounded);
	background: var(--color-gray-400);
	opacity: 0;
	transition: opacity 0.15s;
}
.k-split[data-axis="block"] > .k-split-handle::after {
	width: 2rem;
	height: 4px;
}
.k-split:hover > .k-split-handle::after {
	opacity: 1;
}
.k-split-handle:is(:hover, :active, :focus-visible)::after {
	background: var(--color-focus);
	opacity: 1;
}
/* the ring around the pill fits into the gap */
.k-split-handle:focus-visible {
	outline: 0;
}
.k-split-handle:focus-visible::after {
	outline: var(--outline);
	outline-offset: 2px;
}
/* keeps iframes from taking over the pointer while dragging */
.k-split:has(> .k-split-handle:active) {
	cursor: col-resize;
	user-select: none;
}
.k-split[data-axis="block"]:has(> .k-split-handle:active) {
	cursor: row-resize;
}
.k-split:has(> .k-split-handle:active) iframe {
	pointer-events: none;
}
</style>
