<template>
	<k-form-drawer
		ref="drawer"
		class="k-structure-drawer"
		v-bind="$props"
		@cancel="$emit('cancel', $event)"
		@crumb="$emit('crumb', $event)"
		@input="$emit('input', $event)"
		@submit="$emit('submit', $event)"
		@tab="$emit('tab', $event)"
	>
		<template v-if="!disabled" #options>
			<k-button
				:disabled="!prev"
				:title="$t('prev')"
				class="k-drawer-option"
				icon="angle-left"
				@click="$emit('prev')"
			/>
			<k-button
				:disabled="!next"
				:title="$t('next')"
				class="k-drawer-option"
				icon="angle-right"
				@click="$emit('next')"
			/>
			<k-button
				:title="$t('delete')"
				class="k-drawer-option"
				icon="trash"
				@click="$emit('remove')"
			/>
		</template>
	</k-form-drawer>
</template>

<script>
import Drawer from "@/mixins/drawer.js";
import { props as FieldsProps } from "./Elements/Fields.vue";

export const props = {
	props: {
		next: Boolean,
		prev: Boolean
	}
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default {
	mixins: [Drawer, FieldsProps, props],
	emits: ["cancel", "crumb", "input", "next", "prev", "remove", "submit", "tab"]
};
</script>
