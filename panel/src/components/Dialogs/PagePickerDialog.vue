<template>
	<k-model-picker-dialog
		ref="dialog"
		v-bind="$props"
		:payload="payload"
		@cancel="$emit('cancel')"
		@input="$emit('input', $event)"
		@submit="$emit('submit', $event)"
	>
		<template v-if="parent" #header>
			<header class="k-page-picker-navigation">
				<k-button
					:disabled="!parent.id"
					:title="$t('back')"
					icon="angle-left"
					size="sm"
					variant="filled"
					@click="navigate(parent.parent)"
				/>
				<k-headline>{{ parent.title }}</k-headline>
			</header>
		</template>

		<template v-if="parent" #options="{ item: page }">
			<k-button
				:badge="badge(page)"
				:disabled="!page.hasChildren"
				:title="$t('open')"
				icon="angle-right"
				class="k-page-picker-option"
				@click.stop="navigate(page.id)"
			/>
		</template>
	</k-model-picker-dialog>
</template>

<script>
import { props as ModelPickerDialog } from "./ModelPickerDialog.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [ModelPickerDialog],
	props: {
		/**
		 * Current (navigation) parent
		 */
		parent: {
			type: Object
		}
	},
	emits: ["cancel", "input", "submit"],
	computed: {
		/**
		 * Payload to send along dialog refreshes
		 */
		payload() {
			return {
				parent: this.parent?.id
			};
		}
	},
	methods: {
		badge(page) {
			if (page.selectedChildren > 0) {
				return { text: page.selectedChildren, theme: "info" };
			}
		},
		navigate(parent) {
			this.$refs.dialog.refresh({ parent });
		}
	}
};
</script>

<style>
.k-page-picker-navigation {
	display: flex;
	align-items: center;
	justify-content: center;
	margin-bottom: var(--spacing-3);
}
.k-page-picker-navigation .k-button[aria-disabled="true"] {
	opacity: 0;
}
.k-page-picker-navigation .k-headline {
	flex-grow: 1;
	text-align: center;
}
.k-page-picker-option[aria-disabled="true"] {
	opacity: 0.25;
}
</style>
