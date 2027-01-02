<template>
	<div
		:class="['k-multiselect-input', $attrs.class]"
		:data-disabled="disabled"
		:style="$attrs.style"
	>
		<k-input-validator
			v-bind="{ min, max, required }"
			:value="JSON.stringify(value)"
			anchor=".k-multiselect-input-toggle"
		>
			<k-tags
				ref="tags"
				v-bind="$props"
				:removable="true"
				@input="$emit('input', $event)"
				@click.stop="open"
			>
				<k-button
					v-if="!max || value.length < max"
					:id="id"
					ref="toggle"
					:aria-label="ariaLabel"
					:autofocus="autofocus"
					:disabled="disabled"
					class="k-multiselect-input-toggle k-tags-navigatable"
					size="xs"
					icon="angle-down"
					@keydown.delete="$refs.tags.focus('prev')"
					@focus="open"
				/>
			</k-tags>
		</k-input-validator>

		<k-picklist-dropdown
			ref="dropdown"
			v-bind="$props"
			:options="options"
			@input="$emit('input', $event)"
		/>
	</div>
</template>

<script>
import Input from "@/mixins/input.js";
import { picklist as PicklistInputProps } from "@/components/Forms/Input/PicklistInput.vue";
import { props as TagsProps } from "@/components/Navigation/Tags.vue";

import { name, required } from "@/mixins/props.js";

export const props = {
	mixins: [name, required, TagsProps, PicklistInputProps],
	props: {
		value: {
			default: () => [],
			type: Array
		}
	},
	methods: {
		open() {
			this.$refs.dropdown.open(this.$el);
		}
	}
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [Input, props],
	emits: ["input"],
	methods: {
		focus() {
			this.$refs.toggle?.focus();
		}
	}
};
</script>

<style>
.k-multiselect-input {
	padding: var(--tags-gap);
}

.k-multiselect-input:not([data-disabled="true"]) {
	cursor: pointer;
}

.k-multiselect-input-toggle.k-button {
	opacity: 0;
}
</style>
