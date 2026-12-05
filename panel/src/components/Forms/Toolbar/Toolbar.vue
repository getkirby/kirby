<template>
	<div
		v-if="buttons.length"
		class="k-toolbar"
		:data-theme="theme"
		role="toolbar"
	>
		<template v-for="(button, index) in buttons">
			<hr v-if="button === '|'" :key="'separator-' + index" />

			<k-button
				v-else-if="button.when ?? true"
				:key="index"
				:ref="'button-' + index"
				:current="button.current"
				:disabled="button.disabled"
				:icon="button.icon"
				:title="button.label ?? button.title"
				:class="['k-toolbar-button', button.class]"
				:tabindex="index === tabStop ? 0 : -1"
				@focus="focused = index"
				@keydown="onKeydown($event, button, index)"
				@click="
					button.dropdown?.length
						? $refs[index + '-dropdown'][0].toggle()
						: button.click?.($event)
				"
			/>
			<k-dropdown
				v-if="(button.when ?? true) && button.dropdown?.length"
				:key="index + '-dropdown'"
				:ref="index + '-dropdown'"
				:options="button.dropdown"
				:theme="theme === 'dark' ? 'light' : 'dark'"
			/>
		</template>
	</div>
</template>

<script>
export const props = {
	props: {
		/**
		 * Buttons to show in the toolbar
		 */
		buttons: {
			type: Array,
			default: () => []
		},
		/**
		 * @values "light", "dark"
		 */
		theme: {
			type: String,
			default: "light"
		}
	}
};

/**
 * Toolbar to display various buttons with/without dropdowns
 * and trigger related actions
 *
 * @example
 * <k-toolbar :buttons="[
 * 	{ icon: 'heart', click: () => alert('I love you') }
 * ]" />
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default {
	mixins: [props],
	data() {
		return {
			focused: null
		};
	},
	computed: {
		tabStop() {
			return this.visibleButtons.includes(this.focused)
				? this.focused
				: this.visibleButtons[0];
		},
		visibleButtons() {
			return this.buttons
				.map((button, index) => ({ button, index }))
				.filter(({ button }) => button !== "|" && (button.when ?? true))
				.map(({ index }) => index);
		}
	},
	methods: {
		/**
		 * Closes all dropdowns etc.
		 */
		close() {
			for (const ref in this.$refs) {
				const component = this.$refs[ref][0];

				if (typeof component?.close === "function") {
					component.close();
				}
			}
		},
		onKeydown(event, button, index) {
			button.key?.(event);

			let step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];

			if (step === undefined || event.defaultPrevented) {
				return;
			}

			if (getComputedStyle(this.$el).direction === "rtl") {
				step = -step;
			}

			const next =
				this.visibleButtons[this.visibleButtons.indexOf(index) + step];
			this.$refs["button-" + next]?.[0]?.focus();
			event.preventDefault();
		}
	}
};
</script>

<style>
:root {
	--toolbar-size: var(--height);
	--toolbar-text: light-dark(var(--color-black), var(--color-white));
	--toolbar-back: light-dark(var(--color-white), var(--color-gray-850));
	--toolbar-hover: light-dark(var(--color-gray-200), var(--color-gray-750));
	--toolbar-border: var(--panel-color-back);
	--toolbar-current: var(--color-focus);
}
:where(.k-textarea-input, .k-writer-input):not(:has(:focus)) {
	--toolbar-text: light-dark(var(--color-gray-300), var(--color-gray-700));
}

.k-toolbar {
	display: flex;
	max-width: 100%;
	height: var(--toolbar-size);
	align-items: center;
	overflow-x: auto;
	overflow-y: hidden;
	color: var(--toolbar-text);
	background: var(--toolbar-back);
	border-radius: var(--rounded);
}

.k-toolbar > hr {
	height: var(--toolbar-size);
	width: 1px;
	border-left: 1px solid var(--toolbar-border);
}

.k-toolbar-button.k-button {
	--button-width: var(--toolbar-size);
	--button-height: var(--toolbar-size);
	--button-rounded: 0;
	outline-offset: -2px;
}
.k-toolbar-button:is(:hover, :focus-visible) {
	--button-color-back: var(--toolbar-hover);
}
.k-toolbar .k-button[aria-current="true"] {
	--button-color-text: var(--toolbar-current);
}
.k-toolbar > .k-button:first-child {
	border-start-start-radius: var(--rounded);
	border-end-start-radius: var(--rounded);
}
.k-toolbar > .k-button:last-child {
	border-start-end-radius: var(--rounded);
	border-end-end-radius: var(--rounded);
}

:where(.k-textarea-input, .k-writer-input):not(:has(:focus)) {
	--toolbar-text: var(--color-gray-400);
	--toolbar-border: var(--panel-color-back);
}
.k-toolbar:not([data-inline="true"]):has(~ :focus-within, :focus) {
	position: sticky;
	top: var(--header-sticky-offset);
	inset-inline: 0;
	z-index: 1;
	box-shadow: rgba(0, 0, 0, 0.05) 0 2px 5px;
}
</style>
