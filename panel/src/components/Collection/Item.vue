<template>
	<div
		v-bind="data"
		:class="['k-item', `k-${layout}-item`, $attrs.class]"
		:data-has-image="hasFigure"
		:data-layout="layout"
		:data-selecting="selecting"
		:data-selectable="selectable"
		:data-theme="theme"
		:style="$attrs.style"
		@click="onClick"
		@dragstart="$emit('drag', $event)"
	>
		<!-- Sort handle -->
		<k-sort-handle v-if="sortable" class="k-item-sort-handle" tabindex="-1" />

		<div class="k-item-box">
			<!-- Image -->
			<slot name="image">
				<k-item-image v-if="hasFigure" :image="image" :layout="layout" />
			</slot>

			<!-- Content -->
			<div class="k-item-content">
				<h3 class="k-item-title" :title="title(text)">
					<k-link
						v-if="link !== false && selecting !== true"
						:target="target"
						:to="link"
					>
						<span v-safe-html="text ?? '\u00a0'" />
					</k-link>
					<span v-else v-safe-html="text ?? '\u00a0'" />
				</h3>
				<p
					v-if="info"
					v-safe-html="info"
					:title="title(info)"
					class="k-item-info"
				/>
			</div>

			<div
				v-if="buttons?.length || options || $slots.options || selecting"
				class="k-item-options"
			>
				<!-- Buttons -->
				<k-button
					v-for="button in buttons"
					:key="JSON.stringify(button)"
					v-bind="button"
				/>

				<label v-if="selecting" class="k-item-options-checkbox" @click.stop>
					<input
						ref="selector"
						:checked="selected"
						:disabled="!selectable"
						:type="selectmode === 'single' ? 'radio' : 'checkbox'"
						@change="$emit('select', $event)"
					/>
				</label>

				<!-- Options -->
				<slot name="options">
					<k-options-dropdown
						v-if="options && !selecting"
						:options="options"
						class="k-item-options-dropdown"
						@option="onOption"
					/>
				</slot>
			</div>
		</div>
	</div>
</template>

<script>
import { props as ItemImageProps } from "./ItemImage.vue";
import { layout } from "@/mixins/props.js";
import { HtmlString } from "@/panel/html";
/**
 * A collection item that can be displayed in various layouts
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [ItemImageProps, layout],
	inheritAttrs: false,
	props: {
		/**
		 * Additional inline buttons in the item's footer
		 */
		buttons: {
			type: Array,
			default: () => []
		},
		/**
		 * @internal
		 */
		data: Object,
		/**
		 * The optional info text that will be show next or below the main text
		 */
		info: String,
		/**
		 * An optional link
		 */
		link: {
			type: [Boolean, String, Function]
		},
		/**
		 * Array of dropdown options
		 */
		options: {
			type: [Array, Function, String]
		},
		/**
		 * If `false`, the select checkbox will be disabled
		 * @since 5.0.0
		 */
		selectable: {
			type: Boolean,
			default: true
		},
		/**
		 * If `true`, the item's checkbox or radio button
		 * will be shown to select the item
		 * @since 5.0.0
		 */
		selecting: Boolean,
		/**
		 * Whether the item is selected
		 * @since 6.0.0
		 */
		selected: Boolean,
		/**
		 * @since 6.0.0
		 * @values "single", "multiple"
		 */
		selectmode: {
			type: String,
			default: "multiple"
		},
		/**
		 * If `true`, the sort handle will be shown on hover
		 */
		sortable: Boolean,
		/**
		 * Sets a target attribute if a link is also set
		 */
		target: String,
		/**
		 * The main text for the item
		 */
		text: String,
		/**
		 * Visual theme for items
		 * @values "disabled"
		 */
		theme: String
	},
	emits: ["action", "click", "drag", "option", "select"],
	computed: {
		hasFigure() {
			return this.image !== false && this.$helper.object.length(this.image) > 0;
		}
	},
	methods: {
		onClick(event) {
			// buttons and options only do their own job
			if (event.target.closest(".k-item-options") !== null) {
				return;
			}

			if (this.selecting && this.selectable) {
				return this.$refs.selector.click();
			}

			this.$emit("click", event);
		},
		onOption(event) {
			this.$emit("action", event);
			this.$emit("option", event);
		},
		title(text) {
			// only trusted HTML carries tags and entities to undo,
			// a plain string is already the text we want. Tags go
			// first, so escaped ones survive as visible characters.
			if (text instanceof HtmlString) {
				return this.$helper.string
					.unescapeHTML(this.$helper.string.stripHTML(text))
					.trim();
			}

			return String(text ?? "").trim();
		}
	}
};
</script>

<style>
:root {
	--item-button-height: var(--height-md);
	--item-button-width: var(--height-md);
	--item-color-back: light-dark(var(--color-white), var(--color-gray-850));
	--item-color-icon: light-dark(var(--color-gray-800), var(--color-gray-400));
	--item-color-image: light-dark(var(--color-gray-300), var(--color-gray-950));
	--item-height: auto;
	--item-height-cardlet: calc(var(--height-md) * 3);
	--item-shadow: var(--shadow-sm);
}

.k-item {
	position: relative;
	min-height: var(--item-height);
}
.k-item-box:has(a:focus-visible) {
	outline: 2px solid var(--color-focus);
}
.k-item:not(:hover, :has(:focus-visible), .k-sortable-fallback)
	.k-item-sort-handle {
	opacity: 0;
}
.k-item-box {
	position: relative;
	width: 100%;
	height: 100%;
	background: var(--item-color-back);
	box-shadow: var(--item-shadow);
	border-radius: var(--rounded);
	container-type: inline-size;
}

.k-item-content {
	line-height: 1.25;
	overflow: hidden;
	padding: var(--spacing-2);
}
.k-item-content a:focus {
	outline: 0;
}
.k-item-content a::after {
	content: "";
	position: absolute;
	inset: 0;
}
.k-item-info {
	color: var(--color-text-dimmed);
}
.k-item-options {
	transform: translate(0);
	z-index: 1;
	display: flex;
	align-items: center;
	justify-content: space-between;
}
.k-item-options:has(> :first-child:last-child) {
	justify-content: flex-end;
}
.k-item-options .k-button {
	--button-height: var(--item-button-height);
	--button-width: var(--item-button-width);
}

/** List */
.k-item[data-layout="list"] {
	--item-sort-button-width: calc(1.5rem + var(--spacing-1));
	display: flex;
	align-items: center;
}
.k-item[data-layout="list"]:has(.k-item-sort-handle) {
	margin-inline-start: calc(-1 * var(--item-sort-button-width));
}
.k-item[data-layout="list"] .k-item-box {
	--item-height: var(
		--input-height
	); /* TODO: change back to --height-md after input refactoring */
	--item-button-height: var(--item-height);
	--item-button-width: auto;

	display: grid;
	align-items: center;
	grid-template-columns: 1fr auto;
}
.k-item[data-layout="list"] .k-item-sort-handle {
	--button-width: var(--item-sort-button-width);
	--button-height: var(--item-height);
}
.k-item[data-layout="list"][data-has-image="true"] .k-item-box {
	grid-template-columns: var(--item-height) 1fr auto;
}
.k-item[data-layout="list"] .k-item-image {
	--ratio: 1/1;
	border-start-start-radius: var(--rounded);
	border-end-start-radius: var(--rounded);
	height: 100%;
}
.k-item[data-layout="list"] .k-item-content {
	display: flex;
	min-width: 0;
	flex-wrap: wrap;
	column-gap: var(--spacing-4);
	justify-content: space-between;
}
.k-item[data-layout="list"] .k-item-title,
.k-item[data-layout="list"] .k-item-info {
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}
/** Provides a consistent look when texts are long in small dialogs */
@container (max-width: 25rem) {
	.k-item[data-layout="list"] .k-item-content:has(.k-item-info) {
		flex-direction: column;
	}
}

/** Cardlet & cards */
.k-item:is([data-layout="cardlets"], [data-layout="cards"])
	.k-item-sort-handle {
	top: var(--spacing-2);
	inset-inline-start: var(--spacing-2);
	color: light-dark(var(--color-black), var(--color-white));
	background: light-dark(hsla(0, 0%, 100%, 50%), hsla(0, 0%, 7%, 50%));
	backdrop-filter: blur(5px);
	box-shadow: 0 2px 5px hsla(0, 0%, 0%, 20%);
	--button-width: 1.5rem;
	--button-height: 1.5rem;
	--button-rounded: var(--rounded-sm);
	--button-padding: 0;
	--icon-size: 14px;
}

.k-item:is([data-layout="cardlets"], [data-layout="cards"])
	.k-item-sort-handle {
	position: absolute;
	z-index: 2;
}
.k-item:is([data-layout="cardlets"], [data-layout="cards"])
	.k-item-sort-handle:is(:hover, :focus-visible) {
	background: light-dark(hsla(0, 0%, 100%, 95%), hsla(0, 0%, 7%, 95%));
}

/** Cardlet */
.k-item[data-layout="cardlets"] {
	--item-height: var(--item-height-cardlet);
}
.k-item[data-layout="cardlets"] .k-item-box {
	display: grid;
	grid-template-areas:
		"content"
		"options";
	grid-template-columns: 1fr;
	grid-template-rows: 1fr var(--height-md);
}
.k-item[data-layout="cardlets"][data-has-image="true"] .k-item-box {
	grid-template-areas:
		"image content"
		"image options";
	grid-template-columns: minmax(0, var(--item-height)) 1fr;
}
.k-item[data-layout="cardlets"] .k-item-image {
	grid-area: image;
	border-start-start-radius: var(--rounded);
	border-end-start-radius: var(--rounded);
	aspect-ratio: auto;
}
.k-item[data-layout="cardlets"] .k-item-content {
	grid-area: content;
}
.k-item[data-layout="cardlets"] .k-item-info {
	margin-top: 0.125em;
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}
.k-item[data-layout="cardlets"] .k-item-options {
	grid-area: options;
	justify-content: flex-end;
}

/** Card */
.k-item[data-layout="cards"] .k-item-box {
	display: flex;
	flex-direction: column;
	/* container-type: inline-size; */
}
.k-item[data-layout="cards"] .k-item-image {
	border-start-start-radius: var(--rounded);
	border-start-end-radius: var(--rounded);
}
.k-item[data-layout="cards"] .k-item-content {
	flex-grow: 1;
	padding: var(--spacing-2);
}
.k-item[data-layout="cards"] .k-item-info {
	margin-top: 0.125em;
}

/** Selectable state */
.k-item[data-selecting="true"][data-selectable="true"] {
	cursor: pointer;
}
.k-item-options-checkbox {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	height: var(--item-button-height);
	width: var(--item-button-height);
	flex-shrink: 0;
}
.k-item[data-selectable="true"]:has(.k-item-options-checkbox input:checked) {
	--item-color-back: light-dark(var(--color-blue-250), var(--color-blue-800));
	--item-shadow: 0 1px 3px 0 rgba(0 0 0 / 0.25), 0 1px 2px 0 rgba(0 0 0 / 0.05);
}

/** Theme: disabled */
.k-item[data-theme="disabled"] .k-item-box {
	background: transparent;
	box-shadow: none;
	outline: 1px solid var(--color-border);
	outline-offset: -1px;
}

/** Theme: skeleton */
.k-item[data-theme="skeleton"] {
	--item-color-icon: light-dark(var(--color-gray-500), var(--color-gray-650));
	--item-color-image: light-dark(var(--color-gray-250), var(--color-gray-800));
}
.k-item[data-theme="skeleton"] {
	opacity: 0.75;
}

.k-item[data-theme="skeleton"] .k-item-options {
	visibility: hidden;
}
</style>
