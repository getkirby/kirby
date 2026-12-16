<template>
	<div
		:data-collapsed="collapsed"
		@dblclick="!fieldset.wysiwyg ? $emit('open') : null"
	>
		<header class="k-block-type-fields-header">
			<div class="k-block-type-fields-title">
				<k-button
					:aria-expanded="!collapsed && !isHidden"
					:icon="collapsed ? 'angle-down' : 'angle-up'"
					:aria-label="fieldset.name"
					class="k-block-type-fields-toggle"
					@click="toggle"
				/>
				<k-block-title :content="values" :fieldset="fieldset" @click="toggle" />
			</div>
			<k-drawer-tabs
				v-if="!collapsed"
				:tab="tab"
				:tabs="fieldset.tabs"
				@open="tab = $event"
			/>
		</header>

		<k-form
			v-if="!collapsed"
			ref="form"
			:autofocus="true"
			:disabled="disabled || !fieldset.wysiwyg"
			:fields="fields"
			:value="values"
			class="k-block-type-fields-form"
			@input="$emit('update', $event)"
		/>
	</div>
</template>

<script>
import Block from "./Default.vue";

/**
 * @displayName BlockTypeFields
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default {
	extends: Block,
	props: {
		/**
		 * @since 6.1.0
		 */
		isHidden: Boolean,
		tabs: Object
	},
	emits: ["open", "update"],
	data() {
		return {
			collapsed: this.state(),
			tab: Object.keys(this.tabs)[0]
		};
	},
	computed: {
		fields() {
			return this.tabs[this.tab]?.fields;
		},
		values() {
			return Object.assign({}, this.content);
		}
	},
	methods: {
		open() {
			this.$emit("open", this.tab);
		},
		state(collapsed) {
			const id = `kirby.fieldsBlock.${this.endpoints.field}.${this.id}`;

			if (collapsed !== undefined) {
				sessionStorage.setItem(id, collapsed);
			} else {
				return JSON.parse(sessionStorage.getItem(id));
			}
		},
		toggle() {
			this.state((this.collapsed = !this.collapsed));
		},
		collapse() {
			this.state((this.collapsed = true));
		},
		expand() {
			this.state((this.collapsed = false));
		}
	}
};
</script>

<style>
.k-block-container.k-block-container-type-fields {
	padding-block: 0;
}

.k-block-container:not([data-hidden="true"])
	.k-block-type-fields
	> :not([data-collapsed="true"]) {
	padding-bottom: var(--spacing-3);
}

.k-block-type-fields-header {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
}
.k-block-type-fields-title {
	position: relative;
	min-width: 0;
}
.k-block-type-fields-title .k-block-type-fields-toggle {
	--button-height: auto;
	--button-rounded: var(--rounded);
	padding: var(--spacing-1);
	position: absolute;
	inset-block-start: calc(var(--spacing-3) - var(--spacing-1));
	inset-inline-start: calc(-1 * var(--spacing-1));
}
.k-block-type-fields-toggle:not(:hover, :focus-visible) .k-icon,
.k-block-type-fields-title:has(
		.k-block-type-fields-toggle:is(:hover, :focus-visible)
	)
	.k-block-icon {
	visibility: hidden;
}
.k-block-type-fields-header .k-block-title {
	padding-block: var(--spacing-3);
	cursor: pointer;
	white-space: nowrap;
}

.k-block-type-fields-form {
	background-color: var(--panel-color-back);
	padding: var(--spacing-6) var(--spacing-6) var(--spacing-8);
	border-radius: var(--rounded-sm);
	container: column / inline-size;
}
.k-block-container-type-fields[data-hidden="true"]
	:where(.k-drawer-tabs, .k-block-type-fields-form) {
	display: none;
}
.k-block-type-fields-header .k-drawer-tabs {
	flex-grow: 1;
}
.k-block-type-fields-header .k-drawer-tabs.k-tabs .k-tabs-button {
	bottom: -2px;
}
</style>
